<?php

declare(strict_types=1);

namespace Pollora\WordPress;

use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Request;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Pollora\Application\Application\Services\ConsoleDetectionService;
use Pollora\Application\Domain\Contracts\DebugDetectorInterface;
use Pollora\Hook\Domain\Contract\Action;
use Pollora\Support\Domain\Value;
use Pollora\Support\Facades\Constant;
use Pollora\Support\WordPress;
use Pollora\Testing\WordPressLoadRecorder;
use Pollora\WordPress\Events\WordPressBooting;
use Pollora\WordPress\Infrastructure\Services\ThirdPartyErrorHandler;

class Bootstrap
{
    use QueryTrait;

    protected ConsoleDetectionService $consoleDetectionService;

    /**
     * Database configuration array.
     *
     * @var array<mixed>
     */
    private array $db;

    public function __construct(?ConsoleDetectionService $consoleDetectionService, protected DebugDetectorInterface $debugDetector, protected Action $action)
    {
        $this->consoleDetectionService = $consoleDetectionService ?? resolve(ConsoleDetectionService::class);
    }

    /**
     * Register Bootstrap configurations.
     */
    public function register(): void
    {
        $this->maybeForceUrlScheme();
        $this->setConfig();
        $this->ensureAddFilterExists();
        $this->fixMultisiteHome();
    }

    /**
     * Keep the main site of a network from answering with the `/cms` home URL.
     *
     * Registered before WordPress loads, so every read of the option is covered.
     * Does nothing on a single site, where WP_HOME already decides.
     */
    private function fixMultisiteHome(): void
    {
        if (! Multisite::isConfigured()) {
            return;
        }

        $appUrl = AppUrl::normalize(Value::string(config('app.url')));

        add_filter('option_home', static fn (mixed $home): mixed => Multisite::isMainSite(Value::map($GLOBALS))
            ? Multisite::mainSiteHome($home, $appUrl)
            : $home);
    }

    /**
     * Boot WordPress and set up configurations.
     */
    public function boot(): void
    {
        $this->db = Value::array(DB::getConfig());
        $this->setDatabaseConstants();

        // Before WordPress loads: its own warnings and those of plugins must not end the request
        ThirdPartyErrorHandler::register(
            $this->thirdPartyDirectories(...),
            static function (string $message, array $context): void {
                Log::channel('wordpress')->warning($message, $context);
            },
        );

        if ($this->isDatabaseConfigured()) {
            $this->withWordPressErrorHandling(function (): void {
                $this->loadWordPressSettings();
            });
        }

        if ($this->consoleDetectionService->isConsole() && ! $this->isWordPressInstalled()) {
            Constant::queue('WP_INSTALLING', true);
            Constant::apply();
        }

        if (! $this->consoleDetectionService->isConsole() && $this->isWordPressInstalled()) {
            $this->withWordPressErrorHandling(function (): void {
                $this->runWp();
            });
        }

        $this->setupActionHooks();
    }

    /**
     * Where the code the project did not write lives. Read at each error: WordPress
     * defines the plugin directories while it loads.
     *
     * @return list<string>
     */
    private function thirdPartyDirectories(): array
    {
        $directories = [];

        foreach (['ABSPATH', 'WP_PLUGIN_DIR', 'WPMU_PLUGIN_DIR'] as $constant) {
            $directory = defined($constant) ? constant($constant) : null;

            if (is_string($directory)) {
                $directories[] = $directory;
            }
        }

        return $directories;
    }

    /**
     * Execute a callback with WordPress-safe error handling.
     *
     * Temporarily replaces Laravel's error handler with a basic one that
     * does not resolve container services on deprecation warnings.
     */
    private function withWordPressErrorHandling(callable $callback): void
    {
        $previousHandler = set_error_handler(function (int $level, string $message, string $file = '', int $line = 0) use (&$previousHandler): bool {
            // Silently ignore deprecation warnings from WordPress/plugins
            if (in_array($level, [E_DEPRECATED, E_USER_DEPRECATED], true)) {
                return true;
            }

            // Forward all other errors to the previous handler (Laravel's)
            if ($previousHandler !== null) {
                // As PHP reads it: only false hands the error on to the internal handler
                return $previousHandler($level, $message, $file, $line) !== false;
            }

            return false;
        });

        try {
            $callback();
        } finally {
            restore_error_handler();
        }
    }

    /**
     * Ensure the WordPress add_filter function is available.
     */
    private function ensureAddFilterExists(): void
    {
        if (! function_exists('add_filter')) {
            require_once ABSPATH.'/wp-includes/plugin.php';
        }
    }

    /**
     * Load WordPress settings and initialize core global variables.
     */
    private function loadWordPressSettings(): void
    {
        /**
         * Version information for the current WordPress release.
         *
         * These can't be directly globalized in version.php. When updating,
         * include version.php from another installation and don't override
         * these values if already set.
         *
         * @global string $wp_version             The WordPress version string.
         * @global int    $wp_db_version          WordPress database version.
         * @global string $tinymce_version        TinyMCE version.
         * @global string $required_php_version   The required PHP version string.
         * @global string $required_mysql_version The required MySQL version string.
         * @global string $wp_local_package       Locale code of the package.
         */
        global $wp_version;
        global $wp_db_version;
        global $tinymce_version;
        global $required_php_version;
        global $required_mysql_version;
        global $wp_local_package;

        /**
         * WordPress Hooks and Actions.
         *
         * @global WP_Hook[] $wp_filter          Storage for all hooks registered with WordPress.
         * @global int[]     $wp_actions         Stores the number of times each action has been triggered.
         * @global int[]     $wp_filters         Stores the number of times each filter has been applied.
         * @global string[]  $wp_current_filter  Stack of current filters being executed.
         */
        global $wp_filter;
        global $wp_actions;
        global $wp_filters;
        global $wp_current_filter;

        $table_prefix = $this->db['prefix'];

        if ($this->consoleDetectionService->isConsole() && ! $this->isWordPressInstalled()) {
            define('SHORTINIT', true);
        }

        // Apply lightweight mode filters before WordPress loads
        $lightweight = $this->isLightweightRequest();

        if ($lightweight) {
            $this->applyLightweightFilters();
        }

        event(new WordPressBooting($lightweight));

        if (! $this->consoleDetectionService->isWpCli()) {
            // Tests using IsolatesWordPressHooks need to know which hooks the load added
            $record = app()->runningUnitTests();
            $alreadyLoaded = $record && in_array(realpath(ABSPATH.'wp-settings.php'), get_included_files(), true);

            if ($record) {
                WordPressLoadRecorder::start();
            }

            require_once ABSPATH.'wp-settings.php';

            if ($record) {
                WordPressLoadRecorder::finish($alreadyLoaded);
            }
        }
    }

    /**
     * Determine if the current request should load WordPress in lightweight mode.
     *
     * API routes (prefixed /api/) trigger lightweight mode, which skips loading
     * most plugins and prevents WordPress from running its full query cycle.
     * The theme is still loaded so that theme-registered routes and services work.
     */
    private function isLightweightRequest(): bool
    {
        if ($this->consoleDetectionService->isConsole()) {
            return false;
        }

        $uri = parse_url($this->serverString('REQUEST_URI'), PHP_URL_PATH);
        $uri = is_string($uri) ? $uri : '';

        return str_starts_with($uri, '/api/');
    }

    /**
     * Apply WordPress filters that reduce the bootstrap footprint.
     *
     * These filters are placed BEFORE wp-settings.php is loaded, so they
     * intercept WordPress at the right moment:
     *
     * - `pre_option_active_plugins`: returns empty array → no plugins loaded
     * - WP_USE_THEMES is already false for /api/ requests (set in defineWordPressConstants)
     *
     * The theme itself is still loaded (needed for routes, controllers, services).
     * Plugins that are needed for specific API routes can be loaded on-demand
     * via the 'wordpress.api_plugins' config key.
     */
    private function applyLightweightFilters(): void
    {
        $apiPlugins = config('wordpress.api_plugins');

        // null or ['*'] = load all plugins normally
        if ($apiPlugins === null) {
            return;
        }

        $apiPlugins = Value::stringList((array) $apiPlugins);

        if (in_array('*', $apiPlugins, true)) {
            return;
        }

        // No plugins allowed: short-circuit immediately
        if ($apiPlugins === []) {
            add_filter('pre_option_active_plugins', '__return_empty_array');

            return;
        }

        // Selective loading: read the real list via DB to avoid recursion,
        // then filter it down to only the allowed plugins.
        $allowedPlugins = $this->resolveAllowedPlugins($apiPlugins);

        add_filter('pre_option_active_plugins', fn (): array => $allowedPlugins);
    }

    /**
     * Read active plugins from the database and filter to only allowed ones.
     *
     * Uses a direct DB query to avoid triggering the pre_option filter recursion.
     *
     * @param  array<string>  $apiPlugins
     * @return array<mixed>
     */
    private function resolveAllowedPlugins(array $apiPlugins): array
    {
        try {
            $raw = DB::table('options')
                ->where('option_name', 'active_plugins')
                ->value('option_value');

            $allPlugins = is_string($raw) && $raw !== '' ? Value::stringList((array) @unserialize($raw, ['allowed_classes' => false])) : []; // nosemgrep -- allowed_classes is false: no object can be instantiated
        } catch (\Throwable) {
            return [];
        }

        return array_values(array_filter($allPlugins, function (string $plugin) use ($apiPlugins): bool {
            $pluginDir = dirname($plugin);

            foreach ($apiPlugins as $pattern) {
                // Exact match on directory or full basename
                if ($pattern === $pluginDir || $pattern === $plugin) {
                    return true;
                }

                // Glob-style wildcard (e.g. 'woocommerce*' matches 'woocommerce-subscriptions')
                if (str_contains($pattern, '*') && fnmatch($pattern, $pluginDir)) {
                    return true;
                }
            }

            return false;
        }));
    }

    /**
     * Set up necessary WordPress action hooks.
     */
    private function setupActionHooks(): void
    {
        if ($this->consoleDetectionService->isWpCli()) {
            $this->action->add('init', $this->fixNetworkUrl(...), 1);
        } else {
            $this->fixNetworkUrl();
        }

        $this->guardAgainstRawTemplateOutput();
    }

    /**
     * Keep WordPress from printing a Blade template as text.
     *
     * Pollora renders the template hierarchy through Laravel, so the files it
     * puts in that hierarchy are Blade sources. WordPress's own
     * template-loader.php `include`s whatever the hierarchy hands it, and a
     * Blade file included by PHP is printed verbatim — directives, comments
     * and all. Anything reaching that loader in a Pollora site has bypassed
     * Laravel: `/cms/`, the WordPress installation root, is served by
     * WordPress's own index.php and was answering with the source of
     * 404.blade.php.
     *
     * A front-end request that ended up there was looking for the site, which
     * lives at the home URL, so it is sent there rather than shown a blank
     * page or a file it should never see.
     */
    private function guardAgainstRawTemplateOutput(): void
    {
        if (! function_exists('add_filter')) {
            return;
        }

        add_filter('template_include', function ($template) {
            if (! is_string($template) || ! str_ends_with($template, '.blade.php')) {
                return $template;
            }

            if ($this->laravelIsServingTheRequest()) {
                return $template;
            }

            if (function_exists('wp_safe_redirect') && function_exists('home_url')) {
                wp_safe_redirect(home_url('/'), 302);
                exit;
            }

            // No way to redirect: an empty template beats printing the source.
            return '';
        }, PHP_INT_MAX);
    }

    /**
     * Force HTTPS scheme if the site is secured.
     */
    private function maybeForceUrlScheme(): void
    {
        if (is_secured()) {
            URL::forceScheme('https');
        }
    }

    /**
     * Rewrite network URL based on the given parameters.
     *
     * WordPress calls the `network_site_url` filter with `$scheme` set to null
     * whenever no explicit scheme is requested (see `network_site_url()` in
     * wp-includes/link-template.php, whose signature is
     * `network_site_url( $path = '', $scheme = null )`). The parameter must
     * therefore be nullable, otherwise every multisite request fatals with a
     * TypeError under PHP 8. `set_url_scheme()` already handles a null scheme.
     *
     * @param  string  $url  The original URL.
     * @param  string  $path  The requested path.
     * @param  string|null  $scheme  The scheme (http, https, relative) or null.
     * @return string The rewritten URL.
     */
    public function rewriteNetworkUrl(string $url, string $path = '', ?string $scheme = null): string
    {
        $url = $scheme !== 'relative' ? set_url_scheme(
            (is_secured() ? 'https://' : 'http://').(new WordPress)->site()->domain.(new WordPress)->site()->path,
            $scheme
        ) : (new WordPress)->site()->path;

        if ($path !== '' && $path !== '0') {
            $url .= strtr('public/cms/', ['public/' => '']).ltrim(
                Str::of($path)
                    ->replaceMatches('/[^a-zA-Z0-9\-\_\/\.]/', '')
                    ->toString(),
                '/'
            );
        }

        return $url;
    }

    /**
     * Set the WordPress configuration constants.
     */
    private function setConfig(): void
    {
        $this->defineWordPressConstants();
        $this->setLocationConstants();

        if ($this->consoleDetectionService->isConsole()) {
            $this->setConsoleServerVariables();
        }
    }

    /**
     * Define WordPress constants.
     */
    private function defineWordPressConstants(): void
    {
        // Define default constants
        Constant::queue('WP_USE_THEMES', ! $this->consoleDetectionService->isConsole() && ! str_starts_with($this->serverString('REQUEST_URI'), '/cms/'));

        Constant::queue('WP_AUTO_UPDATE_CORE', false);
        // Constant::queue('DISALLOW_FILE_MODS', true);
        // Constant::queue('DISALLOW_FILE_EDIT', true);
        Constant::queue('DISABLE_WP_CRON', true);
        Constant::queue('WP_POST_REVISIONS', 5);

        $debugMode = $this->debugDetector->isDebugMode();
        Constant::queue('WP_DEBUG', $debugMode);
        Constant::queue('WP_DEBUG_DISPLAY', $debugMode);
        Constant::queue('WP_DEFAULT_THEME', 'default');

        Constant::queue('JETPACK_DEV_DEBUG', $debugMode);

        if (! function_exists('getenv') || getenv('WP_ENVIRONMENT_TYPE') === false) {
            Constant::queue('WP_ENVIRONMENT_TYPE', match (config('app.env')) {
                'local' => 'local',
                'dev', 'development', 'testing' => 'development',
                'staging' => 'staging',
                default => 'production',
            });
        }

        foreach ((array) config('wordpress.constants', []) as $key => $value) {
            $key = strtoupper((string) $key);
            Constant::queue($key, $value);
        }

        Constant::apply();
    }

    /**
     * Fix network URL settings.
     */
    public function fixNetworkUrl(): void
    {
        $this->action->add('network_site_url', $this->rewriteNetworkUrl(...), 10, 3);
    }

    /**
     * Set WordPress database constants based on Laravel configuration.
     */
    private function setDatabaseConstants(): void
    {
        // Mapping of WordPress database constants to configuration keys
        $constants = [
            'DB_NAME' => 'database',
            'DB_USER' => 'username',
            'DB_PASSWORD' => 'password',
            // For DB_HOST, we will append the port if provided
            'DB_HOST' => 'host',
            'DB_CHARSET' => 'charset',
            'DB_COLLATE' => 'collation',
            'DB_PREFIX' => 'prefix',
        ];

        foreach ($constants as $constant => $key) {
            if (! isset($this->db[$key])) {
                continue;
            }

            // If setting DB_HOST and a port is provided, concatenate host and port
            if ($constant === 'DB_HOST' && isset($this->db['port']) && $this->db['port']) {
                Constant::queue($constant, Value::string($this->db[$key]).':'.Value::string($this->db['port']));
            } else {
                Constant::queue($constant, $this->db[$key]);
            }
        }

        Constant::apply();
    }

    private function setLocationConstants(): void
    {
        // Define base paths first to avoid undefined constants
        $wpPath = 'public/cms/';
        $basePath = App::basePath().DIRECTORY_SEPARATOR;
        $contentPath = 'public/content';

        // Queue constants
        Constant::queue('WP_PATH', $wpPath);

        if (! defined('ABSPATH')) {
            Constant::queue('ABSPATH', $basePath.$wpPath);
        }

        $appUrl = AppUrl::normalize(Value::string(config('app.url')));

        // In a network WordPress ignores these two constants for the sites it stores itself.
        if (! Multisite::isConfigured()) {
            Constant::queue('WP_SITEURL', rtrim($appUrl, '/').'/'.ltrim(str_replace('public/', '', $wpPath), '/'));
            Constant::queue('WP_HOME', $appUrl);
        }

        Constant::queue('WP_CONTENT_DIR', $basePath.$contentPath);
        Constant::queue('WP_CONTENT_URL', rtrim($appUrl, '/').'/content');

        // Apply constants once all are queued
        Constant::apply();
    }

    private function setConsoleServerVariables(): void
    {
        $_SERVER['SERVER_PROTOCOL'] = 'https';
        $appUrl = Value::string(config('app.url'));

        if (! Multisite::isConfigured()) {
            $_SERVER['HTTP_HOST'] = AppUrl::host($appUrl) ?? 'localhost';

            return;
        }

        // WP-CLI sets the selected host (including its port) and URI before
        // it loads wp-config.php. On a network, replacing that host would
        // silently select the main site for a subdomain or mapped domain.
        $server = $_SERVER;
        $wpCliHost = $this->consoleDetectionService->isWpCli()
            ? Value::nullableString($server['HTTP_HOST'] ?? null)
            : null;

        $_SERVER['HTTP_HOST'] = $wpCliHost !== null && $wpCliHost !== ''
            ? $wpCliHost
            : Multisite::consoleHost($appUrl);
        $_SERVER['REQUEST_URI'] ??= Multisite::consoleRequestUri($appUrl);

        $this->explainSilentConsoleRedirect($this->serverString('HTTP_HOST'));
    }

    /**
     * A server variable of the current request as a string: '' when it is
     * missing, or not a string.
     */
    private function serverString(string $key): string
    {
        $value = Request::server($key);

        return is_string($value) ? $value : '';
    }

    /**
     * Say why a console command stopped when WordPress redirected it.
     *
     * A network that does not recognise the host sends a `Location` header and
     * exits before any command runs: the console shows nothing and exits 0.
     * The shutdown function reads the redirect status that remains and turns
     * the silence into a message and a failing exit code.
     */
    private function explainSilentConsoleRedirect(string $host): void
    {
        register_shutdown_function(static function () use ($host): void {
            // Without an argument http_response_code() gives the status, or false outside a web server.
            $status = http_response_code();

            if (! Multisite::isRedirectStatus(is_int($status) ? $status : false)) {
                return;
            }

            $domain = defined('DOMAIN_CURRENT_SITE') ? Value::string(constant('DOMAIN_CURRENT_SITE')) : null;

            fwrite(STDERR, Multisite::redirectMessage($host, $domain));

            exit(1);
        });
    }
}
