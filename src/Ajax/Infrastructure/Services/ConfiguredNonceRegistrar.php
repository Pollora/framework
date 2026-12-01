<?php

declare(strict_types=1);

namespace Pollora\Ajax\Infrastructure\Services;

use Pollora\Ajax\Adapter\Out\WordPress\WordPressAjaxActionRegistrar;
use Pollora\Ajax\Domain\Model\AjaxAction;

/**
 * The AJAX registrar of the framework: whether an action that did not choose verifies a nonce is a setting of the
 * project, `pollora.ajax.nonce_by_default`, off unless set.
 *
 * `pollora/ajax` 2.0 verifies by default, which would refuse the requests of an existing site at its next update. The
 * setting answers the package's `pollora/ajax/nonce_by_default` filter at priority 1, so a callback the project adds
 * at a later priority keeps the last word. It never changes an action that calls `requireNonce()` or `withoutNonce()`.
 *
 * The filter is added with the first action, not when the provider registers: WordPress is not loaded yet then.
 *
 * @internal
 */
final class ConfiguredNonceRegistrar extends WordPressAjaxActionRegistrar
{
    private bool $answering = false;

    public function register(AjaxAction $action): void
    {
        if (! $this->answering) {
            add_filter(
                'pollora/ajax/nonce_by_default',
                static fn (): bool => filter_var(config('pollora.ajax.nonce_by_default', false), FILTER_VALIDATE_BOOLEAN),
                1,
            );

            $this->answering = true;
        }

        parent::register($action);
    }
}
