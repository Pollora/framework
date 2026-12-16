<?php

declare(strict_types=1);

namespace Pollora\Discovery\Domain\Services;

use Pollora\Discovery\Domain\Contracts\ReflectionCacheInterface;
use Pollora\Entity\Application\Service\EntityRegistrationService;
use Pollora\Entity\Domain\Model\Entity;
use Pollora\Entity\Port\Out\EntityRegistryPort;
use Pollora\Support\Domain\Value;
use Pollora\Translation\Infrastructure\Adapters\TranslatingEntityRegistry;

/**
 * Trait providing support for the configuring lifecycle hook.
 *
 * This trait can be used by discovery services to call an optional
 * configuring method on discovered classes before registration.
 *
 * Classes using this trait must:
 * - Use the HasInstancePool trait
 * - Implement ConfigurableDiscoveryInterface
 */
trait HasConfiguringSupport
{
    /**
     * Call the configuring method on the class instance if it exists.
     *
     * This method is called just before registration, allowing the class
     * to perform additional configuration using the entity instance.
     *
     * @param  string  $className  The fully qualified class name to process
     * @param  string  $slug  The entity slug
     * @param  string|null  $singular  The singular name
     * @param  string|null  $plural  The plural name
     * @param  array<string, mixed>  $args  Additional arguments
     * @param  int  $priority  Declaration priority
     * @param  ReflectionCacheInterface|null  $reflectionCache  Optional reflection cache
     * @return object|null The entity if configuring was called, null otherwise
     */
    protected function processConfiguring(string $className, string $slug, ?string $singular = null, ?string $plural = null, array $args = [], int $priority = 5, ?ReflectionCacheInterface $reflectionCache = null): ?object
    {
        try {
            if (! $reflectionCache instanceof ReflectionCacheInterface) {
                throw new \LogicException('configuring() is read through a reflection cache, and none was given.');
            }

            $reflectionClass = $reflectionCache->getClassReflection($className);

            if (! $reflectionClass->isInstantiable()) {
                return null;
            }

            $instance = $this->getInstanceFromPool(
                $className,
                fn (): object => $reflectionClass->newInstance()
            );

            if (! method_exists($instance, 'configuring')) {
                return null;
            }

            $entity = $this->createEntityForConfiguring($slug, $singular, $plural, $args, $priority);

            $instance->configuring($entity);

            return $entity;

        } catch (\Throwable $throwable) {
            $this->logger?->error(sprintf('Failed to process configuring for %s', $className), ['exception' => $throwable]);

            return null;
        }
    }

    /**
     * Apply smart merge logic for entity and attribute configurations.
     *
     * This method merges configurations from the configuring() method with
     * attribute-based configurations, giving priority to configuring() values.
     *
     * @param  object  $configuredEntity  The entity configured via configuring()
     * @param  array<string, mixed>  $attributeArgs  Arguments from attribute processing
     */
    protected function applySmartMerge(object $configuredEntity, array $attributeArgs): void
    {
        if (! method_exists($configuredEntity, 'getArgs') || ! method_exists($configuredEntity, 'setRawArgs')) {
            throw new \LogicException(sprintf('The configured %s cannot take the attribute arguments: it needs getArgs() and setRawArgs(), as post types and taxonomies have.', $configuredEntity::class));
        }

        // Get the args built from entity properties via ArgumentHelper
        $entityArgs = Value::map($configuredEntity->getArgs());

        // Merge the args with configuring() taking priority
        $finalArgs = array_merge($attributeArgs, $entityArgs);

        // For labels, do a smart merge: use configuring labels as base, add missing ones from attributes.
        // After the merge above, which would otherwise replace the attribute's labels as a whole.
        if (isset($entityArgs['labels']) && isset($attributeArgs['labels'])) {
            $finalArgs['labels'] = array_merge(Value::array($attributeArgs['labels']), Value::array($entityArgs['labels']));
        }

        $configuredEntity->setRawArgs($finalArgs);
    }

    /**
     * Register an entity using the appropriate registry adapter.
     *
     * @param  object  $entity  The entity to register
     * @param  string  $registryClass  The registry adapter class
     */
    protected function registerEntity(object $entity, string $registryClass): void
    {
        $adapter = new $registryClass;

        if (! $entity instanceof Entity || ! $adapter instanceof EntityRegistryPort) {
            throw new \LogicException(sprintf('Only an %s can be registered, through an %s; %s and %s given.', Entity::class, EntityRegistryPort::class, $entity::class, $registryClass));
        }

        $registry = new TranslatingEntityRegistry($adapter);
        $registrationService = new EntityRegistrationService($registry);
        $registrationService->registerEntity($entity);
    }
}
