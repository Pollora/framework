<?php

declare(strict_types=1);

namespace Pollora\Asset\Infrastructure\Services;

use Illuminate\Foundation\Vite;
use Pollora\Support\Domain\Value;

/**
 * Reads the asset URLs of entry points from the manifest of a Vite instance.
 *
 * It extends Laravel's Vite only to reach the protected manifest() and
 * assetPath() of any Vite instance: it is never instantiated.
 *
 * @internal
 */
final class ViteManifestReader extends Vite
{
    /**
     * The JavaScript and CSS URLs of $entrypoints, read from the manifest of
     * the build directory of $vite.
     *
     * @param  array<array-key, string>  $entrypoints  Entry points as the manifest names them
     * @return array<string, array<array-key, string>> URLs grouped under `js` and `css`
     */
    public static function assetUrls(Vite $vite, array $entrypoints): array
    {
        $buildDirectory = $vite->buildDirectory;
        $manifest = $vite->manifest($buildDirectory);

        $scripts = [];
        $styles = [];

        foreach ($entrypoints as $entrypoint) {
            // An entry point the manifest does not describe with a file is left out
            $chunk = Value::array($manifest[$entrypoint] ?? null);
            $file = Value::string($chunk['file'] ?? null);

            if ($file === '') {
                continue;
            }

            $filePath = $vite->assetPath(sprintf('%s/%s', $buildDirectory, $file));

            // Determine file type based on extension
            if (pathinfo($file, PATHINFO_EXTENSION) === 'css') {
                $styles[] = $filePath;
            } else {
                $scripts[] = $filePath;
            }

            // Add additional CSS files
            foreach (Value::stringList($chunk['css'] ?? null) as $css) {
                $styles[] = $vite->assetPath(sprintf('%s/%s', $buildDirectory, $css));
            }
        }

        return ['js' => array_unique($scripts), 'css' => array_unique($styles)];
    }
}
