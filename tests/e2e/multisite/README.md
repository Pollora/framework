# Optional multisite browser check

Contributed by Brent Passmore (@bpmore), from the [standalone test in issue #270](https://github.com/Pollora/framework/issues/270#issuecomment-8038138686). This is a separate, non-required workflow: manual dispatch or weekly schedule. It does not run on pull requests. Keep it outside branch-protection gates while collecting reliability evidence.

The browser compares default WordPress cookies and host-only cookies on three sites (`network.test`, `blue.network.test`, `orange.test`). It tests the homepages and REST identity, login cookie header/storage, shared versus separate sign-in, and Network Admin authorization for the network owner and a site administrator. The default setting must reproduce the mapped-domain cookie rejection; host-only must allow the mapped-domain login. Three WordPress 7.2 permission denials have HTTP 500; those three accept 403 or 500 and require the permission message, while other denials still require 403. An unrelated server error must fail the test.

## Run locally

Use a regular user on a development machine with PHP (mysqli, PDO MySQL), Composer, MySQL (not MariaDB), Node 22.19 or newer, Python 3, Git, tar and OpenSSL. Ensure `mysqld` is on PATH. The original standalone run used macOS and MySQL 8.4.13; the workflow targets Ubuntu 24.04. Do not use production data or an existing database server.

From the framework checkout:

```sh
git clone https://github.com/Pollora/pollora.git /tmp/pollora-multisite-skeleton
git -C /tmp/pollora-multisite-skeleton fetch --tags
npm ci --prefix tests/e2e
(cd tests/e2e && PLAYWRIGHT_SKIP_BROWSER_GC=1 npx playwright install chromium)
python3 -B tests/e2e/multisite/run.py /tmp/pollora-multisite-skeleton .
```

The runner selects the latest stable skeleton release tag from the local checkout (the optional workflow fetches all tags) and exports its exact commit plus the committed framework `HEAD`, installing the latter via the same local path repository convention as normal framework CI. Set `POLLORA_SKELETON_REF` to a specific stable tag, or supply the workflow's optional `skeleton_ref` input, to reproduce an earlier run. Both the resolved tag and commit are printed. It updates only the temporary skeleton's Composer resolution, without project scripts. The resolved framework, Laravel and WordPress versions are printed. The skeleton checkout must contain the requested tag. The fixture preserves the existing WordPress configuration and overlays only the lab's sessions and multisite constants. Playwright uses the existing E2E package lock. For a supported existing browser setup, `NODE_PATH` and `CHROME_BIN` may be used as in the original contribution.

MySQL uses a fresh temporary data directory, a private Unix socket and no networking. PHP's development server and the TLS proxy bind loopback only. Chromium maps the reserved sample hosts to that proxy; no system DNS, hosts-file changes or trusted certificates are needed. External requests are blocked, and only the synthetic login form is allowed to submit a POST. Credentials are randomly generated and passed through stdin. Temporary site, database and servers are removed by the runner; the source checkouts are not modified.

The check is successful when both cookie modes pass and the disposable instance is removed. This is WordPress login/Network Admin coverage only. It does not verify Laravel sessions, shared caches, WooCommerce, network-activated plugins, WP-CLI, or production web-server routing. The separately merged #903 covers Laravel session middleware at the HTTP level, not through this browser test.
