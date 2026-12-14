<?php

declare(strict_types=1);

use Pollora\Plugin\Domain\Contracts\PluginModuleInterface;
use Pollora\Plugin\Domain\Support\PluginList;

// PluginModule ties "enabled" to "active": a double tells the two states apart
function listedPlugin(string $name, bool $active = false, bool $enabled = false): PluginModuleInterface
{
    return Mockery::mock(PluginModuleInterface::class, [
        'getName' => $name,
        'getSlug' => 'slug-'.$name,
        'isActive' => $active,
        'isEnabled' => $enabled,
        'isDisabled' => ! $enabled,
    ]);
}

beforeEach(function (): void {
    $this->gamma = listedPlugin('gamma', active: true);
    $this->beta = listedPlugin('beta', enabled: true);
    $this->alpha = listedPlugin('alpha', active: true, enabled: true);
    $this->all = ['g' => $this->gamma, 'b' => $this->beta, 'a' => $this->alpha];
    $this->plugins = new PluginList($this->all);
});

it('holds the plugins under their keys, and can be counted and walked', function (): void {
    expect($this->plugins->all())->toBe($this->all)
        ->and(iterator_to_array($this->plugins))->toBe($this->all)
        ->and(count($this->plugins))->toBe(3)
        ->and($this->plugins->isEmpty())->toBeFalse()
        ->and((new PluginList)->isEmpty())->toBeTrue()
        ->and((new PluginList)->all())->toBe([]);
});

it('filters by state without changing itself', function (): void {
    expect(array_keys($this->plugins->active()->all()))->toBe(['g', 'a'])
        ->and(array_keys($this->plugins->inactive()->all()))->toBe(['b'])
        ->and(array_keys($this->plugins->enabled()->all()))->toBe(['b', 'a'])
        ->and(array_keys($this->plugins->disabled()->all()))->toBe(['g'])
        ->and(array_keys($this->plugins->filter(fn (PluginModuleInterface $plugin): bool => $plugin->getName() === 'beta')->all()))->toBe(['b'])
        ->and($this->plugins)->toHaveCount(3);
});

it('sorts by name both ways, keeping the keys', function (): void {
    expect(array_keys($this->plugins->sortByName()->all()))->toBe(['a', 'b', 'g'])
        ->and(array_keys($this->plugins->sortByName('desc')->all()))->toBe(['g', 'b', 'a'])
        ->and(array_keys($this->plugins->all()))->toBe(['g', 'b', 'a']);
});

it('finds a plugin by its exact name', function (): void {
    expect($this->plugins->findByName('beta'))->toBe($this->beta)
        ->and($this->plugins->findByName('Beta'))->toBeNull();
});

it('finds a plugin by its slug', function (): void {
    expect($this->plugins->findBySlug($this->alpha->getSlug()))->toBe($this->alpha)
        ->and($this->plugins->findBySlug('nope'))->toBeNull();
});
