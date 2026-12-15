<?php

declare(strict_types=1);

namespace Pollora\Theme\Infrastructure\Services;

use Illuminate\Container\Container;
use Pollora\Support\Domain\Value;
use Pollora\Theme\Domain\Contracts\ThemeModuleInterface;
use Pollora\Theme\Domain\Exceptions\ThemeException;
use Pollora\Theme\Domain\Models\ThemeModule;
use Pollora\Theme\Infrastructure\Models\LaravelThemeModule;

class WordPressThemeParser
{
    public function __construct(
        private readonly ?Container $container = null
    ) {}

    /**
     * Parse WordPress theme headers from style.css file.
     *
     * @return array<string, mixed>
     */
    public function parseThemeHeaders(string $styleCssPath): array
    {
        if (! file_exists($styleCssPath)) {
            throw ThemeException::missingRequiredFiles(basename(dirname($styleCssPath)), ['style.css']);
        }

        $contents = file_get_contents($styleCssPath);

        if ($contents === false) {
            return [];
        }

        // Extract theme headers from the CSS comment block
        if (preg_match('/\/\*[\s\S]*?\*\//m', $contents, $matches)) {
            $headerBlock = $matches[0];

            return Value::map($this->parseHeaderBlock($headerBlock));
        }

        return [];
    }

    /**
     * Create a ThemeModule from a directory path.
     */
    public function createThemeFromDirectory(string $name, string $path): ThemeModuleInterface
    {
        $styleCssPath = $path.'/style.css';
        $headers = $this->parseThemeHeaders($styleCssPath);

        // Create Laravel-enhanced theme module if container is available
        if ($this->container instanceof Container) {
            $theme = new LaravelThemeModule($name, $path, $this->container);
        } else {
            $theme = new ThemeModule($name, $path);
        }

        $theme->setHeaders($headers);

        // With the new self-registration system, themes are enabled when they register themselves
        // This method is now primarily used for parsing theme metadata
        $theme->setEnabled(false); // Will be set to true when theme registers itself

        return $theme;
    }

    /**
     * Get theme information similar to WordPress wp_get_theme().
     *
     * @return array<string, mixed>
     */
    public function getThemeInfo(string $themePath): array
    {
        $styleCssPath = $themePath.'/style.css';
        $headers = $this->parseThemeHeaders($styleCssPath);

        return [
            'Name' => $headers['Theme Name'] ?? basename($themePath),
            'Description' => $headers['Description'] ?? '',
            'Author' => $headers['Author'] ?? '',
            'Version' => $headers['Version'] ?? '1.0.0',
            'ThemeURI' => $headers['Theme URI'] ?? null,
            'AuthorURI' => $headers['Author URI'] ?? null,
            'Template' => $headers['Template'] ?? null,
            'Status' => $headers['Status'] ?? '',
            'Tags' => $headers['Tags'] ?? '',
            'TextDomain' => $headers['Text Domain'] ?? basename($themePath),
            'DomainPath' => $headers['Domain Path'] ?? '/languages',
        ];
    }

    /**
     * Parse header block from CSS comment.
     *
     * @return array<mixed>
     */
    protected function parseHeaderBlock(string $headerBlock): array
    {
        $headers = [];

        // Remove comment markers
        $content = preg_replace('/^\/\*\s*|\s*\*\/$/', '', $headerBlock);
        $content = preg_replace('/^\s*\*\s?/m', '', (string) $content);

        // Split into lines and parse each header
        $lines = explode("\n", (string) $content);

        foreach ($lines as $line) {
            $line = trim($line);
            if ($line === '') {
                continue;
            }

            if ($line === '0') {
                continue;
            }

            if (str_contains($line, ':')) {
                [$key, $value] = explode(':', $line, 2);
                $headers[trim($key)] = trim($value);
            }
        }

        return $headers;
    }

    /**
     * Check if theme is a child theme.
     *
     * @param  array<string, mixed>  $headers
     */
    public function isChildTheme(array $headers): bool
    {
        return ! empty($headers['Template']);
    }

    /**
     * Get parent theme name for child themes.
     *
     * @param  array<string, mixed>  $headers
     */
    public function getParentTheme(array $headers): ?string
    {
        return Value::nullableString($headers['Template'] ?? null);
    }

    /**
     * Normalize theme headers to standardized format.
     *
     * @param  array<string, mixed>  $headers
     * @return array<string, mixed>
     */
    public function normalizeHeaders(array $headers): array
    {
        $normalized = [];

        // Mapping of possible header names to standardized names
        $headerMap = [
            'Theme Name' => 'Name',
            'theme name' => 'Name',
            'name' => 'Name',
            'Description' => 'Description',
            'description' => 'Description',
            'Author' => 'Author',
            'author' => 'Author',
            'Version' => 'Version',
            'version' => 'Version',
            'Theme URI' => 'ThemeURI',
            'theme uri' => 'ThemeURI',
            'Author URI' => 'AuthorURI',
            'author uri' => 'AuthorURI',
            'Template' => 'Template',
            'template' => 'Template',
            'Text Domain' => 'TextDomain',
            'text domain' => 'TextDomain',
            'Domain Path' => 'DomainPath',
            'domain path' => 'DomainPath',
        ];

        foreach ($headers as $key => $value) {
            $normalizedKey = $headerMap[$key] ?? $key;
            $normalized[$normalizedKey] = $value;
        }

        return $normalized;
    }
}
