<?php

declare(strict_types=1);

namespace Pollora\Plugin\Domain\Contracts;

/**
 * Reads the headers of a plugin main file.
 */
interface PluginParserInterface
{
    /**
     * The headers of a plugin main file.
     *
     * @return array<string, mixed>
     */
    public function parsePluginHeaders(string $pluginFile): array;

    /**
     * Whether a file declares a plugin.
     */
    public function hasValidPluginHeaders(string $pluginFile): bool;
}
