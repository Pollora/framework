<?php

declare(strict_types=1);

if (! defined('LARAVEL_VERSION')) {
    define('LARAVEL_VERSION', '13.0.0');
}

// wp-settings.php defines WPINC at runtime; phpstan-wordpress's bootstrap defines
// ABSPATH but not this one.
if (! defined('WPINC')) {
    define('WPINC', 'wp-includes');
}

if (! function_exists('config_path')) {
    function config_path($path = '')
    {
        return __DIR__.'/config'.($path ? '/'.$path : '');
    }
}
