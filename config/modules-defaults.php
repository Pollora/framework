<?php

declare(strict_types=1);

/*
| Pollora's defaults for keys nwidart/laravel-modules does not have, merged
| into `modules` when the project has not set them. Unlike the activator and
| connector (config/modules.php), they are read after every provider registered.
*/

return [
    // The Plugins › Modules view: switches, and who may use them
    'admin' => [
        'toggle' => env('MODULES_ADMIN_TOGGLE', true),
        'capability' => 'activate_plugins',
    ],

    // Token of the requests to api.github.com: update checks of the modules installed by Composer
    // from a private GitHub repository, and the tag lists read by pollora:make:theme, make:plugin
    // and make:module, which GitHub otherwise limits to 60 an hour for each IP address
    'versions' => [
        'github_token' => env('MODULES_GITHUB_TOKEN'),
    ],
];
