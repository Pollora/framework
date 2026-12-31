<?php

declare(strict_types=1);

namespace Pollora\Ability\Infrastructure\Services;

use Pollora\Abilities\Domain\Contracts\AbilityHandler;
use Pollora\Abilities\Factory\AbilityFactory;
use Pollora\Attributes\Ability;
use Pollora\Discovery\Domain\Contracts\DiscoveryInterface;
use Pollora\Discovery\Domain\Contracts\DiscoveryLocationInterface;
use Pollora\Discovery\Domain\Contracts\ReflectionCacheInterface;
use Pollora\Discovery\Domain\Services\HasInstancePool;
use Pollora\Discovery\Domain\Services\IsDiscovery;
use Psr\Log\LoggerInterface;
use Spatie\StructureDiscoverer\Data\DiscoveredClass;
use Spatie\StructureDiscoverer\Data\DiscoveredStructure;

/**
 * Discovery service for `#[Ability]` attribute-decorated classes.
 *
 * Scans application, theme and module classes for those bearing the
 * {@see Ability} attribute, then queues each one on the `pollora/abilities`
 * factory. Nothing is published here: the factory holds the declarations until
 * the service provider flushes them on `wp_abilities_api_init`, which is the
 * only moment WordPress will accept them.
 *
 * The two-phase discover/apply workflow mirrors the other discoveries:
 *  1. **discover()** — collects the class name and its attribute into items.
 *  2. **apply()** — resolves each class from the instance pool and queues it.
 *
 * @see Ability         The PHP attribute scanned by this discovery.
 * @see AbilityHandler  The interface a decorated class must implement.
 * @see AbilityFactory  The factory declarations are queued on.
 */
final class AbilityDiscovery implements DiscoveryInterface
{
    use HasInstancePool;
    use IsDiscovery;

    /** Whether apply() is already waiting for `plugins_loaded`. */
    private bool $waiting = false;

    /**
     * @param  AbilityFactory|\Closure(): AbilityFactory  $abilityFactory  The factory that queues abilities for
     *                                                                     registration, or what builds it.
     * @param  LoggerInterface|null  $logger  Optional logger for error reporting during the apply phase.
     * @param  AbilitySources|null  $sources  Told which class declared each ability that was queued.
     * @param  AfterPluginsLoaded|null  $afterPlugins  Holds apply() back while the plugins are still to come.
     */
    public function __construct(
        private readonly AbilityFactory|\Closure $abilityFactory,
        private readonly ?LoggerInterface $logger = null,
        private readonly ?AbilitySources $sources = null,
        private readonly ?AfterPluginsLoaded $afterPlugins = null,
    ) {}

    /**
     * Discover classes annotated with `#[Ability]`.
     *
     * @param  DiscoveryLocationInterface  $location  The scanned location (app, theme, module…).
     * @param  DiscoveredStructure  $structure  The class structure being inspected.
     * @param  ReflectionCacheInterface|null  $reflectionCache  Cached reflection data for performance.
     */
    public function discover(DiscoveryLocationInterface $location, DiscoveredStructure $structure, ?ReflectionCacheInterface $reflectionCache = null): void
    {
        if (! $structure instanceof DiscoveredClass) {
            return;
        }

        if ($structure->isAbstract) {
            return;
        }

        try {
            $className = $structure->namespace.'\\'.$structure->name;

            if (! class_exists($className)) {
                return;
            }

            $attributes = (new \ReflectionClass($className))->getAttributes(Ability::class);

            if ($attributes === []) {
                return;
            }

            $this->getItems()->add($location, [
                'class' => $className,
                'attribute' => $attributes[0],
            ]);
        } catch (\Throwable) {
            // Skip classes that cannot be reflected (missing dependencies, etc.)
        }
    }

    /**
     * Queue every discovered ability on the factory.
     *
     * A class that carries the attribute without implementing
     * {@see AbilityHandler} is reported rather than skipped silently: the
     * attribute is an explicit statement of intent, so failing to honour it is a
     * mistake worth surfacing.
     *
     * The discovery engine runs while Laravel boots, before WordPress has loaded
     * the plugins. Building the factory there would load this project's copy of
     * `pollora/abilities` before a plugin bundling a newer one could offer it, so
     * the queueing waits for `plugins_loaded`, just after the package has chosen.
     */
    public function apply(): void
    {
        if ($this->waiting) {
            return;
        }

        if ($this->afterPlugins instanceof AfterPluginsLoaded && ($this->afterPlugins)($this->queue(...))) {
            $this->waiting = true;

            return;
        }

        $this->queue();
    }

    /**
     * Queue what was discovered.
     */
    private function queue(): void
    {
        $this->waiting = false;
        $factory = $this->abilityFactory instanceof \Closure ? ($this->abilityFactory)() : $this->abilityFactory;

        foreach ($this->getItems() as $discoveredItem) {
            if (! is_array($discoveredItem)
                || ! is_string($discoveredItem['class'] ?? null)
                || ! ($discoveredItem['attribute'] ?? null) instanceof \ReflectionAttribute) {
                continue;
            }

            $className = $discoveredItem['class'];
            $abilityAttribute = $discoveredItem['attribute'];

            try {
                /** @var Ability $ability */
                $ability = $abilityAttribute->newInstance();

                $instance = $this->getInstanceFromPool($className);

                if (! $instance instanceof AbilityHandler) {
                    $this->logger?->error(sprintf(
                        'Class %s carries #[Ability] but does not implement %s; ability "%s" was not registered.',
                        $className,
                        AbilityHandler::class,
                        $ability->name,
                    ));

                    continue;
                }

                // An ability naming a category nobody declared fails to register
                // silently. Declaring a fallback here means the attribute alone
                // is enough; an explicit Ability::category() still wins.
                $factory->ensureCategory($ability->category);

                $queued = $factory->handle(
                    name: $ability->name,
                    handler: $instance,
                    category: $ability->category,
                    label: $ability->label,
                    description: $ability->description,
                    behaviour: $ability->behaviour,
                );

                // A name declared before keeps its first declaration: this class is then not its source
                if (in_array($queued, $factory->service()->pending(), true)) {
                    $this->sources?->record($queued->name, $instance::class, $ability->behaviour);
                }
            } catch (\Throwable $e) {
                $this->logger?->error(
                    sprintf('Failed to register ability from %s: %s', $className, $e->getMessage()),
                    ['exception' => $e]
                );
            }
        }
    }

    /**
     * {@inheritDoc}
     */
    public function getIdentifier(): string
    {
        return 'ability';
    }
}
