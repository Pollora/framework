<?php

declare(strict_types=1);

namespace Pollora\Theme\UI\Console;

use Composer\InstalledVersions;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Contracts\Console\PromptsForMissingInput;
use Pollora\Console\Concerns\PromptsForMissingOption;
use Pollora\Console\Concerns\ReplacesExistingDirectory;
use Pollora\Console\Contracts\PromptsForMissingOption as PromptsForMissingOptionContract;
use Pollora\Console\Support\ConsoleInput;
use Pollora\Modules\Infrastructure\Services\ModuleScaffolderService;
use Pollora\Support\Domain\Value;
use Pollora\Support\NpmRunner;
use Pollora\Theme\Application\Services\ThemeAvailability;
use Pollora\Theme\Domain\Models\ThemeMetadata;
use Pollora\Translation\Domain\Contracts\TranslationCompilerInterface;
use Pollora\Translation\Infrastructure\Services\GettextMoCompiler;
use Symfony\Component\Process\Process;

use function Laravel\Prompts\confirm;
use function Laravel\Prompts\multiselect;
use function Laravel\Prompts\select;
use function Laravel\Prompts\text;

/**
 * Artisan command to scaffold a new theme directory structure.
 *
 * This command creates a new theme by downloading from a GitHub repository,
 * performing string replacements, running npm install/build, and optionally
 * setting the theme as the active WordPress theme.
 */
#[Description('Generate theme structure by downloading from GitHub repository')]
#[Signature('pollora:make:theme {name} {--theme-author= : Theme author name} {--theme-author-uri= : Theme author URI} {--theme-uri= : Theme URI} {--theme-description= : Theme description} {--theme-version= : Theme version} {--repository= : GitHub repository to download (owner/repo format)} {--repo-version= : Specific version/tag to download} {--force : Delete an existing theme of the same name (after typing its name to confirm) and generate it again} {--activate : Activate the theme without asking} {--no-activate : Leave the active theme as it is, without asking}', aliases: ['pollora:make-theme'])]
class MakeThemeCommand extends BaseThemeCommand implements PromptsForMissingInput, PromptsForMissingOptionContract
{
    use PromptsForMissingOption;
    use ReplacesExistingDirectory;

    /**
     * The ThemeMetadata instance representing the theme being created.
     */
    protected ThemeMetadata $theme;

    /**
     * Container folder mapping (assets, lang, layouts, etc).
     *
     * @var array<string, string>
     */
    protected array $containerFolder;

    /**
     * The module scaffolder service.
     */
    protected ModuleScaffolderService $scaffolder;

    /**
     * Handle the command execution.
     */
    public function handle(ModuleScaffolderService $scaffolder): int
    {
        $this->scaffolder = $scaffolder;
        $this->theme = $this->makeTheme(ConsoleInput::string($this->argument('name')));

        if (! $this->validateThemeName() || ! $this->canGenerateTheme()) {
            return self::FAILURE;
        }

        $this->setupContainerFolders();

        $repository = $this->promptForRepository();
        $repo = in_array($repository, [null, '', '0'], true) ? self::TEMPLATES['default'] : $repository;

        $success = $this->scaffolder->downloadAndScaffold(
            repository: $repo,
            basePath: $this->getThemesPath(),
            targetPath: $this->theme->getBasePath(),
            replacements: $this->getReplacements(),
            version: ConsoleInput::nullableString($this->option('repo-version')),
            output: $this->getOutput(),
            removeDirs: ['bin'],
        );

        if (! $success && ! $this->scaffoldFromBundledTemplate()) {
            return self::FAILURE;
        }

        $this->info(sprintf('Theme "%s" created successfully.', $this->theme->getName()));

        $this->compileTranslations();
        $this->installRequirementsIfNeeded();
        $this->runNpmIfNeeded();
        $this->promptAndSetActiveTheme();

        return self::SUCCESS;
    }

    /**
     * Last resort when the download failed: copy the bundled template.
     *
     * There is no bundled template — src/Theme/stubs/ does not exist — so this
     * only ever explains why nothing could be generated. It used to hand
     * realpath()'s false to a string parameter, turning "GitHub did not answer"
     * into "Return value must be of type string, false returned".
     */
    protected function scaffoldFromBundledTemplate(): bool
    {
        $template = $this->getTemplatePath('common');

        if ($template === null) {
            $this->error('The theme could not be downloaded, and this Pollora version bundles no local template to fall back on.');
            $this->line('Check the network and the repository, then run the command again.');

            return false;
        }

        $this->scaffolder->copyDirectory($template, $this->theme->getBasePath());

        return true;
    }

    /**
     * Validate the theme name.
     */
    protected function validateThemeName(): bool
    {
        $message = $this->validateNameFormat(ConsoleInput::string($this->argument('name')));
        if ($message !== null) {
            $this->error($message);

            return false;
        }

        return true;
    }

    /**
     * Check if the theme can be generated.
     *
     * An existing folder is refused, unless --force and a typed confirmation
     * delete it first, so that the generation then runs as for a new theme.
     */
    protected function canGenerateTheme(): bool
    {
        if (! $this->directoryExists()) {
            return true;
        }

        $name = $this->theme->getName();

        return $this->replaceExistingDirectory('Theme', $name, $this->getThemesPath(), in_array($name, $this->activeThemeNames(), true));
    }

    /**
     * The stylesheet and template of the active theme, when WordPress can tell.
     *
     * Empty when WordPress is not loaded in this context: the active theme is then not detectable.
     *
     * @return array<int, string>
     */
    protected function activeThemeNames(): array
    {
        $names = [];

        foreach (['get_stylesheet', 'get_template'] as $function) {
            if (function_exists($function)) {
                $names[] = (string) $function();
            }
        }

        return $names;
    }

    /**
     * Setup container folders.
     */
    protected function setupContainerFolders(): self
    {
        $dirMapping = Value::array($this->config->get('theme.structure', []));
        $this->containerFolder = [
            'assets' => Value::string($dirMapping['assets'] ?? 'resources/assets'),
            'lang' => Value::string($dirMapping['lang'] ?? 'lang'),
            'layout' => Value::string($dirMapping['layouts'] ?? 'resources/views/layouts'),
            'partial' => Value::string($dirMapping['partials'] ?? 'resources/views/partials'),
            'view' => Value::string($dirMapping['views'] ?? 'resources/views'),
        ];

        return $this;
    }

    /**
     * Compile .po translation files into .mo binary format.
     *
     * Scans the theme's languages directory and compiles every .po file
     * found using a pure-PHP gettext compiler (no system tools required).
     */
    protected function compileTranslations(): void
    {
        $langDir = $this->theme->getBasePath().'/languages';

        if (! is_dir($langDir) || glob($langDir.'/*.po') === []) {
            return;
        }

        /** @var TranslationCompilerInterface $compiler */
        $compiler = $this->laravel->bound(TranslationCompilerInterface::class)
            ? $this->laravel->make(TranslationCompilerInterface::class)
            : new GettextMoCompiler;

        $compiled = $compiler->compileDirectory($langDir);

        if ($compiled > 0) {
            $this->info(sprintf('Compiled %d translation file(s).', $compiled));
        }
    }

    /**
     * Check for theme requirements and offer to install them.
     */
    protected function installRequirementsIfNeeded(): void
    {
        $requirementsFile = $this->theme->getBasePath().'/requirements.json';

        if (! file_exists($requirementsFile)) {
            return;
        }

        $requirements = Value::array(json_decode((string) file_get_contents($requirementsFile), true));
        $composerPackages = Value::array($requirements['composer'] ?? []);

        if ($composerPackages === []) {
            return;
        }

        $this->newLine();
        $this->info('This theme requires the following Composer packages:');

        $options = [];
        foreach ($composerPackages as $package => $description) {
            $options[(string) $package] = sprintf('%s — %s', $package, Value::string($description));
        }

        $selected = multiselect(
            label: 'Which packages would you like to install?',
            options: $options,
            default: array_keys($options),
            hint: 'Press space to toggle, enter to confirm. Leave empty to skip.',
        );

        if ($selected === []) {
            $this->info('Skipping package installation.');

            return;
        }

        $this->info('Installing Composer packages...');

        // multiselect() gives back the option keys, which PHP turns into ints when they look like one
        $selected = array_values(array_map(strval(...), $selected));
        $command = ['composer', 'require', '-W', ...$selected];
        $process = new Process($command, base_path());
        $process->setTimeout(300);
        $process->run(function ($type, string|iterable $buffer): void {
            $this->getOutput()->write($buffer);
        });

        if ($process->isSuccessful()) {
            $this->info('Composer packages installed successfully.');
            $this->activateWordPressPlugins($selected);
        } else {
            $this->error('Failed to install some Composer packages. You can install them manually:');
            $this->line('  composer require '.implode(' ', $selected));
        }
    }

    /**
     * Detect WordPress plugins among installed packages and offer to activate them.
     *
     * Uses `composer show` to inspect each package type. Packages of type
     * `wordpress-plugin` are collected and, if `activate_plugin()` is available,
     * the user is prompted to activate them in WordPress.
     *
     * @param  array<int, string>  $packages  Composer package names that were just installed.
     */
    protected function activateWordPressPlugins(array $packages): void
    {
        if (! $this->wordPressCanActivatePlugins()) {
            return;
        }

        $plugins = $this->resolveWordPressPlugins($packages);

        if ($plugins === []) {
            return;
        }

        $shouldActivate = confirm(
            label: count($plugins) === 1
                ? sprintf('Activate the WordPress plugin "%s"?', array_values($plugins)[0])
                : sprintf('Activate %d WordPress plugins?', count($plugins)),
            default: true,
        );

        if (! $shouldActivate) {
            return;
        }

        if (! did_action('plugins_loaded')) {
            $this->activatePluginsInNewProcess($plugins);

            return;
        }

        foreach ($plugins as $slug) {
            $pluginFile = $this->findPluginEntryFile($slug);

            if ($pluginFile === null) {
                $this->warn(sprintf('Could not find entry file for plugin "%s".', $slug));

                continue;
            }

            $result = $this->activatePlugin($pluginFile);

            if (is_wp_error($result)) {
                $this->error(sprintf('Failed to activate "%s": %s', $slug, $result->get_error_message()));
            } else {
                $this->info(sprintf('Plugin "%s" activated.', $slug));
            }
        }
    }

    protected function wordPressCanActivatePlugins(): bool
    {
        return function_exists('activate_plugin');
    }

    /**
     * Activate one plugin in this process (WordPress fully loaded).
     *
     * @return \WP_Error|null
     */
    protected function activatePlugin(string $pluginFile): mixed
    {
        return activate_plugin($pluginFile);
    }

    /**
     * Activate plugins from a fresh process, when WordPress is only partly loaded here.
     *
     * A first install runs this command with WordPress in SHORTINIT: activate_plugin()
     * exists but crashes, and an activation hook would run without plugins_loaded or
     * init. A new process loads WordPress fully, now that it is installed.
     *
     * @param  array<string, string>  $plugins  Map of package name => plugin directory slug.
     */
    protected function activatePluginsInNewProcess(array $plugins): void
    {
        $files = [];

        foreach ($plugins as $slug) {
            $file = $this->findPluginEntryFile($slug);

            if ($file === null) {
                $this->warn(sprintf('Could not find entry file for plugin "%s".', $slug));

                continue;
            }

            $files[$slug] = $file;
        }

        if ($files === []) {
            return;
        }

        if (! $this->runInNewProcess('pollora:plugin:activate', array_values($files))) {
            $this->warn('The plugins could not be activated now. Activate them once the installation is done:');

            foreach (array_keys($files) as $slug) {
                $this->line(sprintf('  wp plugin activate %s', $slug));
            }
        }
    }

    /**
     * Filter a list of Composer packages to only those of type `wordpress-plugin`.
     *
     * Uses Composer's runtime API ({@see InstalledVersions}) to check package
     * types without spawning a subprocess. Extracts the plugin slug from the
     * package name (e.g. "woocommerce" from "wpackagist-plugin/woocommerce").
     *
     * @param  array<int, string>  $packages  Composer package names.
     * @return array<string, string> Map of package name => plugin directory slug.
     */
    protected function resolveWordPressPlugins(array $packages): array
    {
        $installedPlugins = InstalledVersions::getInstalledPackagesByType('wordpress-plugin');
        $plugins = [];

        foreach ($packages as $package) {
            if (in_array($package, $installedPlugins, true)) {
                $slug = substr($package, (int) strpos($package, '/') + 1);
                $plugins[$package] = $slug;
            }
        }

        return $plugins;
    }

    /**
     * Find the main PHP entry file for a WordPress plugin.
     *
     * Scans the plugin directory for the file containing the `Plugin Name:`
     * header, which WordPress uses to identify the plugin entry point.
     *
     * @param  string  $slug  The plugin directory name (e.g. "woocommerce").
     * @return string|null The plugin-relative path (e.g. "woocommerce/woocommerce.php"), or null if not found.
     */
    protected function findPluginEntryFile(string $slug): ?string
    {
        $pluginDir = defined('WP_PLUGIN_DIR')
            ? WP_PLUGIN_DIR.'/'.$slug
            : base_path('public/content/plugins/'.$slug);

        if (! is_dir($pluginDir)) {
            return null;
        }

        // Check the conventional entry file first (slug.php)
        $conventionalFile = $pluginDir.'/'.$slug.'.php';
        if (file_exists($conventionalFile) && $this->isPluginFile($conventionalFile)) {
            return $slug.'/'.$slug.'.php';
        }

        // Fallback: scan top-level PHP files for the Plugin Name header
        foreach (glob($pluginDir.'/*.php') ?: [] as $file) {
            if ($this->isPluginFile($file)) {
                return $slug.'/'.basename($file);
            }
        }

        return null;
    }

    /**
     * Check whether a PHP file contains the WordPress `Plugin Name:` header.
     *
     * Only reads the first 8 KB of the file (the maximum WordPress inspects)
     * to avoid loading large files into memory.
     *
     * @param  string  $filePath  Absolute path to the PHP file.
     */
    private function isPluginFile(string $filePath): bool
    {
        $content = file_get_contents($filePath, false, null, 0, 8192);

        return $content !== false && str_contains($content, 'Plugin Name:');
    }

    /**
     * Run npm install and build in the theme directory.
     */
    protected function runNpmIfNeeded(): void
    {
        if (is_dir($this->theme->getBasePath())) {
            $this->info('Running npm install and npm run build in '.$this->theme->getBasePath().' ...');
            try {
                (new NpmRunner($this->theme->getBasePath()))
                    ->install()
                    ->build();
                $this->info('npm install and build completed.');
            } catch (\Throwable $e) {
                $this->error('npm install or build failed: '.$e->getMessage());
            }
        }
    }

    /**
     * Activate the new theme when that is what the site needs.
     *
     * A site with no usable theme — a first install — gets it without being
     * asked: its front end renders nothing until a theme is active. A site
     * that already has one keeps it unless someone says otherwise, so the
     * question defaults to "no", and --no-interaction never replaces a working
     * theme. --activate and --no-activate settle it without a question.
     */
    protected function promptAndSetActiveTheme(): void
    {
        $name = $this->theme->getName();

        if (function_exists('get_stylesheet') && get_stylesheet() === $name) {
            return;
        }

        if (! $this->shouldActivateTheme($name)) {
            return;
        }

        if (! function_exists('switch_theme')) {
            $this->warn('Unable to set the theme as active: WordPress functions are not available in this context.');

            return;
        }

        // A first install runs here with WordPress only partly loaded (SHORTINIT),
        // where switch_theme() fails on functions that are not defined yet.
        if (! did_action('plugins_loaded')) {
            $this->activateThemeInNewProcess($name);

            return;
        }

        // switch_theme(), not the options alone: it fires switch_theme and
        // after_switch_theme, which plugins and themes set themselves up on.
        switch_theme($name);
        $this->info(sprintf('Theme "%s" is now the active WordPress theme.', $name));
    }

    /**
     * Activate the theme from a fresh process, where WordPress loads completely.
     */
    protected function activateThemeInNewProcess(string $name): void
    {
        if ($this->runInNewProcess('pollora:theme:activate', [$name])) {
            return;
        }

        $this->warn('The theme could not be activated now. Activate it once the installation is done:');
        $this->line(sprintf('  wp theme activate %s', $name));
    }

    /**
     * Run an artisan command in a new PHP process, streaming its output.
     *
     * @param  array<int, string>  $arguments
     */
    protected function runInNewProcess(string $command, array $arguments): bool
    {
        $process = new Process([PHP_BINARY, 'artisan', $command, ...$arguments], base_path());
        $process->setTimeout(120);
        $process->run(function ($type, string|iterable $buffer): void {
            $this->getOutput()->write($buffer);
        });

        return $process->isSuccessful();
    }

    protected function shouldActivateTheme(string $name): bool
    {
        if ($this->option('activate')) {
            return true;
        }

        if ($this->option('no-activate')) {
            return false;
        }

        if ($this->laravel->make(ThemeAvailability::class)->isMissing()) {
            return true;
        }

        // Nobody to ask: the site keeps the theme it has.
        if (! $this->input->isInteractive()) {
            return false;
        }

        return select(
            label: sprintf('Another theme is active. Do you want to replace it with "%s"?', $name),
            options: ['yes' => 'Yes', 'no' => 'No'],
            default: 'no',
            hint: 'Selecting "Yes" makes this theme the active one in WordPress.'
        ) === 'yes';
    }

    /**
     * Get placeholder replacements for scaffolding.
     *
     * @return array<string, string>
     */
    protected function getReplacements(): array
    {
        return [
            '%theme_name%' => $this->theme->getName(),
            '%theme_camel%' => $this->theme->getThemeCamelCase(),
            '%theme_author%' => ConsoleInput::string($this->option('theme-author')),
            '%theme_author_uri%' => ConsoleInput::string($this->option('theme-author-uri')),
            '%theme_uri%' => ConsoleInput::string($this->option('theme-uri')),
            '%theme_description%' => ConsoleInput::string($this->option('theme-description')),
            '%theme_version%' => ConsoleInput::string($this->option('theme-version')),
            '%theme_namespace%' => $this->theme->getThemeNamespace(),
        ];
    }

    /**
     * Prompt for missing options using the returned questions.
     *
     * @return array<string, mixed>
     */
    protected function promptForMissingOptionsUsing(): array
    {
        return [
            'theme-author' => [
                'label' => 'What is the author of the new theme?',
                'default' => 'Pollora',
                'validation' => 'required',
            ],
            'theme-author-uri' => [
                'label' => 'What is the URL of the theme author?',
                'default' => 'https://pollora.dev',
                'validation' => 'required|url',
            ],
            'theme-uri' => [
                'label' => 'What is the URL of the theme?',
                'default' => 'https://pollora.dev',
                'validation' => 'required|url',
            ],
            'theme-description' => [
                'label' => 'What is the description of the new theme?',
                'default' => 'A new theme using Pollora Framework',
                'validation' => 'required',
            ],
            'theme-version' => [
                'label' => 'What is the version of the theme?',
                'default' => '1.0',
                'validation' => 'required',
            ],
        ];
    }

    /**
     * Prompt for missing arguments.
     */
    protected function promptForMissingArgumentsUsing(): array
    {
        return [
            'name' => fn (): string => text(
                label: 'What is a name of the new theme?',
                default: 'default',
                validate: fn (string $value): ?string => $this->validateValue($value)
            ),
        ];
    }

    /**
     * Built-in theme templates mapped to their GitHub repositories.
     */
    protected const TEMPLATES = [
        'default' => 'pollora/theme-default',
        'ecommerce' => 'pollora/theme-apiary',
        'magazine' => 'pollora/theme-buzz',
    ];

    /**
     * What the prompt says of each built-in template, keyed like TEMPLATES.
     */
    protected const TEMPLATE_LABELS = [
        'default' => 'Default — Basic starter theme',
        'ecommerce' => 'E-commerce — WooCommerce theme (Tailwind CSS, Alpine.js)',
        'magazine' => 'Magazine — Full Site Editing block theme, edited in the Site Editor (Tailwind CSS)',
    ];

    /**
     * Prompt for repository if not provided.
     */
    protected function promptForRepository(): ?string
    {
        $repository = ConsoleInput::nullableString($this->option('repository'));

        if ($repository) {
            return $repository;
        }

        $choice = select(
            label: 'Which theme template would you like to use?',
            options: [
                ...self::TEMPLATE_LABELS,
                'repository' => 'Custom — Download from a GitHub repository',
            ],
            default: 'default'
        );

        if ($choice === 'repository') {
            return text(
                label: 'Enter the GitHub repository (owner/repo format):',
                placeholder: 'pollora/theme-default',
                validate: function ($value): ?string {
                    if (empty($value)) {
                        return 'Repository is required';
                    }

                    if (! str_contains(Value::string($value), '/')) {
                        return 'Repository must be in owner/repo format';
                    }

                    return null;
                }
            );
        }

        return self::TEMPLATES[$choice] ?? null;
    }

    /**
     * Validate value.
     */
    protected function validateValue(string $value): ?string
    {
        return $this->validateNameFormat($value)
            ?? ($this->files->isDirectory($this->makeTheme($value)->getBasePath()) ? sprintf('Theme "%s" already exists.', $value) : null);
    }

    /**
     * Validate the shape of a name, whether or not a folder already bears it.
     */
    protected function validateNameFormat(string $value): ?string
    {
        return match (true) {
            $value === '' || $value === '0' => 'Name is required.',
            preg_match('/[^a-zA-Z0-9\-_\s]/', $value) !== 0 && preg_match('/[^a-zA-Z0-9\-_\s]/', $value) !== false => 'Name must be alphanumeric, dash, space or underscore.',
            default => null,
        };
    }
}
