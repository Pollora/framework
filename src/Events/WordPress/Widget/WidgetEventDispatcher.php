<?php

declare(strict_types=1);

namespace Pollora\Events\WordPress\Widget;

use Pollora\Events\WordPress\AbstractEventDispatcher;
use Pollora\Support\Domain\Value;

/**
 * Event dispatcher for WordPress widget-related events.
 *
 * This class handles the dispatching of Laravel events for WordPress widget actions
 * such as adding, removing, moving, updating, and reordering widgets.
 *
 * @author Olivier Gorzalka <olivier@amphibee.fr>
 */
class WidgetEventDispatcher extends AbstractEventDispatcher
{
    /**
     * WordPress actions to listen to.
     *
     * @var array<string>
     */
    protected array $actions = [
        'update_option_sidebars_widgets',
        'updated_option',
    ];

    /**
     * Handle changes to the sidebars_widgets option.
     *
     * @param  array<string, mixed>  $oldWidgets  Previous widget configuration
     * @param  array<string, mixed>  $newWidgets  New widget configuration
     */
    public function handleUpdateOptionSidebarsWidgets(array $oldWidgets, array $newWidgets): void
    {
        // Skip if we're switching themes
        if (did_action('after_switch_theme')) {
            return;
        }

        $this->handleWidgetChanges($oldWidgets, $newWidgets);
    }

    /**
     * Handle widget option updates.
     *
     * @param  string  $optionName  Name of the updated option
     * @param  mixed  $oldValue  Previous option value
     * @param  mixed  $newValue  New option value
     */
    public function handleUpdatedOption(string $optionName, mixed $oldValue, mixed $newValue): void
    {
        // Only process widget options
        if (! str_starts_with($optionName, 'widget_')) {
            return;
        }

        $widgetBase = substr($optionName, 7); // Remove 'widget_' prefix
        $this->handleWidgetInstanceUpdates($widgetBase, $oldValue, $newValue);
    }

    /**
     * Process changes in widget configurations.
     *
     * @param  array<string, mixed>  $oldWidgets  Previous widget configuration
     * @param  array<string, mixed>  $newWidgets  New widget configuration
     */
    protected function handleWidgetChanges(array $oldWidgets, array $newWidgets): void
    {
        foreach ($newWidgets as $sidebarId => $newSidebarWidgets) {
            if (! is_array($newSidebarWidgets)) {
                continue;
            }

            $newSidebarWidgets = Value::stringList($newSidebarWidgets);
            $oldSidebarWidgets = Value::stringList($oldWidgets[$sidebarId] ?? []);

            // Handle widget reordering: same widgets, different order
            if ($this->isReordered($oldSidebarWidgets, $newSidebarWidgets)) {
                $this->dispatch(WidgetReordered::class, [$sidebarId, $oldSidebarWidgets, $newSidebarWidgets]);

                continue;
            }

            // Handle added widgets
            $addedWidgets = array_diff($newSidebarWidgets, $oldSidebarWidgets);
            foreach ($addedWidgets as $widgetId) {
                $this->dispatch(WidgetAdded::class, [
                    $widgetId,
                    $this->getWidgetName($widgetId),
                    $this->getWidgetTitle($widgetId),
                    $sidebarId,
                ]);
            }

            // Handle removed widgets
            $removedWidgets = array_diff($oldSidebarWidgets, $newSidebarWidgets);
            foreach ($removedWidgets as $widgetId) {
                $this->dispatch(WidgetRemoved::class, [
                    $widgetId,
                    $this->getWidgetName($widgetId),
                    $this->getWidgetTitle($widgetId),
                    $sidebarId,
                ]);
            }
        }

        // Handle moved widgets
        $this->handleMovedWidgets($oldWidgets, $newWidgets);
    }

    /**
     * Whether both lists hold the same widgets (duplicates included) in a different order.
     *
     * @param  array<array-key, string>  $oldWidgets  Previous widget IDs of a sidebar
     * @param  array<array-key, string>  $newWidgets  New widget IDs of a sidebar
     */
    protected function isReordered(array $oldWidgets, array $newWidgets): bool
    {
        $oldWidgets = array_values($oldWidgets);
        $newWidgets = array_values($newWidgets);

        if ($oldWidgets === $newWidgets) {
            return false;
        }

        sort($oldWidgets);
        sort($newWidgets);

        return $oldWidgets === $newWidgets;
    }

    /**
     * Process widget instance updates.
     *
     * @param  string  $widgetBase  Widget base ID
     * @param  mixed  $oldValue  Previous widget settings
     * @param  mixed  $newValue  New widget settings
     */
    protected function handleWidgetInstanceUpdates(string $widgetBase, mixed $oldValue, mixed $newValue): void
    {
        if (! is_array($oldValue) || ! is_array($newValue)) {
            return;
        }

        foreach ($newValue as $instanceId => $instance) {
            if (! isset($oldValue[$instanceId])) {
                continue;
            }

            $widgetId = $widgetBase.'-'.$instanceId;
            $this->dispatch(WidgetUpdated::class, [
                $widgetId,
                $oldValue[$instanceId],
                $instance,
                $this->getWidgetName($widgetId),
                $this->getWidgetTitle($widgetId),
                $this->getWidgetSidebarId($widgetId),
            ]);
        }
    }

    /**
     * Handle widgets that have been moved between sidebars.
     *
     * @param  array<string, mixed>  $oldWidgets  Previous widget configuration
     * @param  array<string, mixed>  $newWidgets  New widget configuration
     */
    protected function handleMovedWidgets(array $oldWidgets, array $newWidgets): void
    {
        $oldLocations = $this->getWidgetLocations($oldWidgets);
        $newLocations = $this->getWidgetLocations($newWidgets);

        foreach ($newLocations as $widgetId => $newSidebarId) {
            if (isset($oldLocations[$widgetId]) && $oldLocations[$widgetId] !== $newSidebarId) {
                $this->dispatch(WidgetMoved::class, [
                    $widgetId,
                    $oldLocations[$widgetId],
                    $newSidebarId,
                    $this->getWidgetName($widgetId),
                    $this->getWidgetTitle($widgetId),
                ]);
            }
        }
    }

    /**
     * Get a mapping of widget IDs to their sidebar locations.
     *
     * @param  array<string, mixed>  $widgets  Widget configuration
     * @return array<string, string> Map of widget IDs to sidebar IDs
     */
    protected function getWidgetLocations(array $widgets): array
    {
        $locations = [];
        foreach ($widgets as $sidebarId => $sidebarWidgets) {
            if (! is_array($sidebarWidgets)) {
                continue;
            }

            foreach (Value::stringList($sidebarWidgets) as $widgetId) {
                $locations[$widgetId] = $sidebarId;
            }
        }

        return $locations;
    }

    /**
     * Get the name/type of a widget.
     *
     * @param  string  $widgetId  Widget ID
     * @return string|null Widget name or null if not found
     */
    protected function getWidgetName(string $widgetId): ?string
    {
        global $wp_widget_factory;

        if (preg_match('/^(.+)-(\d+)$/', $widgetId, $matches) !== 1) {
            return null;
        }

        $widgetBase = $matches[1];
        $widgets = is_object($wp_widget_factory) ? ($wp_widget_factory->widgets ?? null) : null;

        foreach (Value::array($widgets) as $widget) {
            if (is_object($widget) && ($widget->id_base ?? null) === $widgetBase) {
                return Value::nullableString($widget->name ?? null);
            }
        }

        return null;
    }

    /**
     * Get the title of a widget instance.
     *
     * @param  string  $widgetId  Widget ID
     * @return string|null Widget title or null if not found
     */
    protected function getWidgetTitle(string $widgetId): ?string
    {
        if (preg_match('/^(.+)-(\d+)$/', $widgetId, $matches) !== 1) {
            return null;
        }

        $widgetBase = $matches[1];
        $instanceId = (int) $matches[2];
        $instances = get_option('widget_'.$widgetBase);

        $instance = Value::array($instances)[$instanceId] ?? null;

        return is_array($instance) ? Value::nullableString($instance['title'] ?? null) : null;
    }

    /**
     * Get the sidebar ID containing a widget.
     *
     * @param  string  $widgetId  Widget ID
     * @return string|null Sidebar ID or null if not found
     */
    protected function getWidgetSidebarId(string $widgetId): ?string
    {
        $sidebars = wp_get_sidebars_widgets();
        foreach ($sidebars as $sidebarId => $widgets) {
            if (is_array($widgets) && in_array($widgetId, $widgets)) {
                return $sidebarId;
            }
        }

        return null;
    }
}
