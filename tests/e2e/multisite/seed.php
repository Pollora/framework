<?php

// Only called by the private, disposable lab. Never load a site's wp-config.php.
declare(strict_types=1);

function checkLab(bool $ok, string $message): void
{
    if (! $ok) {
        throw new RuntimeException($message);
    }
}

// Pollora's Composer patch renames the WordPress translator.
function __($text, $domain = 'default')
{
    return __wp($text, $domain);
}

$root = getcwd();
$sock = dirname($root).'/ms.sock';
$install = ($argv[1] ?? '') === 'install';
checkLab(PHP_SAPI === 'cli' && in_array($argv[1] ?? '', ['install', 'sites'], true), 'CLI only');
checkLab(is_file(dirname($root).'/.pollora-bench') && is_file('public/cms/wp-settings.php'), 'Missing isolated fixture');
$db = new mysqli('localhost', 'root', '', '', 0, $sock);
checkLab($db->query('SELECT @@skip_networking, @@datadir')->fetch_row() === ['1', dirname($root).'/db/'], 'Wrong server');
if ($install) {
    $db->query('CREATE DATABASE pollora_bench CHARACTER SET utf8mb4');
} else {
    $row = $db->query("SELECT option_value FROM pollora_bench.pf_options WHERE option_name = 'bench_site'")->fetch_row();
    checkLab(($row[0] ?? '') === 'network.test', 'Unknown database');
}
$db->close();
$pw = json_decode(stream_get_contents(STDIN), true, flags: JSON_THROW_ON_ERROR);
checkLab(strlen($pw['owner']) > 24 && strlen($pw['manager']) > 24, 'Credentials missing');
$host = 'network.test';
define('ABSPATH', $root.'/public/cms/');
define('DB_NAME', 'pollora_bench');
define('DB_USER', 'root');
define('DB_PASSWORD', '');
define('DB_HOST', 'localhost:'.$sock);
define('DB_CHARSET', 'utf8mb4');
define('DB_COLLATE', '');
define('WP_INSTALLING', $install);
define('WP_ALLOW_MULTISITE', true);
define('WP_HTTP_BLOCK_EXTERNAL', true);
define('DISABLE_WP_CRON', true);
define('AUTOMATIC_UPDATER_DISABLED', true);
define('WP_ENVIRONMENT_TYPE', 'local');
if (! $install) {
    // Do not give Rector a global compile-time type for WordPress constants
    // that the application's own runtime configuration determines.
    foreach ([
        'MULTISITE' => true,
        'SUBDOMAIN_INSTALL' => true,
        'DOMAIN_CURRENT_SITE' => $host,
        'PATH_CURRENT_SITE' => '/',
        'BLOG_ID_CURRENT_SITE' => 1,
        'SITE_ID_CURRENT_SITE' => 1,
    ] as $name => $value) {
        define($name, $value);
    }
}
$table_prefix = 'pf_';
$_SERVER['HTTP_HOST'] = $_SERVER['SERVER_NAME'] = $host;
$_SERVER['REMOTE_ADDR'] = '127.0.0.1';
$_SERVER['HTTPS'] = 'on';
$_SERVER['SERVER_PORT'] = '443';
$_SERVER['REQUEST_URI'] = '/';
$_SERVER['PHP_SELF'] = '/index.php';
require ABSPATH.'wp-settings.php';
require_once ABSPATH.'wp-admin/includes/upgrade.php';
add_filter('pre_wp_mail', '__return_true');
add_filter('pre_http_request', static fn (): WP_Error => new WP_Error('offline', 'Test only'));
if ($install) {
    $email = 'owner@example.invalid';
    $installed = wp_install('Network Home', 'owner', $email, false, '', $pw['owner']);
    checkLab(! empty($installed['user_id']), 'Installation failed');
    wp_set_current_user((int) $installed['user_id']);
    foreach ($wpdb->tables('ms_global') as $key => $table) {
        $wpdb->$key = $table;
    }
    require_once ABSPATH.'wp-admin/includes/network.php';
    install_network();
    $result = populate_network(1, $host, $email, 'Sample Network', '/', true);
    checkLab(! is_wp_error($result) || $result->get_error_code() === 'no_wildcard_dns', 'Network could not be created');
    update_option('bench_site', $host);
    exit("Installed test network.\n");
}
$owner = get_user_by('login', 'owner');
checkLab($owner && is_super_admin($owner->ID), 'Missing owner');
wp_set_current_user($owner->ID);
$manager = wp_create_user('manager', $pw['manager'], 'manager@example.invalid');
checkLab(is_int($manager), 'Site administrator could not be created');
checkLab(add_user_to_blog(1, $manager, 'administrator') === true && ! is_super_admin($manager), 'Wrong manager role');
foreach (['network.test' => 'Network Home', 'blue.network.test' => 'Blue Site', 'orange.test' => 'Orange Site'] as $domain => $name) {
    $id = $domain === $host ? 1 : wpmu_create_blog($domain, '/', $name, $owner->ID, ['public' => 0], 1);
    checkLab(is_int($id) && $id > 0 && get_site($id)->domain === $domain, 'Wrong site');
    switch_to_blog($id);
    $theme = explode('.', $domain)[0];
    foreach (['home' => "https://$domain", 'siteurl' => "https://$domain/cms",
        'blogname' => $name, 'template' => $theme, 'stylesheet' => $theme,
        'show_avatars' => '0', 'blog_public' => '0'] as $key => $value) {
        update_option($key, $value);
        checkLab((string) get_option($key) === $value, "Unexpected $key for $domain");
    }
    restore_current_blog();
}
checkLab(count(get_sites()) === 3, 'Site count mismatch');
echo "Created three test sites.\n";
