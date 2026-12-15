<?php

declare(strict_types=1);

use Illuminate\Foundation\Application;
use Illuminate\Support\ServiceProvider;
use Log1x\SageDirectives\SageDirectivesServiceProvider;
use Pollora\Ability\Infrastructure\Providers\AbilityServiceProvider;
use Pollora\Ajax\Infrastructure\Providers\AjaxServiceProvider;
use Pollora\Application\Infrastructure\Providers\ApplicationServiceProvider;
use Pollora\Asset\Infrastructure\Providers\AssetServiceProvider;
use Pollora\Auth\AuthServiceProvider;
use Pollora\Block\Infrastructure\Providers\BlockServiceProvider;
use Pollora\BlockBinding\Infrastructure\Laravel\BlockBindingServiceProvider;
use Pollora\Collection\Infrastructure\Providers\CollectionServiceProvider;
use Pollora\Config\Infrastructure\Providers\ConfigServiceProvider;
use Pollora\Dashboard\Infrastructure\Providers\DashboardServiceProvider;
use Pollora\Discovery\Infrastructure\Providers\DiscoveryServiceProvider;
use Pollora\Doctor\Infrastructure\Providers\DoctorServiceProvider;
use Pollora\Events\WordPress\WordPressEventServiceProvider;
use Pollora\Exceptions\Infrastructure\Providers\ExceptionServiceProvider;
use Pollora\Foundation\Providers\ArtisanServiceProvider;
use Pollora\Foundation\Providers\DiagnosticsServiceProvider;
use Pollora\Hashing\HashServiceProvider;
use Pollora\Hook\Infrastructure\Providers\AsyncServiceProvider;
use Pollora\Hook\Infrastructure\Providers\HookServiceProvider;
use Pollora\Logging\Infrastructure\Providers\LoggingServiceProvider;
use Pollora\Login\Infrastructure\Providers\LoginServiceProvider;
use Pollora\Mail\WordPressMailServiceProvider;
use Pollora\Media\Infrastructure\Laravel\MediaServiceProvider;
use Pollora\Meta\Infrastructure\Laravel\MetaServiceProvider;
use Pollora\Modules\Infrastructure\Providers\ModuleServiceProvider;
use Pollora\Option\Infrastructure\Providers\OptionServiceProvider;
use Pollora\Permalink\Infrastructure\Providers\PermalinkServiceProvider;
use Pollora\Plugin\Infrastructure\Providers\PluginServiceProvider;
use Pollora\PostType\Infrastructure\Providers\PostTypeServiceProvider;
use Pollora\Providers\PolloraServiceProvider;
use Pollora\Providers\QueryServiceProvider;
use Pollora\RedisObjectCache\Infrastructure\Providers\ObjectCacheServiceProvider;
use Pollora\Role\Infrastructure\Laravel\RoleServiceProvider;
use Pollora\Route\Infrastructure\Providers\RouteServiceProvider;
use Pollora\Schedule\SchedulerServiceProvider;
use Pollora\Taxonomy\Infrastructure\Providers\TaxonomyServiceProvider;
use Pollora\Theme\Infrastructure\Providers\ThemeServiceProvider;
use Pollora\VersionCheck\Infrastructure\Providers\VersionCheckServiceProvider;
use Pollora\View\Infrastructure\Providers\TemplateHierarchyServiceProvider;
use Pollora\View\ViewServiceProvider;
use Pollora\WordPress\Config\ConstantServiceProvider;
use Pollora\WordPress\WordPressServiceProvider;
use Pollora\WpCli\Infrastructure\Providers\WpCliServiceProvider;
use Pollora\WpRest\Infrastructure\Providers\WpRestAttributeServiceProvider;

require_once __DIR__.'/../wordpress-i18n-stand-ins.php';

/*
 * loadFrameworkTextDomain() remembers the locales it has already tried for the whole process, and does nothing
 * when the catalogue is loaded: the locales used here (it_IT, nl_NL) are used by no other test, and the
 * catalogue is forgotten before each test.
 */
beforeEach(function (): void {
    unset($GLOBALS['l10n']['pollora']);
});

afterEach(function (): void {
    WordPressI18nStandIn::reset();
    unset($GLOBALS['l10n']['pollora']);
    Mockery::close();
});

describe('PolloraServiceProvider', function (): void {
    it('registers every framework provider exactly once, in a stable order', function (): void {
        $registered = [];
        $app = Mockery::mock(Application::class);
        $app->shouldReceive('register')->andReturnUsing(function (string $provider) use (&$registered) {
            $registered[] = $provider;

            return Mockery::mock(ServiceProvider::class);
        });

        (new PolloraServiceProvider($app))->register();

        expect($registered)->toHaveCount(count(array_unique($registered)))
            ->and($registered)->toContain(ModuleServiceProvider::class, ArtisanServiceProvider::class, RouteServiceProvider::class)
            ->and($registered[0])->toBe(ApplicationServiceProvider::class)
            ->and(end($registered))->toBe(DiagnosticsServiceProvider::class)
            ->and($registered)->toContain(DoctorServiceProvider::class)
            ->and(array_search(WordPressServiceProvider::class, $registered, true))->toBeGreaterThan(array_search(RouteServiceProvider::class, $registered, true))
            ->and(array_filter($registered, fn (string $p): bool => ! class_exists($p)))->toBe([]);
    });

    it('registers each framework provider, in the order the modules depend on', function (): void {
        $registered = [];
        $app = Mockery::mock(Application::class);
        $app->shouldReceive('register')->andReturnUsing(function (string $provider) use (&$registered) {
            $registered[] = $provider;

            return Mockery::mock(ServiceProvider::class);
        });

        (new PolloraServiceProvider($app))->register();

        // The whole list, in order: a provider dropped or moved is a module that no longer boots, or boots before
        // the one it needs (discovery before modules, routes before WordPress, diagnostics last).
        expect($registered)->toBe([
            ApplicationServiceProvider::class,
            ArtisanServiceProvider::class,
            LoggingServiceProvider::class,
            DiscoveryServiceProvider::class,
            ModuleServiceProvider::class,
            ConstantServiceProvider::class,
            ViewServiceProvider::class,
            ExceptionServiceProvider::class,
            TaxonomyServiceProvider::class,
            PostTypeServiceProvider::class,
            MetaServiceProvider::class,
            RoleServiceProvider::class,
            MediaServiceProvider::class,
            BlockBindingServiceProvider::class,
            WpRestAttributeServiceProvider::class,
            WpCliServiceProvider::class,
            CollectionServiceProvider::class,
            OptionServiceProvider::class,
            BlockServiceProvider::class,
            WordPressMailServiceProvider::class,
            HookServiceProvider::class,
            AsyncServiceProvider::class,
            PermalinkServiceProvider::class,
            ThemeServiceProvider::class,
            PluginServiceProvider::class,
            AssetServiceProvider::class,
            AjaxServiceProvider::class,
            AbilityServiceProvider::class,
            ConfigServiceProvider::class,
            QueryServiceProvider::class,
            ObjectCacheServiceProvider::class,
            SageDirectivesServiceProvider::class,
            WordPressEventServiceProvider::class,
            TemplateHierarchyServiceProvider::class,
            RouteServiceProvider::class,
            SchedulerServiceProvider::class,
            AuthServiceProvider::class,
            LoginServiceProvider::class,
            HashServiceProvider::class,
            WordPressServiceProvider::class,
            VersionCheckServiceProvider::class,
            DashboardServiceProvider::class,
            DoctorServiceProvider::class,
            DiagnosticsServiceProvider::class,
        ]);
    });

    it('offers nothing for publishing whose source file is missing from the framework', function (): void {
        (new PolloraServiceProvider(new Application(sys_get_temp_dir().'/pollora-provider-'.uniqid())))->boot();

        $missing = array_filter(
            array_keys(ServiceProvider::pathsToPublish(PolloraServiceProvider::class)),
            fn (string $source): bool => ! file_exists($source),
        );

        expect($missing)->toBe([])
            ->and(ServiceProvider::pathsToPublish(PolloraServiceProvider::class, 'public'))->toBe([]);
    });

    it('prefers the translations a site provides over the bundled ones', function (): void {
        $loaded = [];
        WordPressI18nStandIn::$locale = 'it_IT';
        WordPressI18nStandIn::$loader = (function (string $domain, string $file) use (&$loaded): bool {
            $loaded[] = [$domain, $file];

            return true;
        });

        (new PolloraServiceProvider(new Application(sys_get_temp_dir().'/pollora-provider-'.uniqid())))->boot();

        expect($loaded)->toBe([['pollora', WP_LANG_DIR.'/pollora/pollora-it_IT.mo']]);
    });

    it('falls back to the bundled translations when the site has none', function (): void {
        $loaded = [];
        WordPressI18nStandIn::$locale = 'nl_NL';
        WordPressI18nStandIn::$loader = (function (string $domain, string $file) use (&$loaded): bool {
            $loaded[] = $file;

            return false;
        });

        (new PolloraServiceProvider(new Application(sys_get_temp_dir().'/pollora-provider-'.uniqid())))->boot();

        expect($loaded)->toHaveCount(2)
            ->and($loaded[0])->toBe(WP_LANG_DIR.'/pollora/pollora-nl_NL.mo')
            ->and($loaded[1])->toEndWith('/resources/languages/pollora-nl_NL.mo')
            ->and(file_exists($loaded[1]))->toBeTrue();
    });
});
