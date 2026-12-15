<?php

declare(strict_types=1);

namespace Pollora\Ajax\Infrastructure\Services;

use Pollora\Ajax\Domain\Model\AjaxAccess;
use Pollora\Ajax\Domain\Model\AjaxAction;
use Pollora\Ajax\Factory\AjaxFactory;
use Pollora\Attributes\Ajax;
use Pollora\Discovery\Domain\Contracts\DiscoveryInterface;
use Pollora\Discovery\Domain\Contracts\DiscoveryLocationInterface;
use Pollora\Discovery\Domain\Contracts\ReflectionCacheInterface;
use Pollora\Discovery\Domain\Services\HasInstancePool;
use Pollora\Discovery\Domain\Services\IsDiscovery;
use Pollora\Hook\Infrastructure\Services\HookDiscovery;
use Psr\Log\LoggerInterface;
use Spatie\StructureDiscoverer\Data\DiscoveredClass;
use Spatie\StructureDiscoverer\Data\DiscoveredStructure;

/**
 * Discovery service for `#[Ajax]` attribute-decorated methods.
 *
 * Scans application and theme classes for public methods bearing the
 * {@see Ajax} attribute, then registers each one as a WordPress AJAX
 * action through the {@see AjaxFactory} from the `pollora/ajax` package.
 *
 * The discovery/apply two-phase workflow mirrors {@see HookDiscovery}:
 *  1. **discover()** — collects method metadata (class, method, attribute) into items.
 *  2. **apply()** — instantiates classes from the pool and registers hooks.
 *
 * @see Ajax          The PHP attribute scanned by this discovery.
 * @see AjaxFactory   The factory used to create and register actions.
 */
final class AjaxDiscovery implements DiscoveryInterface
{
    use HasInstancePool;
    use IsDiscovery;

    /**
     * A user type that is none of the {@see AjaxAction} ones: the action targets neither logged-in users nor guests.
     */
    private const string NO_AUDIENCE = 'none';

    /**
     * @param  AjaxFactory  $ajaxFactory  The factory that creates and auto-registers AJAX actions.
     * @param  LoggerInterface|null  $logger  Optional logger for error reporting during apply phase.
     */
    public function __construct(
        private readonly AjaxFactory $ajaxFactory,
        private readonly ?LoggerInterface $logger = null,
    ) {}

    /**
     * Discover public methods annotated with `#[Ajax]`.
     *
     * Iterates over every public method of the given structure and collects
     * those bearing the {@see Ajax} attribute into the discovery items.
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

        // Without a reflection cache there is nothing to read the methods with: the class is skipped, as one that cannot be reflected
        if (! $reflectionCache instanceof ReflectionCacheInterface) {
            return;
        }

        try {
            $className = $structure->namespace.'\\'.$structure->name;

            foreach ($reflectionCache->getPublicMethods($className) as $method) {
                foreach ($method->getAttributes(Ajax::class) as $attribute) {
                    $this->getItems()->add($location, [
                        'class' => $className,
                        'method' => $method->getName(),
                        'attribute' => $attribute,
                    ]);
                }
            }
        } catch (\Throwable) {
            // Skip classes that can't be reflected (missing dependencies, etc.)
        }
    }

    /**
     * Apply all discovered `#[Ajax]` methods by registering them as WordPress AJAX actions.
     *
     * Each action is configured and registered inside its own error boundary: a failure is logged against that
     * action, and the others are registered all the same.
     */
    public function apply(): void
    {
        foreach ($this->getItems() as $discoveredItem) {
            if (! is_array($discoveredItem)
                || ! is_string($discoveredItem['class'] ?? null)
                || ! is_string($discoveredItem['method'] ?? null)
                || ! ($discoveredItem['attribute'] ?? null) instanceof \ReflectionAttribute) {
                continue;
            }

            $className = $discoveredItem['class'];
            $methodName = $discoveredItem['method'];
            $ajaxAttribute = $discoveredItem['attribute'];

            $ajax = null;

            try {
                /** @var Ajax $ajax */
                $ajax = $ajaxAttribute->newInstance();

                $this->register($ajax, $className, $methodName);
            } catch (\Throwable $e) {
                $this->logger?->error(
                    sprintf('Failed to register Ajax action "%s" from %s::%s: %s', $ajax->action ?? 'unknown', $className, $methodName, $e->getMessage()),
                    ['exception' => $e]
                );
            }
        }
    }

    /**
     * Registers one discovered method:
     *  1. Resolves the class instance from the shared instance pool (with DI).
     *  2. Calls {@see AjaxFactory::listen()} to create the action.
     *  3. Applies the access level via {@see AjaxAccess::applyTo()}, the nonce, and the capability the attribute
     *     requires (an empty capability is an error: the action is not registered, rather than registered open).
     *
     * The action registers itself when it is destroyed, that is when this method is left: it must stay local, so
     * that whatever the registration throws reaches the caller while it is still dealing with this action.
     *
     * @throws \Throwable When the action cannot be configured or registered.
     */
    private function register(Ajax $ajax, string $className, string $methodName): void
    {
        if ($ajax->capability !== null && trim($ajax->capability) === '') {
            // Fail closed: an empty capability is a mistake, and the action must not run open to everyone.
            throw new \InvalidArgumentException('the capability of the #[Ajax] attribute must not be empty');
        }

        $instance = $this->getInstanceFromPool($className);
        $handler = [$instance, $methodName];

        if (! is_callable($handler)) {
            // Fail early: WordPress would only find out when the action is requested.
            throw new \InvalidArgumentException(sprintf('the #[Ajax] method %s::%s() must be public', $className, $methodName));
        }

        $action = $this->ajaxFactory->listen($ajax->action, $handler);

        try {
            $ajax->access->applyTo($action);
            $this->applyNonce($action, $ajax->nonce);

            if ($ajax->capability !== null) {
                $action->requireCapability($ajax->capability);
            }
        } catch (\Throwable $throwable) {
            // It will still register itself: leave it no audience, so that no hook is added for it, and keep a
            // nonce required in case a registrar of the project hooks it all the same.
            $action->setUserType(self::NO_AUDIENCE)->requireNonce();

            throw $throwable;
        }
    }

    /**
     * Passes what the attribute says about the nonce on to the action: `true` verifies a nonce named after the
     * action, a string verifies the nonce of that name (an empty one means the action name), `false` turns the
     * nonce off on purpose, and `null` leaves the action undecided (reported by the registrar).
     */
    private function applyNonce(AjaxAction $action, bool|string|null $nonce): void
    {
        if ($nonce === true || $nonce === '') {
            $action->requireNonce();
        } elseif (is_string($nonce)) {
            $action->requireNonce($nonce);
        } elseif ($nonce === false) {
            $action->withoutNonce();
        }
    }

    /**
     * {@inheritDoc}
     */
    public function getIdentifier(): string
    {
        return 'ajax';
    }
}
