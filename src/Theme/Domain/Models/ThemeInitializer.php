<?php

declare(strict_types=1);

namespace Pollora\Theme\Domain\Models;

use Pollora\Asset\Application\Services\AssetManager;
use Pollora\Config\Domain\Contracts\ConfigRepositoryInterface;
use Pollora\Hook\Domain\Contract\Action;
use Pollora\Hook\Domain\Contract\Filter;
use Pollora\Support\Domain\Value;
use Pollora\Theme\Domain\Contracts\ContainerInterface;
use Pollora\Theme\Domain\Contracts\ContentUrlResolverInterface;
use Pollora\Theme\Domain\Contracts\ThemeAssetUrlResolverInterface;
use Pollora\Theme\Domain\Contracts\ThemeComponent;
use Pollora\Theme\Domain\Contracts\ThemeModuleInterface;
use Pollora\Theme\Domain\Contracts\ThemeRegistrarInterface;
use Pollora\Theme\Domain\Contracts\ThemeService;
use Pollora\Theme\Domain\Contracts\WordPressThemeInterface;
use Pollora\Theme\Domain\Exceptions\ThemeSetupException;
use Pollora\Theme\Domain\Support\ThemeConfig;

/**
 * Theme initializer for self-registered themes.
 *
 * This version works with themes that register themselves via functions.php
 * instead of relying on automatic discovery and database queries.
 */
class ThemeInitializer implements ThemeComponent
{
    /** @var string Set by the constructor, then by the active theme */
    protected $themeRoot;

    /** @var object|null */
    protected $wp_theme;

    protected Action $action;

    protected Filter $filter;

    protected ?ThemeService $themeService = null;

    protected WordPressThemeInterface $wpTheme;

    protected ThemeRegistrarInterface $registrar;

    /**
     * Create a new self-registered theme initializer
     */
    public function __construct(
        protected ContainerInterface $app,
        protected ConfigRepositoryInterface $config
    ) {
        // Get theme root safely - use fallback if ThemeConfig is not initialized yet
        try {
            $this->themeRoot = Value::string(ThemeConfig::get('path', base_path('themes')), base_path('themes'));
        } catch (\RuntimeException) {
            // Fallback if ThemeConfig is not initialized yet
            $this->themeRoot = base_path('themes');
        }

        $this->action = $this->app->get(Action::class);
        $this->filter = $this->app->get(Filter::class);
        $this->wpTheme = $this->app->get(WordPressThemeInterface::class);
        $this->registrar = $this->app->get(ThemeRegistrarInterface::class);

        $this->filter->add('pre_option_stylesheet_root', $this->resetThemeRootOption(...));
        $this->filter->add('pre_option_template_root', $this->resetThemeRootOption(...));
    }

    /**
     * Get the ThemeService, resolving it if not already done
     */
    protected function getThemeService(): ThemeService
    {
        if (! $this->themeService instanceof ThemeService) {
            $service = $this->app->get(ThemeService::class);

            // Fallback to 'theme' binding if ThemeService interface isn't registered yet
            if (! $service instanceof ThemeService) {
                $service = $this->app->get('theme');
            }

            if (! $service instanceof ThemeService) {
                throw ThemeSetupException::serviceNotRegistered();
            }

            $this->themeService = $service;
        }

        return $this->themeService;
    }

    /**
     * Register the theme initializer.
     *
     * Hooks into 'after_setup_theme' at priority 1 to initialize the theme
     * early in the WordPress lifecycle, and overrides the theme URI for
     * proper asset resolution.
     */
    public function register(): void
    {
        $this->action->add('after_setup_theme', $this->initializeTheme(...), 1);
        $this->overrideThemeUri();
    }

    /**
     * Force template and stylesheet root to the configured theme path.
     *
     * Overrides any stale absolute path stored in wp_options,
     * ensuring WordPress always uses the correct theme root.
     */
    protected function resetThemeRootOption(string|bool $path): string
    {
        return $this->themeRoot;
    }

    /**
     * Initialize the theme
     */
    private function initializeTheme(): void
    {
        // Get the active theme from the registrar
        $activeTheme = $this->registrar->getActiveTheme();

        if ($activeTheme instanceof ThemeModuleInterface) {
            // The directory holding the themes, not the theme's own directory:
            // this feeds the stylesheet_root and template_root options, which
            // WordPress joins with the stylesheet name to locate the theme.
            $this->themeRoot = dirname($activeTheme->getPath());

            // Register theme directory with WordPress
            $this->wpTheme->registerThemeDirectory($this->themeRoot);

            // Set up theme metadata
            $this->setThemes($activeTheme->getName());
        } else {
            // No theme registered - this is expected behavior
            // Themes must register themselves via functions.php
            return;
        }

        $this->registerThemeProvider();

        // Theme directories are now registered centrally in ThemeServiceProvider
        // No need to manage $GLOBALS['wp_theme_directories'] here

        // Use the interface to get the theme instance
        $theme = $this->wpTheme->getTheme();
        $this->wp_theme = $theme;

        // Use our specialized container interface
        $this->app->bindShared('wp.theme', fn (): object => $theme);
    }

    /**
     * Register theme providers
     */
    private function registerThemeProvider(): void
    {
        $providers = (array) ThemeConfig::get('providers', []);

        foreach ($providers as $provider) {
            if (! is_string($provider) && ! is_object($provider)) {
                continue;
            }

            // Using our specialized container interface
            $this->app->registerProvider($provider);
        }
    }

    /**
     * Set up themes
     */
    public function setThemes(?string $themeName = null): void
    {
        // Theme name is required for self-registered themes
        if (in_array($themeName, [null, '', '0'], true)) {
            throw ThemeSetupException::nameRequired();
        }

        $this->getThemeService()->load($themeName);
    }

    /**
     * Check if the theme is identical to the given theme
     *
     * @param  string  $childTheme  Stylesheet name of the theme to compare
     */
    public function isThemeIdentical($childTheme): bool
    {
        // Use the interface instead of direct function call
        return $this->wpTheme->getTemplate() === $childTheme;
    }

    /**
     * Merge configuration from a file
     *
     * @param  string  $path  Path of the PHP configuration file
     */
    protected function mergeConfigFrom($path, string $key): void
    {
        $config = $this->app->getConfig($key, []);
        if (! file_exists($path)) {
            return;
        }

        $this->app->setConfig($key, array_merge(Value::array(require $path), Value::array($config)));
    }

    /**
     * Resolve theme file URLs through the theme's Vite build.
     *
     * A theme's own directory is not web-served on a Pollora project — only
     * the build output under `/build/theme/{slug}` is — so the only address a
     * theme file can have is the one Vite gave it. This is what makes
     * `get_theme_file_uri()` answer something a browser can fetch.
     */
    public function overrideThemeUri(): void
    {
        $this->filter->add('theme_root_uri', $this->resolveThemeRootUri(...));
        $this->filter->add('theme_file_uri', $this->resolveThemeFileUri(...), 10, 2);
    }

    /**
     * Keep a filesystem path out of every URL WordPress derives from the
     * theme root.
     *
     * `get_theme_root_uri()` can only turn a theme root into a URL when that
     * root sits under WP_CONTENT_DIR. A Pollora project keeps its themes at
     * the project root instead — registered, deliberately, outside content —
     * and for a root it cannot map WordPress falls back to returning the path
     * verbatim. So `get_stylesheet_directory_uri()` answered
     * `/var/www/html/themes/apiary`, and so did everything built from it.
     *
     * That is not only wrong, it is public. WordPress's speculative-loading
     * rules exclude the theme directory by URL, so the server's filesystem
     * layout was printed into the `<head>` of every page on the front end —
     * measured, one occurrence per page.
     *
     * Only an answer that is not a URL is replaced, so a project that does
     * keep its themes under content — where WordPress maps the root itself —
     * is left exactly as it was.
     *
     * @param  mixed  $uri  The URI WordPress resolved, or the path it fell back to
     * @return mixed A URL
     */
    public function resolveThemeRootUri(mixed $uri): mixed
    {
        if (! is_string($uri) || preg_match('#^(https?:)?//#i', $uri) === 1) {
            return $uri;
        }

        // Where WordPress itself would have put them. Theme files are not
        // served from there either — the build is the only address a theme
        // asset has, which is what theme_file_uri now answers — but a URL
        // that does not resolve is still better than a path that says where
        // the site lives on disk.
        return $this->app->get(ContentUrlResolverInterface::class)->contentUrl('themes');
    }

    /**
     * Answer `get_theme_file_uri()` with the built asset, or leave it alone.
     *
     * WordPress hands the filter both the URL it built and **the file it was
     * asked for**, relative to the theme. The file is what matters here, and
     * it used to be thrown away: the previous implementation recovered it by
     * subtracting `get_stylesheet_directory_uri()` from the URL by hand, then
     * handed the result to the asset resolver, which prefixes the container's
     * own root — so `resources/assets/app.js` was looked up as
     * `resources/assets/resources/assets/app.js` and never found. Every call
     * returned an empty string, on the front end as much as anywhere else,
     * and the failure was logged and swallowed.
     *
     * Anything the build does not know about is handed back untouched rather
     * than emptied. A caller that gets WordPress's own answer can at least
     * see what went wrong; a caller that gets `''` cannot.
     *
     * @param  mixed  $url  The URL WordPress built
     * @param  mixed  $file  The file asked for, relative to the theme root
     * @return mixed The built asset URL, or WordPress's own answer
     */
    public function resolveThemeFileUri(mixed $url, mixed $file = ''): mixed
    {
        if (! is_string($file) || trim($file) === '') {
            return $url;
        }

        return $this->builtAssetUrl($file) ?? $url;
    }

    /**
     * The URL Vite gave a file, if it built one.
     */
    protected function builtAssetUrl(string $file): ?string
    {
        foreach ($this->manifestCandidates($file, $this->assetRoot()) as $candidate) {
            try {
                $url = $this->app->get(ThemeAssetUrlResolverInterface::class)->assetUrl($candidate);
            } catch (\Throwable) {
                // The asset resolver means to swallow a missing manifest
                // entry, but it logs before returning, and the logger is
                // itself something that can be absent. An exception escaping
                // here would break get_theme_file_uri() for every caller — the
                // opposite of the fallback this method exists to provide.
                continue;
            }

            if ($url !== '') {
                return $url;
            }
        }

        return null;
    }

    /**
     * The spellings under which a theme-relative file may sit in the manifest.
     *
     * The asset container prefixes every lookup with its own root — normally
     * `resources/assets/` — while `get_theme_file_uri()` is given a path from
     * the theme's root. The two meet in one of two ways, and both are tried:
     * the caller already spelled the container root, in which case it has to
     * come off before the container puts it back; or the caller spelled the
     * path the container expects, in which case it passes straight through.
     *
     * @return list<string>
     */
    public function manifestCandidates(string $file, string $assetRoot): array
    {
        $file = trim($file, " \t\n\r\0\x0B/");
        $assetRoot = trim($assetRoot, " \t\n\r\0\x0B/");

        $candidates = [];

        if ($assetRoot !== '' && str_starts_with($file, $assetRoot.'/')) {
            $candidates[] = substr($file, strlen($assetRoot) + 1);
        }

        $candidates[] = $file;

        // The container root is a directory, not a file: asking the manifest
        // for it answers nothing and only costs a lookup.
        return array_values(array_unique(array_filter(
            $candidates,
            fn (string $candidate): bool => $candidate !== '' && $candidate !== $assetRoot
        )));
    }

    /**
     * The container root every manifest lookup is prefixed with.
     */
    protected function assetRoot(): string
    {
        try {
            $container = $this->app->get(AssetManager::class)->getContainer('theme');

            return $container?->getBasePath() ?? '';
        } catch (\Throwable) {
            return '';
        }
    }
}
