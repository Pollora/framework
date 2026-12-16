<?php

declare(strict_types=1);

namespace Pollora\PostType\Infrastructure\Adapters;

use Pollora\PostType\Domain\Contracts\PostTypeRegistryInterface;
use Pollora\Support\Domain\Value;

/**
 * WordPress implementation of the PostTypeRegistry interface.
 */
class WordPressPostTypeRegistry implements PostTypeRegistryInterface
{
    /**
     * Register a post type with WordPress.
     *
     * @param  object  $postType  The post type to register
     * @return bool True if registration was successful
     */
    public function register(object $postType): bool
    {
        if (! function_exists('\register_post_type')) {
            return false;
        }

        $args = $this->preparePostTypeArgs($postType);
        $slug = Value::string(method_exists($postType, 'getSlug') ? $postType->getSlug() : '');

        if (empty($slug)) {
            return false;
        }

        $result = \register_post_type(
            $slug, // @phpstan-ignore argument.type (the key of a post type comes from the project; WordPress checks it itself)
            $args // @phpstan-ignore argument.type (the arguments are free-form project configuration; the stub lists only the documented keys)
        );

        return ! \is_wp_error($result);
    }

    /**
     * Check if a post type exists in WordPress.
     *
     * @param  string  $slug  The post type slug to check
     * @return bool True if the post type exists
     */
    public function exists(string $slug): bool
    {
        if (function_exists('\post_type_exists')) {
            return \post_type_exists($slug);
        }

        return false;
    }

    /**
     * Get all registered post types from WordPress.
     *
     * @return array<string, mixed> The registered post types
     */
    public function getAll(): array
    {
        if (function_exists('\get_post_types')) {
            return \get_post_types(['_builtin' => false], 'objects');
        }

        return [];
    }

    /**
     * Prepare post type arguments for WordPress registration.
     *
     * @param  object  $postType  The post type object
     * @return array<string, mixed> The prepared arguments
     */
    private function preparePostTypeArgs(object $postType): array
    {
        // Use the methods if they exist
        $args = Value::map(method_exists($postType, 'getArgs') ? $postType->getArgs() : []);

        // Add labels if not explicitly provided
        if (! isset($args['labels'])) {
            $singular = method_exists($postType, 'getSingularName') ? $postType->getSingularName() : '';
            $plural = method_exists($postType, 'getPluralName') ? $postType->getPluralName() : '';

            $args['labels'] = $this->generateLabels(
                Value::string($singular),
                Value::string($plural)
            );
        }

        return $args;
    }

    /**
     * Generate labels for the post type.
     *
     * @param  string  $singular  The singular name
     * @param  string  $plural  The plural name
     * @return array<string, string> The generated labels
     */
    private function generateLabels(string $singular, string $plural): array
    {
        return [
            'name' => $plural,
            'singular_name' => $singular,
            'menu_name' => $plural,
            /* translators: %s: post type general name (plural) */
            'all_items' => sprintf(__('All %s', 'pollora'), $plural),
            'add_new' => __('Add New', 'pollora'),
            /* translators: %s: post type singular name */
            'add_new_item' => sprintf(__('Add New %s', 'pollora'), $singular),
            /* translators: %s: post type singular name */
            'edit_item' => sprintf(__('Edit %s', 'pollora'), $singular),
            /* translators: %s: post type singular name */
            'new_item' => sprintf(__('New %s', 'pollora'), $singular),
            /* translators: %s: post type singular name */
            'view_item' => sprintf(__('View %s', 'pollora'), $singular),
            /* translators: %s: post type general name (plural) */
            'search_items' => sprintf(__('Search %s', 'pollora'), $plural),
            /* translators: %s: post type general name (plural) */
            'not_found' => sprintf(__('No %s found', 'pollora'), $plural),
            /* translators: %s: post type general name (plural) */
            'not_found_in_trash' => sprintf(__('No %s found in trash', 'pollora'), $plural),
            /* translators: %s: post type singular name */
            'parent_item_colon' => sprintf(__('Parent %s:', 'pollora'), $singular),
        ];
    }
}
