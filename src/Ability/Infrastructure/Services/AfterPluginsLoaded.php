<?php

declare(strict_types=1);

namespace Pollora\Ability\Infrastructure\Services;

/**
 * Holds work back until WordPress has loaded the plugins.
 *
 * `pollora/abilities` chooses the newest of the copies bundled on a site on
 * `plugins_loaded`: a class of it loaded before then pins the project's copy.
 *
 * @internal
 */
final readonly class AfterPluginsLoaded
{
    /**
     * @param  string  $hookApi  A function that says the hook API of WordPress is loaded, and can be hooked on:
     *                           an internal one of `wp-includes/plugin.php`, which no stand-in declares.
     */
    public function __construct(private string $hookApi = '_wp_filter_build_unique_id') {}

    /**
     * Hook the work after the choice of the package, when the plugins are still to come.
     *
     * @return bool Whether the work was held back; false means the caller does it now
     *              (the plugins are loaded, or there is no WordPress at all).
     */
    public function __invoke(\Closure $work): bool
    {
        if (! function_exists($this->hookApi) || ! function_exists('did_action') || \did_action('plugins_loaded') > 0) {
            return false;
        }

        \add_action('plugins_loaded', $work, PHP_INT_MIN + 1, 0);

        return true;
    }
}
