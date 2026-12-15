<?php

declare(strict_types=1);

use Pollora\Discovery\Domain\Contracts\ReflectionCacheInterface;
use Pollora\Discovery\Domain\Services\HasConfiguringSupport;
use Psr\Log\LoggerInterface;

/** An entity as the post type and taxonomy discoveries build it: arguments in, raw arguments out. */
final class ConfiguringProbeEntity
{
    /** @var array<string, mixed> */
    public array $raw = [];

    /** @param  array<string, mixed>  $args */
    public function __construct(private readonly array $args = []) {}

    /** @return array<string, mixed> */
    public function getArgs(): array
    {
        return $this->args;
    }

    /** @param  array<string, mixed>  $args */
    public function setRawArgs(array $args): void
    {
        $this->raw = $args;
    }
}

/** A class whose configuring() fails. */
final class FailingConfiguringProbe
{
    public function configuring(): never
    {
        throw new RuntimeException('cannot configure');
    }
}

/** The trait, as a discovery uses it (not final: the trait calls the protected methods below with its own signature). */
class ConfiguringProbeDiscovery
{
    use HasConfiguringSupport;

    public function __construct(private readonly ?LoggerInterface $logger = null) {}

    public function configure(string $className, ReflectionCacheInterface $reflectionCache): ?object
    {
        return $this->processConfiguring($className, 'book', reflectionCache: $reflectionCache);
    }

    /** @param  array<string, mixed>  $attributeArgs */
    public function merge(object $entity, array $attributeArgs): void
    {
        $this->applySmartMerge($entity, $attributeArgs);
    }

    protected function getInstanceFromPool(string $className, callable $factory): object
    {
        return $factory();
    }

    /** @param  array<string, mixed>  $args */
    protected function createEntityForConfiguring(string $slug, ?string $singular = null, ?string $plural = null, array $args = [], int $priority = 5): object
    {
        return new ConfiguringProbeEntity($args);
    }
}

function configuringReflection(): ReflectionCacheInterface
{
    $cache = Mockery::mock(ReflectionCacheInterface::class);
    $cache->shouldReceive('getClassReflection')->andReturnUsing(fn (string $class): ReflectionClass => new ReflectionClass($class));

    return $cache;
}

describe('HasConfiguringSupport', function (): void {
    it('logs the exception a configuring() method throws, and gives no entity', function (): void {
        $logged = [];
        $logger = Mockery::mock(LoggerInterface::class);
        $logger->shouldReceive('error')->once()->andReturnUsing(function (string $message, array $context) use (&$logged): void {
            $logged = [$message, $context];
        });

        $entity = (new ConfiguringProbeDiscovery($logger))->configure(FailingConfiguringProbe::class, configuringReflection());

        expect($entity)->toBeNull()
            ->and($logged[0])->toBe('Failed to process configuring for '.FailingConfiguringProbe::class)
            ->and($logged[1]['exception'])->toBeInstanceOf(RuntimeException::class)
            ->and($logged[1]['exception']->getMessage())->toBe('cannot configure');
    });

    it('gives no entity for a failing configuring() when the discovery has no logger', function (): void {
        expect((new ConfiguringProbeDiscovery)->configure(FailingConfiguringProbe::class, configuringReflection()))->toBeNull();
    });
});
