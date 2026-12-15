<?php

declare(strict_types=1);

namespace Pollora\Hook\Infrastructure\Services;

use Pollora\Attributes\Action;
use Pollora\Attributes\Async;
use Pollora\Attributes\Filter;
use Pollora\Discovery\Domain\Contracts\DiscoveryInterface;
use Pollora\Discovery\Domain\Contracts\DiscoveryLocationInterface;
use Pollora\Discovery\Domain\Contracts\ReflectionCacheInterface;
use Pollora\Discovery\Domain\Services\HasInstancePool;
use Pollora\Discovery\Domain\Services\IsDiscovery;
use Pollora\Hook\Application\Services\AsyncDeclarationFailures;
use Pollora\Hook\Domain\Contract\Action as ActionContract;
use Pollora\Hook\Domain\Contract\Filter as FilterContract;
use Psr\Log\LoggerInterface;
use Spatie\StructureDiscoverer\Data\DiscoveredClass;
use Spatie\StructureDiscoverer\Data\DiscoveredStructure;

/**
 * Hook Discovery
 *
 * Discovers methods decorated with Action and Filter attributes and registers them
 * as WordPress hooks. This discovery class scans for methods that have
 * the #[Action] or #[Filter] attributes and processes them through the
 * Hook services for registration.
 */
final class HookDiscovery implements DiscoveryInterface
{
    use HasInstancePool;
    use IsDiscovery;

    /**
     * Create a new Hook discovery
     *
     * @param  ActionContract  $actionService  The action service for hook registration
     * @param  FilterContract  $filterService  The filter service for hook registration
     */
    public function __construct(
        private readonly ActionContract $actionService,
        private readonly FilterContract $filterService,
        private readonly ?LoggerInterface $logger = null,
        private readonly ?AsyncDeclarationFailures $asyncFailures = null,
    ) {}

    /**
     * {@inheritDoc}
     *
     * Discovers methods with Action and Filter attributes and collects them for registration.
     * Only processes public methods that have hook attributes.
     */
    public function discover(DiscoveryLocationInterface $location, DiscoveredStructure $structure, ?ReflectionCacheInterface $reflectionCache = null): void
    {
        // Only process classes
        if (! $structure instanceof DiscoveredClass) {
            return;
        }

        // Skip abstract classes
        if ($structure->isAbstract) {
            return;
        }

        // Without a reflection cache there is nothing to read the methods with: the class is skipped, as one that cannot be reflected
        if (! $reflectionCache instanceof ReflectionCacheInterface) {
            return;
        }

        try {
            $className = $structure->namespace.'\\'.$structure->name;
            $methods = $reflectionCache->getPublicMethods($className);

            foreach ($methods as $method) {
                // Check for Action attributes
                $actionAttributes = $method->getAttributes(Action::class);
                foreach ($actionAttributes as $actionAttribute) {
                    $this->getItems()->add($location, [
                        'type' => 'action',
                        'class' => $className,
                        'method' => $method->getName(),
                        'attribute' => $actionAttribute,
                        'reflection_method' => $method,
                    ]);
                }

                // Check for Filter attributes
                $filterAttributes = $method->getAttributes(Filter::class);
                foreach ($filterAttributes as $filterAttribute) {
                    $this->getItems()->add($location, [
                        'type' => 'filter',
                        'class' => $className,
                        'method' => $method->getName(),
                        'attribute' => $filterAttribute,
                        'reflection_method' => $method,
                    ]);
                }

                // An #[Async] with neither #[Action] nor #[Filter] has nothing to apply to
                $asyncAttributes = $method->getAttributes(Async::class);
                if ($asyncAttributes !== [] && $actionAttributes === [] && $filterAttributes === []) {
                    $this->getItems()->add($location, [
                        'type' => 'async',
                        'class' => $className,
                        'method' => $method->getName(),
                        'attribute' => $asyncAttributes[0],
                        'reflection_method' => $method,
                    ]);
                }
            }
        } catch (\Throwable) {
            // Skip classes that can't be reflected
            // This might happen for classes with missing dependencies
            return;
        }
    }

    /**
     * A discovered item, when it holds what apply() needs.
     *
     * @return array{type: string, class: class-string, method: string, attribute: \ReflectionAttribute<object>, reflection_method: \ReflectionMethod}|null
     */
    private function hookItem(mixed $item): ?array
    {
        if (! is_array($item)
            || ! is_string($item['type'] ?? null)
            || ! is_string($item['class'] ?? null) || ! class_exists($item['class'])
            || ! is_string($item['method'] ?? null)
            || ! ($item['attribute'] ?? null) instanceof \ReflectionAttribute
            || ! ($item['reflection_method'] ?? null) instanceof \ReflectionMethod) {
            return null;
        }

        return [
            'type' => $item['type'],
            'class' => $item['class'],
            'method' => $item['method'],
            'attribute' => $item['attribute'],
            'reflection_method' => $item['reflection_method'],
        ];
    }

    /**
     * {@inheritDoc}
     *
     * Applies discovered hook methods by registering them through the Hook services.
     * Each discovered method is registered as an action or filter hook.
     */
    public function apply(): void
    {
        foreach ($this->getItems() as $discoveredItem) {
            $item = $this->hookItem($discoveredItem);

            if ($item === null) {
                continue;
            }

            [
                'type' => $hookType,
                'class' => $className,
                'method' => $methodName,
                'attribute' => $hookAttribute,
                'reflection_method' => $reflectionMethod
            ] = $item;

            try {
                if ($hookType === 'action') {
                    /** @var Action $action */
                    $action = $hookAttribute->newInstance();

                    // Create instance and call method directly; asynchronously when #[Async] says so
                    $instance = $this->getInstanceFromPool($className);
                    (new AsyncAttributeRegistrar($this->actionService, $this->logger, $this->asyncFailures))->register(
                        hook: $action->hook,
                        instance: $instance,
                        method: $reflectionMethod,
                        priority: $action->priority
                    );
                } elseif ($hookType === 'async') {
                    $this->logger?->error(sprintf('#[Async] on %s::%s() is ignored: the method has no #[Action] to make asynchronous.', ltrim($className, '\\'), $methodName));
                    $this->asyncFailures?->fail($className, $methodName, 'the method has no #[Action] to make asynchronous');
                } elseif ($hookType === 'filter') {
                    /** @var Filter $filter */
                    $filter = $hookAttribute->newInstance();

                    if (AsyncAttributeRegistrar::isDeclaredOn($reflectionMethod)) {
                        $this->logger?->error(sprintf('#[Async] on %s::%s() is ignored: a filter returns a value to its caller and cannot be deferred.', ltrim($className, '\\'), $methodName));
                        $this->asyncFailures?->fail($className, $methodName, 'a filter returns a value to its caller and cannot be deferred');
                    }

                    // Create instance and call method directly
                    $instance = $this->getInstanceFromPool($className);
                    $this->filterService->add(
                        hooks: $filter->hook,
                        callback: [$instance, $methodName],
                        priority: $filter->priority
                    );
                }
            } catch (\Throwable $e) {
                // Log the error but continue with other hooks
                $this->logger?->error(sprintf('Failed to register %s hook from method %s::%s', $hookType, $className, $methodName), ['exception' => $e]);
            }
        }
    }

    /**
     * {@inheritDoc}
     */
    public function getIdentifier(): string
    {
        return 'hooks';
    }
}
