<?php

declare(strict_types=1);

use Rector\CodeQuality\Rector\Expression\InlineIfToExplicitIfRector;
use Rector\Config\RectorConfig;
use Rector\DeadCode\Rector\ClassMethod\RemoveEmptyClassMethodRector;
use RectorLaravel\Rector\ArrayDimFetch\ServerVariableToRequestFacadeRector;
use RectorLaravel\Rector\FuncCall\UnlinkFuncCallToFileFacadeDeleteRector;
use RectorLaravel\Rector\MethodCall\ContainerBindConcreteWithClosureOnlyRector;
use RectorLaravel\Set\LaravelLevelSetList;
use RectorLaravel\Set\LaravelSetList;

return RectorConfig::configure()
    ->withPaths([
        __DIR__.'/src',
        __DIR__.'/tests',
    ])
    ->withSkip([
        // An empty method of a test double is there to be called or reflected:
        // Rector 2.9.2 removes them.
        RemoveEmptyClassMethodRector::class => [
            __DIR__.'/tests',
        ],
        // Rector 2.9 rewrites `defined('X') || define('X', ...)`, the WordPress idiom the tests use to define a constant once.
        InlineIfToExplicitIfRector::class,
        // rector-laravel 2.7 turns every unlink() into File::delete(). The
        // cleanup of temp files, caches and test fixtures runs where the
        // application may not be booted, and the facade would need it.
        UnlinkFuncCallToFileFacadeDeleteRector::class,
        ContainerBindConcreteWithClosureOnlyRector::class => [
            __DIR__.'/src/Hook/Infrastructure/Providers/HookServiceProvider.php',
        ],
        // laravelIsServingTheRequest() exists to answer "is Laravel serving
        // this at all?" — it runs when PHP is executing wp-login.php or
        // wp-admin, where the application may not be bound. The facade needs
        // the very container whose absence the method is detecting, so reading
        // $_SERVER directly is the point rather than an oversight.
        ServerVariableToRequestFacadeRector::class => [
            __DIR__.'/src/WordPress/QueryTrait.php',
            // Its tests set $_SERVER['SCRIPT_FILENAME'] to drive that method;
            // going through the facade would stop it reaching the code at all.
            __DIR__.'/tests/Unit/WordPress/LaravelServingRequestTest.php',
            __DIR__.'/tests/Unit/WordPress/DeferredTemplateRedirectTest.php',
            // The diagnostics are asked for by a raw request header, read while the
            // framework boots (the request object may not exist yet); its tests set
            // that header in $_SERVER to drive the provider.
            __DIR__.'/src/Foundation/Providers/DiagnosticsServiceProvider.php',
            __DIR__.'/tests/Unit/Foundation/Providers/DiagnosticsServiceProviderTest.php',
        ],
        __DIR__.'/tests/Unit/helpers.php',
        // Binding sources each broken on purpose (an untyped field, a private
        // one): fixing them would remove what the tests check is refused.
        __DIR__.'/tests/Unit/BlockBinding/Fixtures/Invalid.php',
        // Hook classes with empty, unused or private methods on purpose: they carry the attributes under test.
        __DIR__.'/tests/Feature/Hook/Async/Fixtures/AsyncAttributeFixtures.php',
    ])
    ->withPreparedSets(
        deadCode: true,
        codeQuality: true,
        typeDeclarations: true,
        privatization: true,
        codingStyle: true,
    )
    ->withPhpSets()
    ->withSets([
        LaravelLevelSetList::UP_TO_LARAVEL_130,
        LaravelSetList::LARAVEL_CODE_QUALITY,
        LaravelSetList::LARAVEL_COLLECTION,
        LaravelSetList::LARAVEL_ARRAY_STR_FUNCTION_TO_STATIC_CALL,
        LaravelSetList::LARAVEL_TYPE_DECLARATIONS,
    ]);
