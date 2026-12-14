<?php

declare(strict_types=1);

namespace Pollora\Support;

use Illuminate\Support\Collection;
use WP_Post;

/**
 * Iterator for WordPress menu items with recursive navigation support.
 *
 * This class provides an interface for iterating over WordPress menu items,
 * supporting nested menu structures and hierarchical navigation.
 */
final class RecursiveMenuIterator extends AbstractRecursiveIterator
{
    /**
     * Menu items, which are WordPress posts.
     *
     * @var Collection<array-key, WP_Post>
     */
    protected Collection $items;

    /**
     * Create a new RecursiveMenuIterator instance.
     *
     * @param  string|Collection<array-key, WP_Post>  $menu  Menu name or collection of menu items
     */
    public function __construct(string|Collection $menu)
    {
        $this->items = $this->initializeItems($menu);
    }

    /**
     * Initialize menu items from string name or collection.
     *
     * @param  string|Collection<array-key, WP_Post>  $menu  Menu name or collection
     * @return Collection<array-key, WP_Post> Collection of menu items
     */
    private function initializeItems(string|Collection $menu): Collection
    {
        if (is_string($menu) && function_exists('wp_get_nav_menu_object')) {
            return $this->getWordPressMenuItems($menu);
        }

        return $menu instanceof Collection ? $menu : collect([]);
    }

    /**
     * Get WordPress menu items by menu name.
     *
     * @param  string  $menuName  Name of the menu in WordPress
     * @return Collection<array-key, WP_Post> Collection of menu items
     */
    private function getWordPressMenuItems(string $menuName): Collection
    {
        $navLocations = get_nav_menu_locations();

        if (! isset($navLocations[$menuName])) {
            return collect([]);
        }

        $menu = wp_get_nav_menu_object($navLocations[$menuName]);

        if ($menu === false) {
            return collect([]);
        }

        $items = collect(wp_get_nav_menu_items($menu) ?: [])->keyBy('ID');

        $this->buildMenuTree($items);

        return $items->filter(fn ($item): bool => $item->menu_item_parent == 0)->values();
    }

    /**
     * Build menu tree by assigning children to parent items.
     *
     * @param  Collection<array-key, object>  $items  Collection of menu items (WP_Post objects)
     */
    private function buildMenuTree(Collection $items): void
    {
        // This is what sets the dynamic `children` property on each item
        $items->each(function (object $item) use ($items): void {
            $item->children = $items->where('menu_item_parent', $item->ID)->values(); // @phpstan-ignore property.notFound, property.notFound (menu items are WP_Post objects set up by wp_setup_nav_menu_item(), which WordPress gives dynamic properties)
        });
    }

    /**
     * Get the current menu item.
     *
     * @return WP_Post Current menu item
     */
    public function current(): WP_Post
    {
        return $this->items[$this->current];
    }

    /**
     * Check if current menu item has children.
     *
     * @return bool True if current item has child menu items
     */
    public function hasChildren(): bool
    {
        return ! $this->currentChildren()->isEmpty();
    }

    /**
     * Get iterator for child menu items.
     *
     * @return self Iterator for child items
     */
    public function getChildren(): self
    {
        return new self($this->currentChildren());
    }

    /**
     * The child items buildMenuTree() attached to the current item, none
     * when it attached nothing (an item of a collection given as it is).
     *
     * @return Collection<array-key, WP_Post>
     */
    private function currentChildren(): Collection
    {
        $item = $this->current();

        return property_exists($item, 'children') && $item->children instanceof Collection ? $item->children : collect([]);
    }
}
