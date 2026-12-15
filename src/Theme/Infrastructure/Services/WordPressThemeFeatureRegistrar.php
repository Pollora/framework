<?php

declare(strict_types=1);

namespace Pollora\Theme\Infrastructure\Services;

use Pollora\Support\Domain\Value;
use Pollora\Theme\Domain\Contracts\ThemeFeatureRegistrarInterface;

/**
 * Registers theme menus, sidebars and image sizes with WordPress.
 */
class WordPressThemeFeatureRegistrar implements ThemeFeatureRegistrarInterface
{
    public function registerNavMenus(array $locations): void
    {
        \register_nav_menus($locations);
    }

    public function registerSidebar(array|string $args): void
    {
        // register_sidebar() parses a query string itself; its stub only describes the array form
        \register_sidebar(is_array($args) ? $args : \wp_parse_args($args)); // @phpstan-ignore argument.type (a sidebar is described by the theme's configuration; the stub lists only the documented keys)
    }

    public function addImageSize(int|string $name, mixed $width = 0, mixed $height = 0, mixed $crop = false): void
    {
        \add_image_size((string) $name, max(0, Value::int($width)), max(0, Value::int($height)), $this->cropOf($crop));
    }

    /**
     * The crop WordPress accepts: a flag, or the horizontal and vertical position.
     *
     * @return bool|array{'center'|'left'|'right', 'bottom'|'center'|'top'}
     */
    private function cropOf(mixed $crop): bool|array
    {
        if (! is_array($crop)) {
            return (bool) $crop;
        }

        $x = $crop[0] ?? 'center';
        $y = $crop[1] ?? 'center';

        return [
            match ($x) {
                'left', 'right' => $x,
                default => 'center',
            },
            match ($y) {
                'top', 'bottom' => $y,
                default => 'center',
            },
        ];
    }
}
