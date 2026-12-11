<?php

declare(strict_types=1);

use Pollora\Discovery\Domain\Services\HasConfiguringSupport;

/** An entity as the post type and taxonomy discoveries build it: arguments in, raw arguments out. */
final class SmartMergeProbeEntity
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

/** The trait, as a discovery uses it once configuring() has run. */
final class SmartMergeProbeDiscovery
{
    use HasConfiguringSupport;

    /** @param  array<string, mixed>  $attributeArgs */
    public function merge(object $entity, array $attributeArgs): void
    {
        $this->applySmartMerge($entity, $attributeArgs);
    }
}

describe('HasConfiguringSupport::applySmartMerge()', function (): void {
    it('keeps the labels configuring() sets and adds the ones only the attribute gives', function (): void {
        $entity = new SmartMergeProbeEntity(['labels' => ['name' => 'Novels'], 'public' => true]);

        (new SmartMergeProbeDiscovery)->merge($entity, ['labels' => ['name' => 'Books', 'singular_name' => 'Book'], 'public' => false, 'has_archive' => true]);

        expect($entity->raw)->toBe([
            'labels' => ['name' => 'Novels', 'singular_name' => 'Book'],
            'public' => true,
            'has_archive' => true,
        ]);
    });

    it('takes the labels of the attribute when configuring() sets none', function (): void {
        $entity = new SmartMergeProbeEntity(['public' => true]);

        (new SmartMergeProbeDiscovery)->merge($entity, ['labels' => ['name' => 'Books']]);

        expect($entity->raw)->toBe(['labels' => ['name' => 'Books'], 'public' => true]);
    });
});
