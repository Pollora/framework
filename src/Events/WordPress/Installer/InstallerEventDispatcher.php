<?php

declare(strict_types=1);

namespace Pollora\Events\WordPress\Installer;

use Illuminate\Support\Facades\Request;
use Pollora\Events\WordPress\AbstractEventDispatcher;
use Pollora\Events\WordPress\Installer\Plugin\PluginActivated;
use Pollora\Events\WordPress\Installer\Plugin\PluginDeactivated;
use Pollora\Events\WordPress\Installer\Plugin\PluginDeleted;
use Pollora\Events\WordPress\Installer\Plugin\PluginInstalled;
use Pollora\Events\WordPress\Installer\Plugin\PluginUpdated;
use Pollora\Events\WordPress\Installer\Theme\ThemeActivated;
use Pollora\Events\WordPress\Installer\Theme\ThemeDeleted;
use Pollora\Events\WordPress\Installer\Theme\ThemeInstalled;
use Pollora\Events\WordPress\Installer\Theme\ThemeUpdated;
use Pollora\Support\Domain\Value;
use WP_Upgrader;

/**
 * Event dispatcher for WordPress installation-related events.
 *
 * This class handles the dispatching of Laravel events for WordPress installation actions
 * such as plugin/theme installations, activations, deactivations, and WordPress core updates.
 *
 * @author Olivier Gorzalka <olivier@amphibee.fr>
 */
class InstallerEventDispatcher extends AbstractEventDispatcher
{
    /**
     * WordPress actions to listen to.
     *
     * @var array<string>
     */
    protected array $actions = [
        'upgrader_process_complete',
        'activate_plugin',
        'deactivate_plugin',
        'switch_theme',
        'delete_site_transient_update_themes',
        'pre_option_uninstall_plugins',
        'pre_set_site_transient_update_plugins',
        '_core_updated_successfully',
    ];

    /**
     * Handle plugin/theme installation or update completion.
     *
     * @param  WP_Upgrader  $upgrader  Upgrader instance
     * @param  array<string, mixed>  $extra  Extra data about the upgrade
     */
    public function handleUpgraderProcessComplete(WP_Upgrader $upgrader, array $extra): void
    {
        if (! isset($extra['type']) || ! in_array($extra['type'], ['plugin', 'theme'])) {
            return;
        }

        $type = $extra['type'];
        $action = $extra['action'];

        if ($action === 'install') {
            if ($type === 'plugin') {
                $path = $this->destinationName($upgrader);
                if (! $path) {
                    return;
                }

                // destination_name is the plugin folder: the header is in the main file WordPress found in it.
                $mainFile = method_exists($upgrader, 'plugin_info') ? $upgrader->plugin_info() : false;
                if (! is_string($mainFile) || $mainFile === '') {
                    return;
                }

                $data = get_plugin_data(WP_PLUGIN_DIR.'/'.$mainFile);
                $this->dispatch(PluginInstalled::class, [
                    'name' => $data['Name'],
                    'version' => $data['Version'],
                    'slug' => $path,
                ]);
            } else {
                $slug = $this->destinationName($upgrader);
                if (! $slug) {
                    return;
                }

                wp_clean_themes_cache();
                $theme = wp_get_theme($slug);
                $this->dispatch(ThemeInstalled::class, [
                    'name' => $theme->name,
                    'version' => $theme->version,
                    'slug' => $slug,
                ]);
            }
        } elseif ($action === 'update') {
            if ($type === 'plugin') {
                $slugs = array_values(array_filter(Value::stringList(isset($extra['bulk']) && $extra['bulk'] ? ($extra['plugins'] ?? []) : [$extra['plugin'] ?? null])));
                $_plugins = $this->getPlugins();

                foreach ($slugs as $slug) {
                    $plugin_data = get_plugin_data(WP_PLUGIN_DIR.'/'.$slug);
                    $this->dispatch(PluginUpdated::class, [
                        'name' => $plugin_data['Name'],
                        'version' => $plugin_data['Version'],
                        'oldVersion' => $_plugins[$slug]['Version'],
                        'slug' => $slug,
                    ]);
                }
            } else {
                $slugs = array_values(array_filter(Value::stringList(isset($extra['bulk']) && $extra['bulk'] ? ($extra['themes'] ?? []) : [$extra['theme'] ?? null])));

                foreach ($slugs as $slug) {
                    $theme = wp_get_theme($slug);
                    $stylesheet = Value::string($theme['Stylesheet Dir']).'/style.css';
                    $theme_data = get_file_data($stylesheet, ['Version' => 'Version']);

                    $this->dispatch(ThemeUpdated::class, [
                        'name' => $theme['Name'],
                        'version' => $theme_data['Version'],
                        'oldVersion' => $theme['Version'],
                        'slug' => $slug,
                    ]);
                }
            }
        }
    }

    /**
     * Handle plugin activation.
     *
     * @param  string  $slug  Plugin slug
     * @param  bool  $networkWide  Whether the plugin was activated network wide
     */
    public function handleActivatePlugin(string $slug, bool $networkWide): void
    {
        $_plugins = $this->getPlugins();
        $this->dispatch(PluginActivated::class, [
            'name' => $_plugins[$slug]['Name'],
            'slug' => $slug,
            'networkWide' => $networkWide,
        ]);
    }

    /**
     * Handle plugin deactivation.
     *
     * @param  string  $slug  Plugin slug
     * @param  bool  $networkWide  Whether the plugin was deactivated network wide
     */
    public function handleDeactivatePlugin(string $slug, bool $networkWide): void
    {
        $_plugins = $this->getPlugins();
        $this->dispatch(PluginDeactivated::class, [
            'name' => $_plugins[$slug]['Name'],
            'slug' => $slug,
            'networkWide' => $networkWide,
        ]);
    }

    /**
     * Handle theme activation.
     *
     * @param  string  $name  Theme name
     * @param  string  $theme  Theme object
     */
    public function handleSwitchTheme(string $name, string $theme): void
    {
        $this->dispatch(ThemeActivated::class, [
            'name' => $name,
        ]);
    }

    /**
     * Handle theme deletion.
     */
    public function handleDeleteSiteTransientUpdateThemes(): void
    {
        $backtrace = debug_backtrace();
        $deleteThemeCall = null;

        foreach ($backtrace as $call) {
            if ($call['function'] === 'delete_theme') {
                $deleteThemeCall = $call;
                break;
            }
        }

        if (! isset($deleteThemeCall['args'][0])) {
            return;
        }

        $this->dispatch(ThemeDeleted::class, [
            'name' => $deleteThemeCall['args'][0],
        ]);
    }

    /**
     * Handle WordPress core update.
     *
     * @param  string  $newVersion  New WordPress version
     */
    public function handleCoreUpdatedSuccessfully(string $newVersion): void
    {
        global $wp_version, $pagenow;

        $this->dispatch(WordPressUpdated::class, [
            'newVersion' => $newVersion,
            'oldVersion' => $wp_version,
            'autoUpdated' => ($pagenow !== 'update-core.php'),
        ]);
    }

    /**
     * Handle plugin uninstallation.
     */
    public function handlePreOptionUninstallPlugins(): bool
    {
        // Check if we're in a plugin deletion context
        if (
            filter_input(INPUT_GET, 'action') !== 'delete-selected'
            &&
            filter_input(INPUT_POST, 'action2') !== 'delete-selected'
        ) {
            return false;
        }

        // Determine the input type (GET or POST)
        $type = Request::post('action2') !== null ? INPUT_POST : INPUT_GET;

        // Get the plugins that are being deleted
        $plugins = filter_input($type, 'checked', FILTER_UNSAFE_RAW, FILTER_REQUIRE_ARRAY);
        $_plugins = $this->getPlugins();

        $pluginsToDelete = [];

        foreach ((array) $plugins as $plugin) {
            if (is_string($plugin) && isset($_plugins[$plugin])) {
                $pluginsToDelete[$plugin] = $_plugins[$plugin];
            }
        }

        // Store the plugins to delete for later use
        update_option('pollora_plugins_to_delete', $pluginsToDelete);

        return false;
    }

    /**
     * Handle plugin deletion confirmation.
     *
     * @param  mixed  $value  Unused
     * @return mixed
     */
    public function handlePreSetSiteTransientUpdatePlugins(mixed $value)
    {
        $pluginsToDelete = Value::array(get_option('pollora_plugins_to_delete'));
        if (! filter_input(INPUT_POST, 'verify-delete') || ! $pluginsToDelete) {
            return $value;
        }

        foreach ($pluginsToDelete as $plugin => $data) {
            $data = Value::array($data);
            $name = Value::string($data['Name'] ?? '');
            $networkWide = isset($data['Network']) && $data['Network'];

            $this->dispatch(PluginDeleted::class, [
                'name' => $name,
                'slug' => $plugin,
                'networkWide' => $networkWide,
            ]);
        }

        delete_option('pollora_plugins_to_delete');

        return $value;
    }

    /**
     * The folder an install put the plugin or theme in, as the upgrader skin
     * reports it; null when the install did not succeed.
     */
    private function destinationName(WP_Upgrader $upgrader): ?string
    {
        /** @var mixed $result Typed string|bool|WP_Error in the stubs, it is the array install_package() returns after an install */
        $result = $upgrader->skin->result;
        $name = is_array($result) ? ($result['destination_name'] ?? null) : null;

        return is_string($name) && $name !== '' ? $name : null;
    }

    /**
     * Get all WordPress plugins.
     *
     * @return array<string, array<string, string>>
     */
    protected function getPlugins(): array
    {
        if (! function_exists('get_plugins')) {
            require_once ABSPATH.'wp-admin/includes/plugin.php';
        }

        /** @var array<string, array<string, string>> $plugins The headers WordPress reads from each plugin */
        $plugins = get_plugins();

        return $plugins;
    }
}
