<?php

declare(strict_types=1);

namespace Pollora\BlockPattern\Infrastructure\Registrars;

use Pollora\BlockPattern\Domain\Contracts\PatternCategoryRegistrarInterface;

/**
 * WordPress implementation of PatternCategoryRegistrarInterface.
 *
 * This is an adapter in hexagonal architecture that connects
 * our domain to WordPress for pattern category registration.
 */
class WordPressPatternCategoryRegistrar implements PatternCategoryRegistrarInterface
{
    /**
     * {@inheritdoc}
     */
    public function registerCategory(string $slug, array $attributes): void
    {
        if (! function_exists('register_block_pattern_category')) {
            return;
        }

        $properties = [];

        foreach (['label', 'description'] as $key) {
            if (is_string($attributes[$key] ?? null)) {
                $properties[$key] = $attributes[$key];
            }
        }

        \register_block_pattern_category($slug, $properties);
    }
}
