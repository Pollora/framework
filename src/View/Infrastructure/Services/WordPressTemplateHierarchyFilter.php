<?php

declare(strict_types=1);

namespace Pollora\View\Infrastructure\Services;

use Illuminate\Support\Str;
use Illuminate\View\FileViewFinder;
use Illuminate\View\ViewFinderInterface;
use Pollora\Support\Domain\Value;
use Pollora\View\Application\UseCases\MakeTemplateIncludableUseCase;
use Pollora\View\Application\UseCases\ResolveBladeTemplateUseCase;
use Pollora\View\Domain\Contracts\TemplateFinderInterface;
use Pollora\View\Domain\Contracts\TemplateHierarchyFilterInterface;

/**
 * WordPress implementation of template hierarchy filtering.
 *
 * This implementation provides the WordPress-specific logic for
 * extending template hierarchy with Blade templates and handling
 * template resolution according to WordPress conventions.
 */
class WordPressTemplateHierarchyFilter implements TemplateHierarchyFilterInterface
{
    /**
     * Subdirectory levels of a theme root read for page templates, as WordPress reads them.
     */
    private const int THEME_ROOT_DEPTH = 1;

    /**
     * Never entered: a theme's `node_modules` alone can hold over 100,000 files. `vendor` is not listed, as
     * `resources/views/vendor` holds the views an application overrides.
     */
    private const array SKIPPED_DIRECTORY_NAMES = ['node_modules'];

    public function __construct(
        private readonly TemplateFinderInterface $templateFinder,
        private readonly ResolveBladeTemplateUseCase $resolveBladeTemplateUseCase,
        private readonly ViewFinderInterface $viewFinder,
        private readonly MakeTemplateIncludableUseCase $makeTemplateIncludable
    ) {}

    /**
     * Extend WordPress template hierarchy to include Blade templates.
     */
    public function extendTemplateHierarchy(array $files): array
    {
        // Get located Blade templates using our TemplateFinderInterface
        $templates = $this->templateFinder->locate($files);

        // Handle block themes if supported
        if (
            function_exists('wp_is_block_theme') &&
            wp_is_block_theme() &&
            function_exists('current_theme_supports') &&
            current_theme_supports('block-templates')
        ) {
            return $this->handleBlockThemeTemplates($templates, $files);
        }

        // For classic themes, prepend Blade templates to original list
        return [...$templates, ...$files];
    }

    /**
     * Resolve template for WordPress template_include filter.
     */
    public function resolveTemplateInclude(string $template): string
    {
        return $this->resolveBladeTemplateUseCase->execute($template);
    }

    /**
     * A plugin that answers from `template_redirect` may include the query
     * template itself (`include get_query_template('404')`, WooCommerce's
     * Review Order page): it gets a loader that renders the view. Outside
     * `template_redirect` the path is left alone — the FrontendController
     * resolves the hierarchy later and needs the Blade path, and WordPress's
     * own template loader must still meet the raw-output guard.
     */
    public function includableTemplate(string $template): string
    {
        if (! function_exists('doing_action') || ! doing_action('template_redirect')) {
            return $template;
        }

        return $this->makeTemplateIncludable->execute($template);
    }

    /**
     * Add Blade compatibility for theme templates.
     */
    public function extendThemeTemplates(array $templates, $theme, $post, string $postType): array
    {
        if (is_object($theme) && method_exists($theme, 'load_textdomain') && $theme->load_textdomain()) {
            /** @var \WP_Theme $theme */
            $theme->get('TextDomain');
        }

        $bladeTemplates = $this->getBladeThemeTemplates($postType);

        return array_merge($templates, $bladeTemplates);
    }

    /**
     * Handle template hierarchy for block themes.
     *
     * @param  array<string>  $templates  Located Blade templates
     * @param  array<string>  $files  Original template files
     * @return array<string>
     */
    private function handleBlockThemeTemplates(array $templates, array $files): array
    {
        $pages = [];

        // Handle custom page templates
        if (function_exists('get_page_template_slug')) {
            $template = get_page_template_slug();
            if ($template) {
                $pages = array_filter(
                    $templates,
                    fn (string $file): bool => str_contains($file, (string) $template)
                );

                $templates = array_diff($templates, $pages);
            }
        }

        // Group templates by base name to avoid duplicates
        return array_map(Value::string(...), collect([...$pages, ...$files, ...$templates])
            ->groupBy(fn ($item) => Str::of($item)->afterLast('/')->before('.'))
            ->flatten()
            ->toArray());
    }

    /**
     * Get Blade theme templates with Template Name headers.
     *
     * Scans the view paths for .blade.php files containing a
     * {{-- Template Name: ... --}} header (WordPress convention).
     *
     * @param  string  $postType  Post type to get templates for
     * @return array<string, string> Relative path => template name
     */
    private function getBladeThemeTemplates(string $postType = ''): array
    {
        // Check cache first
        if (function_exists('wp_cache_get')) {
            $cached = wp_cache_get('pollora/theme_templates', 'themes');
            if (is_array($cached) && isset($cached[$postType])) {
                return Value::stringMap($cached[$postType]);
            }
        }

        $allTemplates = [];

        /** @var FileViewFinder $viewFinder */
        $viewFinder = $this->viewFinder;
        $viewPaths = $this->existingViewPaths(Value::stringList($viewFinder->getPaths()));

        // Last to first, so the path the view finder reads first wins a relative path both hold, as it does when
        // the template is rendered (the active theme over its parent).
        foreach (array_reverse($viewPaths) as $viewPath) {
            $otherViewPaths = array_values(array_diff($viewPaths, [$viewPath]));

            $this->scanDirectoryForTemplates(
                $viewPath,
                $viewPath,
                $allTemplates,
                $otherViewPaths,
                $this->isThemeRoot($viewPath) ? self::THEME_ROOT_DEPTH : -1,
            );
        }

        // Filter by post type
        $filtered = [];
        foreach ($allTemplates as $file => $data) {
            if ($postType === '' || in_array($postType, $data['post_types'], true)) {
                $filtered[$file] = $data['name'];
            }
        }

        // Cache per post type
        if (function_exists('wp_cache_set')) {
            $existing = [];
            if (function_exists('wp_cache_get')) {
                $existing = Value::array(wp_cache_get('pollora/theme_templates', 'themes'));
            }

            $existing[$postType] = $filtered;
            wp_cache_set('pollora/theme_templates', $existing, 'themes');
        }

        return $filtered;
    }

    /**
     * The existing view paths, each once: a path registered twice, or under two spellings, is read once.
     *
     * @param  array<int, string>  $paths
     * @return array<int, string> Real paths, in the view finder's order
     */
    private function existingViewPaths(array $paths): array
    {
        $existing = [];

        foreach ($paths as $path) {
            $real = is_dir($path) ? realpath($path) : false;

            if ($real !== false && ! in_array($real, $existing, true)) {
                $existing[] = $real;
            }
        }

        return $existing;
    }

    /**
     * A theme registers its root as a view path for the PHP stubs WordPress needs. Its `style.css` tells it apart.
     */
    private function isThemeRoot(string $path): bool
    {
        return is_file($path.DIRECTORY_SEPARATOR.'style.css');
    }

    /**
     * Scan a directory for Blade templates with Template Name headers.
     *
     * A theme root is read as WordPress reads it for page templates: its files and one level of subdirectories.
     * Walking it all would read its `node_modules`, and list a second time the templates of its `resources/views`,
     * which is a view path of its own.
     *
     * @param  string  $directory  Directory to scan
     * @param  string  $basePath  Base path for relative path calculation
     * @param  array<string, array{name: string, post_types: array<string>}>  $templates  Collected templates
     * @param  array<int, string>  $skippedDirectories  Real paths not to enter (the other view paths)
     * @param  int  $maxDepth  Subdirectory levels to enter, -1 for all
     */
    private function scanDirectoryForTemplates(
        string $directory,
        string $basePath,
        array &$templates,
        array $skippedDirectories = [],
        int $maxDepth = -1,
    ): void {
        $directories = new \RecursiveCallbackFilterIterator(
            new \RecursiveDirectoryIterator($directory, \FilesystemIterator::SKIP_DOTS),
            static function (\SplFileInfo $file) use ($skippedDirectories): bool {
                if (! $file->isDir()) {
                    return true;
                }

                if (in_array($file->getFilename(), self::SKIPPED_DIRECTORY_NAMES, true)) {
                    return false;
                }

                return ! in_array($file->getRealPath(), $skippedDirectories, true);
            }
        );

        $iterator = new \RecursiveIteratorIterator($directories);
        $iterator->setMaxDepth($maxDepth);

        foreach ($iterator as $file) {
            if (! $file instanceof \SplFileInfo || ! $file->isFile()) {
                continue;
            }

            if (! str_ends_with($file->getFilename(), '.blade.php')) {
                continue;
            }

            $content = file_get_contents($file->getPathname(), false, null, 0, 8192);
            if ($content === false) {
                continue;
            }

            // Match: {{-- Template Name: My Template --}}
            if (! preg_match('/\{\{--\s*Template Name:\s*(.+?)\s*--\}\}/', $content, $matches)) {
                continue;
            }

            $relativePath = ltrim(str_replace($basePath, '', $file->getPathname()), '/\\');

            $postTypes = ['page'];
            if (preg_match('/\{\{--\s*Template Post Type:\s*(.+?)\s*--\}\}/', $content, $ptMatches)) {
                $postTypes = array_map(trim(...), explode(',', $ptMatches[1]));
            }

            $templates[$relativePath] = [
                'name' => trim($matches[1]),
                'post_types' => $postTypes,
            ];
        }
    }
}
