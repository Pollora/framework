<?php

declare(strict_types=1);

namespace Pollora\Dashboard\Domain\Services;

use Nwidart\Modules\Contracts\RepositoryInterface;
use Pollora\Attributes\PostType;
use Pollora\Attributes\Taxonomy;
use Pollora\Dashboard\Domain\Contracts\WordPressEnvironmentInterface;
use Pollora\Dashboard\Domain\Support\UnavailableWordPressEnvironment;
use Pollora\Discovery\Application\Services\DiscoveryManager;
use Pollora\Modules\Application\Services\ModuleStates;
use Pollora\Modules\Application\Services\ModuleVersions;
use Pollora\Support\Domain\StringHelper;
use Pollora\VersionCheck\Domain\Services\VersionComparator;
use Psr\Container\ContainerInterface;
use Spatie\StructureDiscoverer\Cache\NullDiscoverCacheDriver;

/**
 * Collects system information about the Pollora framework and its environment.
 *
 * Gathers version data, discovery statistics, cache state, modules,
 * WordPress config, and environment details for the admin dashboard
 * and CLI status command.
 *
 * @phpstan-type ClassItems array{count: int, items: list<array{class: string}>}
 * @phpstan-type RegistrationItems array{count: int, items: list<array{class: string, slug: string, label: string}>}
 * @phpstan-type DiscoveryInfo array{post_types: RegistrationItems, taxonomies: RegistrationItems, hooks: array{count: int, actions: int, filters: int}, rest_routes: ClassItems, wp_cli_commands: ClassItems, schedules: array{count: int, items: list<array{class: string, method: string}>}, service_providers: ClassItems}
 * @phpstan-type SystemInfo array{framework: array{current: ?string, latest: ?string, update_available: bool, development: bool}, environment: array{php: string, laravel: string, wordpress: string}, wordpress: array{debug: bool, multisite: bool, permalink_structure: string}, discovery: DiscoveryInfo, performance: array<string, mixed>, cache: array{driver: string, enabled: bool}, modules: array{count: int, enabled: int, disabled: int, connector: string|null, items: list<array{name: string, status: string, description: string, priority: string, version: string|null, latest: string|null}>}, theme: array{name: string, version: string, template: string}, translations: array{override_active: bool, helper_file: string, wordpress_locale: string, laravel_locale: string}}
 */
final readonly class SystemInfoCollector
{
    public function __construct(
        private VersionComparator $versionComparator,
        private DiscoveryManager $discoveryManager,
        private ContainerInterface $container,
        private string $laravelVersion = '',
        private WordPressEnvironmentInterface $wordpress = new UnavailableWordPressEnvironment,
    ) {}

    /**
     * Collect all system information.
     *
     * @return SystemInfo
     */
    public function collect(): array
    {
        return [
            'framework' => $this->collectFrameworkInfo(),
            'environment' => $this->collectEnvironmentInfo(),
            'wordpress' => $this->collectWordPressConfig(),
            'discovery' => $this->collectDiscoveryInfo(),
            'performance' => $this->collectPerformanceInfo(),
            'cache' => $this->collectCacheInfo(),
            'modules' => $this->collectModulesInfo(),
            'theme' => $this->collectThemeInfo(),
            'translations' => $this->collectTranslationInfo(),
        ];
    }

    /**
     * Report whether the `__()` override is the one actually installed.
     *
     * `laravel/framework` declares `__()` behind the same `function_exists()`
     * guard as `pollora/helper-overrider`, and Composer emits `autoload.files`
     * in dependency order — so whichever file it loads first wins. When Laravel
     * wins, nothing errors: WordPress catalogues simply stop resolving and every
     * core, theme and plugin string silently renders untranslated. There is no
     * other signal for it, which is why it is surfaced here.
     *
     * @return array{override_active: bool, helper_file: string, wordpress_locale: string, laravel_locale: string}
     */
    public function collectTranslationInfo(): array
    {
        $wordpressLocale = $this->wordpress->locale() ?? 'Unknown';

        return [
            'override_active' => $this->isTranslationOverrideActive(),
            'helper_file' => $this->translationHelperFile() ?? 'Unknown',
            'wordpress_locale' => $wordpressLocale !== '' ? $wordpressLocale : 'Unknown',
            'laravel_locale' => $this->collectLaravelLocale(),
        ];
    }

    /**
     * Whether `__()` resolves to Pollora's override rather than Laravel's.
     *
     * The override and its resolver factory are declared in the same
     * `helpers.php`, so matching file names prove the package won the race.
     * Comparing files rather than matching on a vendor path keeps this working
     * whatever the install layout.
     */
    private function isTranslationOverrideActive(): bool
    {
        $helperFile = $this->translationHelperFile();

        if ($helperFile === null || ! function_exists('pollora_translation_resolver')) {
            return false;
        }

        try {
            return (new \ReflectionFunction('pollora_translation_resolver'))->getFileName() === $helperFile;
        } catch (\ReflectionException) {
            return false;
        }
    }

    /**
     * The file declaring the active `__()`, or null when it cannot be resolved.
     */
    private function translationHelperFile(): ?string
    {
        if (! function_exists('__')) {
            return null;
        }

        try {
            $file = (new \ReflectionFunction('__'))->getFileName();
        } catch (\ReflectionException) {
            return null;
        }

        return $file === false ? null : $file;
    }

    /**
     * The locale Laravel's translator reports, which may differ from WordPress's.
     */
    private function collectLaravelLocale(): string
    {
        try {
            $translator = $this->container->get('translator');
        } catch (\Throwable) {
            return 'Unknown';
        }

        if (! is_object($translator) || ! method_exists($translator, 'getLocale')) {
            return 'Unknown';
        }

        $locale = $translator->getLocale();

        return is_string($locale) && $locale !== '' ? $locale : 'Unknown';
    }

    /**
     * @return array{current: ?string, latest: ?string, update_available: bool, development: bool}
     */
    public function collectFrameworkInfo(): array
    {
        return [
            'current' => $this->versionComparator->getCurrentVersion(),
            'latest' => $this->versionComparator->getLatestVersion(),
            'update_available' => $this->versionComparator->isUpdateAvailable(),
            'development' => $this->versionComparator->isDevelopmentBuild(),
        ];
    }

    /**
     * @return array{php: string, laravel: string, wordpress: string}
     */
    public function collectEnvironmentInfo(): array
    {
        $wpVersion = $this->wordpress->version() ?? 'Unknown';

        return [
            'php' => PHP_VERSION,
            'laravel' => $this->laravelVersion,
            'wordpress' => $wpVersion,
        ];
    }

    /**
     * @return array{debug: bool, multisite: bool, permalink_structure: string}
     */
    public function collectWordPressConfig(): array
    {
        $debug = defined('WP_DEBUG') && WP_DEBUG;
        $multisite = $this->wordpress->isMultisite();
        $permalink = $this->wordpress->permalinkStructure();

        return [
            'debug' => $debug,
            'multisite' => $multisite,
            'permalink_structure' => $permalink !== '' ? $permalink : 'Plain',
        ];
    }

    /**
     * @return DiscoveryInfo
     */
    public function collectDiscoveryInfo(): array
    {
        return [
            'post_types' => $this->collectPostTypeInfo(),
            'taxonomies' => $this->collectTaxonomyInfo(),
            'hooks' => $this->collectHookInfo(),
            'rest_routes' => $this->collectRestRouteInfo(),
            'wp_cli_commands' => $this->collectWpCliInfo(),
            'schedules' => $this->collectScheduleInfo(),
            'service_providers' => $this->collectServiceProviderInfo(),
        ];
    }

    /**
     * The items a discovery found, leaving out those that are not arrays.
     *
     * @return list<array<mixed>>
     */
    private function discoveredItems(string $identifier): array
    {
        return array_values(array_filter($this->discoveryManager->getDiscoveredItems($identifier), is_array(...)));
    }

    /**
     * @param  array<mixed>  $item
     */
    private function stringField(array $item, string $key): ?string
    {
        $value = $item[$key] ?? null;

        return is_string($value) ? $value : null;
    }

    /**
     * @return array{count: int, items: list<array{class: string, slug: string, label: string}>}
     */
    private function collectPostTypeInfo(): array
    {
        try {
            $items = $this->discoveredItems('post_types');
            $result = [];

            foreach ($items as $item) {
                $class = $this->stringField($item, 'class');

                if ($class === null) {
                    continue;
                }

                $attribute = $this->attributeOf($class, PostType::class);
                $slug = $attribute?->resolveSlug($class) ?? StringHelper::kebab(class_basename($class));
                $label = $this->getPostTypeLabel($slug, $class, $attribute?->plural);

                $result[] = [
                    'class' => $class,
                    'slug' => $slug,
                    'label' => $label,
                ];
            }

            return ['count' => count($result), 'items' => $result];
        } catch (\Throwable) {
            return ['count' => 0, 'items' => []];
        }
    }

    /**
     * @return array{count: int, items: list<array{class: string, slug: string, label: string}>}
     */
    private function collectTaxonomyInfo(): array
    {
        try {
            $items = $this->discoveredItems('taxonomies');
            $result = [];

            foreach ($items as $item) {
                $class = $this->stringField($item, 'class');

                if ($class === null) {
                    continue;
                }

                $attribute = $this->attributeOf($class, Taxonomy::class);
                $slug = $attribute?->resolveSlug($class) ?? StringHelper::kebab(class_basename($class));
                $label = $this->getTaxonomyLabel($slug, $class, $attribute?->plural);

                $result[] = [
                    'class' => $class,
                    'slug' => $slug,
                    'label' => $label,
                ];
            }

            return ['count' => count($result), 'items' => $result];
        } catch (\Throwable) {
            return ['count' => 0, 'items' => []];
        }
    }

    /**
     * The registration attribute a discovered class carries, when it can be read.
     *
     * Its slug is the one WordPress registered, which the class name alone
     * does not give: `#[PostType('synthese-presse')] class SyntheseDePresse`
     * is `synthese-presse`, not `synthese-de-presse`.
     *
     * @template T of object
     *
     * @param  class-string<T>  $attributeClass
     * @return T|null
     */
    private function attributeOf(string $class, string $attributeClass): ?object
    {
        if (! class_exists($class)) {
            return null;
        }

        $attributes = (new \ReflectionClass($class))->getAttributes($attributeClass);

        return $attributes === [] ? null : $attributes[0]->newInstance();
    }

    private function getPostTypeLabel(string $slug, string $class, ?string $plural = null): string
    {
        return $this->wordpress->postTypeLabel($slug)
            ?? $plural ?? StringHelper::headline(class_basename($class));
    }

    private function getTaxonomyLabel(string $slug, string $class, ?string $plural = null): string
    {
        return $this->wordpress->taxonomyLabel($slug)
            ?? $plural ?? StringHelper::headline(class_basename($class));
    }

    /**
     * @return array{count: int, actions: int, filters: int}
     */
    private function collectHookInfo(): array
    {
        try {
            $items = $this->discoveredItems('hooks');
            $actions = 0;
            $filters = 0;

            foreach ($items as $item) {
                match ($item['type'] ?? null) {
                    'action' => $actions++,
                    'filter' => $filters++,
                    default => null,
                };
            }

            return ['count' => $actions + $filters, 'actions' => $actions, 'filters' => $filters];
        } catch (\Throwable) {
            return ['count' => 0, 'actions' => 0, 'filters' => 0];
        }
    }

    /**
     * @return array{count: int, items: list<array{class: string}>}
     */
    private function collectRestRouteInfo(): array
    {
        return $this->collectDiscoveryItemsByClass('wp_rest_routes');
    }

    /**
     * @return array{count: int, items: list<array{class: string}>}
     */
    private function collectWpCliInfo(): array
    {
        return $this->collectDiscoveryItemsByClass('wp_cli_commands');
    }

    /**
     * @return array{count: int, items: list<array{class: string, method: string}>}
     */
    private function collectScheduleInfo(): array
    {
        try {
            $items = $this->discoveredItems('schedules');
            $result = [];

            foreach ($items as $item) {
                $class = $this->stringField($item, 'class');
                $method = $this->stringField($item, 'method');

                if ($class === null || $method === null) {
                    continue;
                }

                $result[] = ['class' => $class, 'method' => $method];
            }

            return ['count' => count($result), 'items' => $result];
        } catch (\Throwable) {
            return ['count' => 0, 'items' => []];
        }
    }

    /**
     * @return array{count: int, items: list<array{class: string}>}
     */
    private function collectServiceProviderInfo(): array
    {
        return $this->collectDiscoveryItemsByClass('service_providers');
    }

    /**
     * @return array{count: int, items: list<array{class: string}>}
     */
    private function collectDiscoveryItemsByClass(string $identifier): array
    {
        try {
            $items = $this->discoveredItems($identifier);
            $result = [];

            foreach ($items as $item) {
                $class = $this->stringField($item, 'class');

                if ($class !== null) {
                    $result[] = ['class' => $class];
                }
            }

            return ['count' => count($result), 'items' => $result];
        } catch (\Throwable) {
            return ['count' => 0, 'items' => []];
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function collectPerformanceInfo(): array
    {
        return $this->discoveryManager->getPerformanceStats();
    }

    /**
     * @return array{driver: string, enabled: bool}
     */
    public function collectCacheInfo(): array
    {
        try {
            $engine = $this->discoveryManager->getEngine();
            /** @phpstan-ignore method.notFound */
            $cacheDriver = $engine->getCacheDriver();
            $driverName = is_object($cacheDriver) ? (new \ReflectionClass($cacheDriver))->getShortName() : 'None';

            return [
                'driver' => $driverName,
                'enabled' => $cacheDriver !== null && ! ($cacheDriver instanceof NullDiscoverCacheDriver),
            ];
        } catch (\Throwable) {
            return ['driver' => 'Unknown', 'enabled' => false];
        }
    }

    /**
     * @return array{count: int, enabled: int, disabled: int, connector: string|null, items: list<array{name: string, status: string, description: string, priority: string, version: string|null, latest: string|null}>}
     */
    public function collectModulesInfo(): array
    {
        try {
            /** @var RepositoryInterface $modules */
            $modules = $this->container->get('modules');
            $all = $modules->all();
            $enabled = $modules->allEnabled();
            $disabled = $modules->allDisabled();

            $versions = $this->moduleVersions();
            $items = [];
            foreach ($all as $module) {
                $items[] = [
                    'name' => $module->getName(),
                    // allEnabled() is keyed by lower-case name: ask the module
                    'status' => $module->isEnabled() ? 'enabled' : 'disabled',
                    'description' => $module->getDescription(),
                    // getPriority() is typed string and throws on a module.json without priority
                    'priority' => is_scalar($priority = $module->get('priority', '')) ? (string) $priority : '',
                    // Only modules installed by Composer have one
                    'version' => $versions[$module->getName()]['version'] ?? null,
                    'latest' => $versions[$module->getName()]['latest'] ?? null,
                ];
            }

            return [
                'count' => count($all),
                'enabled' => count($enabled),
                'disabled' => count($disabled),
                'connector' => $this->moduleConnectorLabel(),
                'items' => $items,
            ];
        } catch (\Throwable) {
            return ['count' => 0, 'enabled' => 0, 'disabled' => 0, 'connector' => null, 'items' => []];
        }
    }

    /**
     * @return array<string, array{version: string, latest: string|null}>
     */
    private function moduleVersions(): array
    {
        try {
            $versions = $this->container->get(ModuleVersions::class);

            return $versions instanceof ModuleVersions ? $versions->all() : [];
        } catch (\Throwable) {
            return [];
        }
    }

    /**
     * Where module states live: "JSON file", "Database"…
     */
    private function moduleConnectorLabel(): ?string
    {
        try {
            $states = $this->container->get(ModuleStates::class);

            return $states instanceof ModuleStates ? $states->connector()->label() : null;
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * @return array{name: string, version: string, template: string}
     */
    public function collectThemeInfo(): array
    {
        return $this->wordpress->activeTheme()
            ?? ['name' => 'Unknown', 'version' => 'Unknown', 'template' => 'Unknown'];
    }
}
