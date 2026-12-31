'use strict';
// Multisite browser test contributed by Brent Passmore (@bpmore), issue #270.
// The runner supplies a loopback port and generated passwords. No live URLs.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const { chromium } = require('@playwright/test');
const port = Number(process.argv[2]);
assert(Number.isInteger(port) && port > 1023 && port < 65536);
const credentials = JSON.parse(fs.readFileSync(0, 'utf8'));
const isolated = process.env.BENCH_HOST_ONLY === '1';
const main = 'network.test', child = 'blue.network.test', mapped = 'orange.test';
const sites = new Map([[main, 'Network Home'], [child, 'Blue Site'], [mapped, 'Orange Site']]);
const hosts = [...sites.keys()];
const login = '/cms/wp-login.php', admin = '/cms/wp-admin/', network = admin + 'network/';
const address = (host, path) => 'https://' + host + path;
const screens = ['', 'sites.php', 'users.php', 'themes.php', 'plugins.php', 'settings.php',
    'site-info.php?id=2', 'site-users.php?id=2', 'site-themes.php?id=2', 'site-settings.php?id=2'];
const pass = msg => console.log('PASS', msg);

async function open(browser) {
    const ctx = await browser.newContext({ignoreHTTPSErrors: true, serviceWorkers: 'block'});
    await ctx.route('**/*', route => {
        const req = route.request(), u = new URL(req.url());
        const local = u.protocol === 'https:' && !u.port && sites.has(u.hostname);
        const safe = req.method() === 'GET' || (req.method() === 'POST' && u.pathname === login);
        if (!local || !safe || !['document', 'stylesheet', 'script'].includes(req.resourceType())) {
            return route.abort();
        }
        return route.continue();
    });
    const page = await ctx.newPage();
    page.setDefaultTimeout(18000);
    return page;
}
async function visit(page, host, path, status = 200, final = path) {
    const response = await page.goto(address(host, path), {waitUntil: 'domcontentloaded'});
    const statuses = Array.isArray(status) ? status : [status];
    assert(statuses.includes(response.status()), host + path + ': expected ' + statuses.join(' or ') + ', got ' + response.status());
    const url = new URL(page.url());
    assert.equal(url.origin, 'https://' + host);
    assert.equal(url.pathname, final.split('?')[0]);
    if (final.includes('?')) assert.equal(url.search, '?' + final.split('?')[1]);
    return response;
}
async function enter(page, host, user) {
    const response = await visit(page, host, login);
    const testCookie = (await response.headersArray()).find(h =>
        h.name.toLowerCase() === 'set-cookie' && h.value.startsWith('wordpress_test_cookie='));
    assert(testCookie, 'missing WordPress cookie');
    const scope = /;\s*domain=([^;]+)/i.exec(testCookie.value);
    assert.equal(scope?.[1], isolated ? undefined : '.network.test');
    const stored = (await page.context().cookies()).some(c => c.name === 'wordpress_test_cookie');
    const rejected = host === mapped && !isolated;
    assert.equal(stored, !rejected);
    await page.fill('#user_login', user);
    await page.fill('#user_pass', credentials[user]);
    await Promise.all([page.waitForNavigation({waitUntil: 'domcontentloaded'}), page.click('#wp-submit')]);
    if (rejected) {
        assert.equal(new URL(page.url()).pathname, login);
        assert.match(await page.locator('#login_error').innerText(), /cookies are blocked/i);
        await visit(page, host, admin, 200, login);
        pass(host + ' reproduced cookie rejection and stayed signed out');
        return false;
    }
    await visit(page, host, admin);
    assert((await page.title()).includes('Dashboard ‹ ' + sites.get(host)));
    const auth = (await page.context().cookies()).filter(c => c.name.startsWith('wordpress_logged_in_'));
    assert(auth.length > 0 && auth.every(c => c.domain === (isolated ? host : '.network.test')));
    pass(user + ' dashboard on ' + host);
    return true;
}
async function checkNetwork(page, allowed) {
    const links = page.locator('#wp-admin-bar-network-admin > a');
    assert.equal(await links.count(), allowed ? 1 : 0);
    if (allowed) assert.equal(await links.getAttribute('href'), address(main, network));
    for (const screen of screens) {
        // In WP 7.2 these three screens call wp_die without an explicit status.
        // Require the permission message as well. An arbitrary 500 is a failure.
        const implicit = /^site-(info|themes|settings)\.php/.test(screen);
        const response = await visit(page, main, network + screen, allowed ? 200 : (implicit ? [403, 500] : 403));
        if (!allowed) {
            assert.equal(await page.locator('#wpadminbar, #edit-site, #wpbody-content').count(), 0);
            const denial = await page.locator('body').innerText();
            assert.match(denial, /Sorry, you are not allowed to /i);
            if (implicit) console.log('NOTE WordPress denial with HTTP ' + response.status() + ' on ' + screen.split('?')[0]);
            continue;
        }
        assert.match(await page.title(), /Network Admin/);
        assert.equal(await page.locator('body.network-admin').count(), 1);
        if (screen === 'sites.php') {
            const rows = page.locator('#the-list strong a.edit');
            assert.deepEqual((await rows.allTextContents()).sort(), [...hosts].sort());
            const link = rows.filter({hasText: child});
            const href = await link.getAttribute('href');
            assert.equal(href, address(main, network + 'site-info.php?id=2'));
            await link.click();
            await page.waitForURL(href);
            const dashboard = await page.locator('p.edit-site-actions a').nth(1).getAttribute('href');
            assert.equal(dashboard, address(child, admin));
            assert.equal(await page.locator('h1#edit-site').innerText(), 'Edit Site: Blue Site');
        }
        if (screen.includes('id=2')) assert.equal(await page.locator('h1#edit-site').innerText(), 'Edit Site: Blue Site');
    }
    pass('10 Network Admin screens ' + (allowed ? 'opened for owner, including the Blue Site record' : 'denied to site administrator'));
}
async function run() {
    const browser = await chromium.launch({executablePath: process.env.CHROME_BIN, args: [
        '--host-resolver-rules=' + hosts.map(h => 'MAP ' + h + ' 127.0.0.1:' + port).join(', ') + ', MAP * ~NOTFOUND',
        '--no-proxy-server', '--disable-background-networking'
    ]});
    try {
        console.log('Chromium', browser.version(), isolated ? 'host-only' : 'default');
        const guest = await open(browser);
        await visit(guest, main, network, 200, login);
        assert.equal(await guest.locator('#loginform').count(), 1);
        await guest.context().close();
        pass('signed-out Network Admin visit leads to sign-in');
        for (const [host, label] of sites) {
            const page = await open(browser);
            await visit(page, host, '/');
            assert.equal(await page.locator('h1').innerText(), host.split('.')[0] + ': ' + label);
            const api = await (await visit(page, host, '/?rest_route=/')).json();
            assert.deepEqual([api.name, api.home, api.url], [label, address(host, ''), address(host, '/cms')]);
            pass(host + ' theme, site name, home and WordPress URLs');
            if (await enter(page, host, 'owner')) {
                const href = await page.locator('#wp-admin-bar-network-admin > a').getAttribute('href');
                assert.equal(href, address(main, network));
                if (host === main) {
                    await checkNetwork(page, true);
                } else {
                    const separate = isolated || host === mapped;
                    await visit(page, main, network, 200, separate ? login : network);
                    assert.equal(await page.locator(separate ? '#loginform' : 'body.network-admin').count(), 1);
                    pass(host + ' to main Network Admin ' + (separate ? 'requires sign-in' : 'keeps sign-in'));
                }
            }
            await page.context().close();
        }
        const manager = await open(browser);
        await enter(manager, main, 'manager');
        await checkNetwork(manager, false);
        await manager.context().close();
    } finally {
        await browser.close();
    }
}
run().catch(error => {console.error(error); process.exitCode = 1;});
