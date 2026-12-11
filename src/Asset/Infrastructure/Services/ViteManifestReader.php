<?php

declare(strict_types=1);

namespace Pollora\Asset\Infrastructure\Services;

use Illuminate\Foundation\Vite;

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

        $assets = collect($entrypoints)
            ->map(fn ($entrypoint) => $manifest[$entrypoint] ?? null)
            ->filter()
            ->reduce(function (array $assets, array $chunk) use ($vite, $buildDirectory): array {
                $file = $chunk['file'];
                $filePath = $vite->assetPath(sprintf('%s/%s', $buildDirectory, $file));

                // Determine file type based on extension
                if (pathinfo($file, PATHINFO_EXTENSION) === 'css') {
                    $assets['css'][] = $filePath;
                } else {
                    $assets['js'][] = $filePath;
                }

                // Add additional CSS files
                foreach ($chunk['css'] ?? [] as $css) {
                    $assets['css'][] = $vite->assetPath(sprintf('%s/%s', $buildDirectory, $css));
                }

                return $assets;
            }, ['js' => [], 'css' => []]);

        return collect($assets)->map(fn ($paths): array => array_unique($paths))->all();
    }
}
