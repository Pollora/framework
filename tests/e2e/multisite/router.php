<?php

// Local TLS terminates on the loopback proxy. Real files use PHP's own handler.
declare(strict_types=1);
$_SERVER['HTTPS'] = 'on';
$_SERVER['SERVER_PORT'] = '443';
// The router runs before Laravel is booted, so there is no request facade.
$server = $_SERVER;
$path = parse_url($server['REQUEST_URI'], PHP_URL_PATH);
$public = realpath('public');
$file = realpath($public.$path);
if ($file !== false && str_starts_with($file, $public.'/')
    && (is_file($file) || is_file($file.'/index.php'))) {
    return false;
}
require $public.'/index.php';
