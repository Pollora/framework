<?php

declare(strict_types=1);

use Brain\Monkey\Functions;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Artisan;
use Pollora\Abilities\Application\Service\RegisterAbilityService;
use Pollora\Abilities\Domain\Model\Ability;
use Pollora\Abilities\Domain\Model\AbilityCategory;
use Pollora\Abilities\Domain\Model\Behaviour;
use Pollora\Abilities\Port\Out\AbilityCategoryRegistrarPort;
use Pollora\Abilities\Port\Out\AbilityRegistrarPort;
use Pollora\Ability\Infrastructure\Services\AbilitySources;
use Pollora\Ability\UI\Console\AbilityListCommand;

/**
 * The command over a real service whose registry is an array, published on the
 * first wp_get_abilities() call as WordPress does.
 *
 * @param  array<string, Behaviour>  $declared  Ability name => behaviour
 */
function abilityList(array $declared): AbilitySources
{
    $registrar = new class implements AbilityRegistrarPort
    {
        /** @var array<string, Ability> */
        public array $registry = [];

        public function register(Ability $ability): bool
        {
            $this->registry[$ability->name] = $ability;

            return true;
        }

        public function exists(string $name): bool
        {
            return isset($this->registry[$name]);
        }
    };
    $categories = new class implements AbilityCategoryRegistrarPort
    {
        public function register(AbilityCategory $category): bool
        {
            return true;
        }

        public function exists(string $slug): bool
        {
            return false;
        }
    };

    $service = new RegisterAbilityService($registrar, $categories);

    foreach ($declared as $name => $behaviour) {
        $service->queue(Ability::create($name, 'Label of '.$name, 'Description', 'things', ['type' => 'object'], fn (): array => [], fn (): bool => true, $behaviour));
    }

    Functions\when('wp_get_abilities')->alias(function () use ($service): array {
        $service->flushAbilities();

        return [];
    });
    Functions\when('wp_get_ability')->alias(function (string $name) use ($registrar): ?object {
        $ability = $registrar->registry[$name] ?? null;

        return $ability === null || $name === 'acme/removed' ? null : new readonly class($ability)
        {
            public function __construct(private Ability $ability) {}

            public function get_label(): string
            {
                return $this->ability->label;
            }

            public function get_category(): string
            {
                return $this->ability->category;
            }

            /** @return array<string, mixed> */
            public function get_meta(): array
            {
                return $this->ability->name === 'acme/bare' ? [] : ['annotations' => $this->ability->annotations->toArray()];
            }
        };
    });

    $sources = new AbilitySources;
    app()->instance(RegisterAbilityService::class, $service);
    app()->instance(AbilitySources::class, $sources);

    resolve(Kernel::class)->registerCommand(app()->make(AbilityListCommand::class));

    return $sources;
}

// First in the file: a function Brain Monkey has defined stays defined for the rest of the process
it('fails when the Abilities API is not loaded', function (): void {
    app()->instance(RegisterAbilityService::class, new RegisterAbilityService(Mockery::mock(AbilityRegistrarPort::class), Mockery::mock(AbilityCategoryRegistrarPort::class)));
    resolve(Kernel::class)->registerCommand(app()->make(AbilityListCommand::class));

    $this->artisan('pollora:abilities:list')
        ->expectsOutputToContain('The Abilities API is not available')
        ->assertFailed();
});

it('gives every published ability as JSON, sorted by name', function (): void {
    abilityList(['acme/update' => Behaviour::Updates, 'acme/create' => Behaviour::Creates, 'acme/removed' => Behaviour::Reads])
        ->record('acme/update', ArrayObject::class, Behaviour::Updates);

    expect(Artisan::call('pollora:abilities:list', ['--json' => true]))->toBe(0)
        ->and(json_decode(Artisan::output(), true))->toBe([
            ['name' => 'acme/create', 'label' => 'Label of acme/create', 'category' => 'things', 'source' => null, 'behaviour' => 'creates', 'readonly' => false, 'destructive' => false, 'idempotent' => false],
            ['name' => 'acme/update', 'label' => 'Label of acme/update', 'category' => 'things', 'source' => 'ArrayObject', 'behaviour' => 'updates', 'readonly' => false, 'destructive' => true, 'idempotent' => true],
        ]);
});

it('tells apart only what the annotations tell apart for a facade ability', function (): void {
    abilityList(['acme/read' => Behaviour::Reads, 'acme/drop' => Behaviour::Deletes, 'acme/bare' => Behaviour::Reads]);

    Artisan::call('pollora:abilities:list', ['--json' => true]);

    expect(array_column(json_decode(Artisan::output(), true), 'behaviour', 'name'))
        ->toBe(['acme/bare' => null, 'acme/drop' => null, 'acme/read' => 'reads']);
});

it('prints a table with the source and the behaviour', function (): void {
    abilityList(['acme/drop' => Behaviour::Deletes, 'acme/bare' => Behaviour::Reads, 'acme/own' => Behaviour::Deletes])
        ->record('acme/own', ArrayObject::class, Behaviour::Deletes);

    $this->artisan('pollora:abilities:list')
        ->expectsTable(['Name', 'Label', 'Category', 'Source', 'Behaviour'], [
            ['acme/bare', 'Label of acme/bare', 'things', 'Ability facade', '—'],
            ['acme/drop', 'Label of acme/drop', 'things', 'Ability facade', 'updates or deletes'],
            ['acme/own', 'Label of acme/own', 'things', 'ArrayObject', 'deletes'],
        ])
        ->assertSuccessful();
});

it('says when nothing is published', function (): void {
    abilityList([]);

    $this->artisan('pollora:abilities:list')
        ->expectsOutputToContain('No ability is published.')
        ->assertSuccessful();
});

it('warns about a declaration that was not published', function (): void {
    abilityList(['acme/late' => Behaviour::Reads]);
    Functions\when('wp_get_abilities')->justReturn([]);

    $this->artisan('pollora:abilities:list')
        ->expectsOutputToContain('Declared but not published: acme/late')
        ->assertSuccessful();
});
