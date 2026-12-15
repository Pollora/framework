<?php

declare(strict_types=1);

/**
 * Handles the registration and customization of WordPress navigation menus.
 *
 * This class provides functionality to:
 * - Register theme navigation menus
 * - Customize menu elements (links, items, submenus) through attributes
 * - Apply conditional styling based on menu depth and order
 */

namespace Pollora\Theme\Domain\Models;

use Pollora\Config\Domain\Contracts\ConfigRepositoryInterface;
use Pollora\Hook\Domain\Contract\Action;
use Pollora\Hook\Domain\Contract\Filter;
use Pollora\Services\Translater;
use Pollora\Support\Domain\Value;
use Pollora\Theme\Domain\Contracts\ThemeComponent;
use Pollora\Theme\Domain\Contracts\ThemeFeatureRegistrarInterface;
use Pollora\Theme\Domain\Support\ThemeConfig;
use Psr\Container\ContainerInterface;

/**
 * Class Menus
 */
class Menus implements ThemeComponent
{
    /**
     * Defines the mapping between menu element types and their HTML representations.
     *
     * @var array<string, string>
     */
    protected const ELEMENT_TYPES = [
        'link' => 'a',
        'item' => 'li',
        'submenu' => 'submenu',
    ];

    /**
     * Default HTML attributes applied to menu elements.
     *
     * @var array<string, string>
     */
    protected array $defaultAttributes = [
        'class' => '',
    ];

    protected Action $action;

    protected Filter $filter;

    public function __construct(protected ContainerInterface $app, protected ConfigRepositoryInterface $config)
    {
        $this->action = $this->app->get(Action::class);
        $this->filter = $this->app->get(Filter::class);
    }

    /**
     * Registers all necessary WordPress hooks for menu customization.
     */
    public function register(): void
    {
        $this->action->add('after_setup_theme', $this->registerMenus(...), 20);
        $this->filter->add('nav_menu_link_attributes', $this->handleLinkAttributes(...), 10, 4);
        $this->filter->add('nav_menu_item_attributes', $this->handleItemAttributes(...), 10, 4);
        $this->filter->add('nav_menu_submenu_attributes', $this->handleSubmenuAttributes(...), 10, 3);
    }

    /**
     * Registers navigation menus defined in the theme configuration.
     * Handles translation of menu labels using the Translater service.
     */
    public function registerMenus(): void
    {
        $translater = new Translater(Value::map(ThemeConfig::get('menus', [])), 'menus');
        $menus = Value::stringMap($translater->translate(['*']));

        $this->app->get(ThemeFeatureRegistrarInterface::class)->registerNavMenus($menus);
    }

    /**
     * Customizes attributes for menu link elements.
     *
     * @param  array<string, mixed>  $attributes  Current link attributes
     * @param  \WP_Post  $item  Menu item object
     * @param  object  $args  Menu arguments object
     * @param  int  $depth  Current menu item depth
     * @return array<string, mixed> Modified attributes
     */
    public function handleLinkAttributes(array $attributes, $item, object $args, int $depth): array
    {
        return $this->processElementAttributes(
            self::ELEMENT_TYPES['link'],
            $attributes,
            $args,
            $depth,
            $item->menu_order
        );
    }

    /**
     * Customizes attributes for menu list item elements.
     *
     * @param  array<string, mixed>  $attributes  Current item attributes
     * @param  \WP_Post  $item  Menu item object
     * @param  object  $args  Menu arguments object
     * @param  int  $depth  Current menu item depth
     * @return array<string, mixed> Modified attributes
     */
    public function handleItemAttributes(array $attributes, $item, object $args, int $depth): array
    {
        return $this->processElementAttributes(
            self::ELEMENT_TYPES['item'],
            $attributes,
            $args,
            $depth,
            $item->menu_order
        );
    }

    /**
     * Customizes attributes for submenu container elements.
     *
     * @param  array<string, mixed>  $attributes  Current submenu attributes
     * @param  object  $args  Menu arguments object
     * @param  int  $depth  Current menu depth
     * @return array<string, mixed> Modified attributes
     */
    public function handleSubmenuAttributes(array $attributes, object $args, int $depth): array
    {
        return $this->processElementAttributes(
            self::ELEMENT_TYPES['submenu'],
            $attributes,
            $args,
            $depth
        );
    }

    /**
     * Processes and modifies attributes for any menu element based on configuration rules.
     *
     * @param  string  $elementType  Type of menu element (link, item, or submenu)
     * @param  array<string, mixed>  $attributes  Current element attributes
     * @param  object  $args  Menu arguments object
     * @param  int  $depth  Current depth in menu hierarchy
     * @param  int  $order  Menu item order (-1 for submenus)
     * @return array<string, mixed> Modified attributes
     */
    protected function processElementAttributes(
        string $elementType,
        array $attributes,
        object $args,
        int $depth,
        int $order = -1
    ): array {
        $attributes = Value::map(array_merge($this->defaultAttributes, $attributes));

        // Get element configuration from args
        $config = $this->getElementConfig($elementType, $args);

        if ($config !== null && $config !== []) {
            // Process each configuration rule
            foreach ($config as $rule) {
                $rule = Value::array($rule);

                if ($this->shouldApplyRule($rule, $depth, $order)) {
                    $attributes = Value::map($this->applyRule($attributes, $rule));
                }
            }
        }

        return Value::map($attributes);
    }

    /**
     * Retrieves element-specific configuration from menu arguments.
     *
     * @param  string  $elementType  Type of menu element
     * @param  object  $args  Menu arguments object
     * @return array<string, mixed>|null Configuration array or null if not found
     */
    protected function getElementConfig(string $elementType, object $args): ?array
    {
        $elementTypes = array_flip(self::ELEMENT_TYPES);
        if (! isset($elementTypes[$elementType])) {
            return null;
        }

        $configKey = $elementTypes[$elementType].'_config';

        return property_exists($args, $configKey) ? Value::map((array) $args->{$configKey}) : null;
    }

    /**
     * Determines if a configuration rule should be applied based on depth and order criteria.
     *
     * @param  array<mixed>  $rule  Configuration rule to evaluate
     * @param  int  $depth  Current depth in menu hierarchy
     * @param  int  $order  Menu item order
     * @return bool True if rule should be applied
     */
    protected function shouldApplyRule(array $rule, int $depth, int $order): bool
    {
        // Check if depth matches
        if (! isset($rule['depth']) || $rule['depth'] !== $depth) {
            return false;
        }

        // If eq is specified, check if order matches
        if (isset($rule['eq']) && $order !== -1 && $rule['eq'] !== $order) {
            return false;
        }

        return true;
    }

    /**
     * Applies a configuration rule to modify element attributes.
     *
     * @param  array<string, mixed>  $attributes  Current element attributes
     * @param  array<mixed>  $rule  Configuration rule to apply
     * @return array<mixed> Modified attributes
     */
    protected function applyRule(array $attributes, array $rule): array
    {
        // Handle classes
        if (isset($rule['class'])) {
            $newClasses = is_array($rule['class']) ? $rule['class'] : explode(' ', Value::string($rule['class']));
            $currentClasses = isset($attributes['class']) ? explode(' ', Value::string($attributes['class'])) : [];
            $attributes['class'] = implode(' ', array_filter(array_map(Value::string(...), array_merge($currentClasses, $newClasses)), static fn (string $class): bool => $class !== ''));
        }

        // Handle other attributes
        if (isset($rule['attrs'])) {
            return array_merge($attributes, Value::array($rule['attrs']));
        }

        return $attributes;
    }
}
