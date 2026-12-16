<?php

declare(strict_types=1);

namespace Pollora\Ability\UI\Console;

use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Pollora\Abilities\Application\Service\RegisterAbilityService;
use Pollora\Abilities\Domain\Model\Ability;
use Pollora\Ability\Infrastructure\Services\AbilitySources;
use Pollora\Support\Domain\Value;

/**
 * Lists the abilities the project declared, by `#[Ability]` or the facade, as WordPress registered them.
 *
 * Those of WordPress core and of plugins that do not declare theirs through Pollora are left out.
 */
#[Description('List the abilities the project publishes')]
#[Signature('pollora:abilities:list {--json : Output JSON, for scripts}')]
class AbilityListCommand extends Command
{
    /**
     * The services are asked for here rather than by the constructor: Artisan builds every command, whichever one runs.
     */
    public function handle(RegisterAbilityService $abilities, AbilitySources $sources): int
    {
        if (! function_exists('wp_get_abilities') || ! function_exists('wp_get_ability')) {
            $this->error('The Abilities API is not available: WordPress 6.9 or later has to be loaded.');

            return self::FAILURE;
        }

        // WordPress builds its registry on first use, which is what publishes the declarations
        wp_get_abilities();

        $rows = $this->rows($abilities, $sources);
        $pending = array_map(static fn (Ability $ability): string => $ability->name, $abilities->pending());

        if ($pending !== []) {
            $this->output->getErrorStyle()->warning('Declared but not published: '.implode(', ', $pending));
        }

        if ($this->option('json')) {
            $this->line((string) json_encode($rows, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));

            return self::SUCCESS;
        }

        if ($rows === []) {
            $this->info('No ability is published.');

            return self::SUCCESS;
        }

        $this->table(
            ['Name', 'Label', 'Category', 'Source', 'Behaviour'],
            array_map(static fn (array $row): array => [
                $row['name'],
                $row['label'],
                $row['category'],
                $row['source'] ?? 'Ability facade',
                $row['behaviour'] ?? ($row['readonly'] === false ? 'updates or deletes' : '—'),
            ], $rows),
        );

        return self::SUCCESS;
    }

    /**
     * @return list<array{name: string, label: string, category: string, source: class-string|null, behaviour: string|null, readonly: bool|null, destructive: bool|null, idempotent: bool|null}>
     */
    private function rows(RegisterAbilityService $abilities, AbilitySources $sources): array
    {
        $rows = [];

        foreach ($abilities->registered() as $name) {
            $ability = wp_get_ability($name);

            // Unregistered since by a plugin
            if ($ability === null) {
                continue;
            }

            $annotations = Value::array(Value::array($ability->get_meta())['annotations'] ?? null);
            $flag = static fn (string $key): ?bool => is_bool($annotations[$key] ?? null) ? $annotations[$key] : null;
            $source = $sources->find($name);

            $rows[] = [
                'name' => $name,
                'label' => $ability->get_label(),
                'category' => $ability->get_category(),
                'source' => $source['class'] ?? null,
                'behaviour' => $source === null ? $this->behaviour($flag('readonly'), $flag('destructive')) : $source['behaviour']->value,
                'readonly' => $flag('readonly'),
                'destructive' => $flag('destructive'),
                'idempotent' => $flag('idempotent'),
            ];
        }

        usort($rows, static fn (array $a, array $b): int => $a['name'] <=> $b['name']);

        return $rows;
    }

    /**
     * The behaviour the annotations tell apart: an update and a delete have the same ones.
     */
    private function behaviour(?bool $readonly, ?bool $destructive): ?string
    {
        return match (true) {
            $readonly === true => 'reads',
            $readonly === false && $destructive === false => 'creates',
            default => null,
        };
    }
}
