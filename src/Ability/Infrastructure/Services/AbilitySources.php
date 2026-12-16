<?php

declare(strict_types=1);

namespace Pollora\Ability\Infrastructure\Services;

use Pollora\Abilities\Domain\Model\Behaviour;

/**
 * Which class declared each ability discovery queued, for `pollora:abilities:list`.
 *
 * An ability does not keep the class it came from, nor its behaviour: its
 * annotations are the same for Behaviour::Updates and Behaviour::Deletes.
 */
final class AbilitySources
{
    /**
     * @var array<string, array{class: class-string, behaviour: Behaviour}>
     */
    private array $sources = [];

    /**
     * @param  class-string  $class
     */
    public function record(string $ability, string $class, Behaviour $behaviour): void
    {
        $this->sources[$ability] = ['class' => $class, 'behaviour' => $behaviour];
    }

    /**
     * @return array{class: class-string, behaviour: Behaviour}|null Null for an ability declared through the facade.
     */
    public function find(string $ability): ?array
    {
        return $this->sources[$ability] ?? null;
    }
}
