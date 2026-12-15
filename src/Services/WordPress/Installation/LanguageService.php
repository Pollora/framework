<?php

declare(strict_types=1);

namespace Pollora\Services\WordPress\Installation;

use Pollora\Services\WordPress\Installation\Exceptions\LanguageApiException;
use Pollora\Support\Domain\Value;

use function Laravel\Prompts\error;
use function Laravel\Prompts\search;
use function Laravel\Prompts\spin;

/**
 * Service for managing WordPress language selection and installation.
 *
 * This service handles fetching available WordPress translations from the official API
 * and provides an interactive language selection interface.
 */
class LanguageService
{
    /**
     * WordPress translations API endpoint.
     */
    private const string API_URL = 'https://api.wordpress.org/translations/core/1.0/';

    /**
     * Default fallback languages if API fails.
     *
     * @var array<string, string>
     */
    private const array FALLBACK_LANGUAGES = [
        'en_US' => 'English (United States)',
        'fr_FR' => 'French (France)',
        'es_ES' => 'Spanish (Spain) - Español',
        'de_DE' => 'German - Deutsch',
        'it_IT' => 'Italian - Italiano',
        'pt_BR' => 'Portuguese (Brazil) - Português',
        'ru_RU' => 'Russian - Русский',
        'ja_JP' => 'Japanese - 日本語',
        'zh_CN' => 'Chinese (China) - 简体中文',
    ];

    /**
     * Prompt user to select a WordPress language.
     *
     * Provides an interactive search interface for selecting the site language,
     * with fallback to default languages if API is unavailable.
     *
     * @return string The selected language code (e.g., 'en_US', 'fr_FR')
     *
     * @throws \RuntimeException If language fetch fails and no fallback is available
     */
    public function promptForLanguage(): string
    {
        $languages = $this->getAvailableLanguages();

        // search() gives back the option key, which PHP turns into an int when it looks like one
        return (string) search(
            label: 'Select site language (type to search)',
            options: function (string $value) use ($languages) {
                if ($value === '' || $value === '0') {
                    return $languages;
                }

                // Search in both language codes and names
                return collect($languages)
                    ->filter(function ($name, $code) use ($value): bool {
                        $searchValue = strtolower($value);

                        return str_contains(strtolower($code), $searchValue) ||
                            str_contains(strtolower($name), $searchValue);
                    })
                    ->all();
            },
            placeholder: 'Start typing language name...',
            scroll: 5,
            hint: 'Search by language name or code (e.g., "french" or "fr")'
        );
    }

    /**
     * Fetch available WordPress languages from API.
     *
     * @return array<string, string> Associative array of language codes and names
     *
     * @throws LanguageApiException If API request fails
     */
    private function getAvailableLanguages(): array
    {
        try {
            $response = spin(
                callback: fn (): string|false => file_get_contents(self::API_URL),
                message: 'Fetching available languages...'
            );

            if ($response === false) {
                throw LanguageApiException::unreachable();
            }

            return $this->parseLanguagesResponse($response);
        } catch (\Throwable) {
            error('Could not fetch languages. Using default options.');

            return self::FALLBACK_LANGUAGES;
        }
    }

    /**
     * Parse the WordPress translations API response.
     *
     * @param  string  $response  Raw JSON response from WordPress API
     * @return array<string, string> Formatted array of language codes and names
     *
     * @throws LanguageApiException If response parsing fails
     */
    private function parseLanguagesResponse(string $response): array
    {
        $data = Value::array(json_decode($response, true));
        if (json_last_error() !== JSON_ERROR_NONE) {
            throw LanguageApiException::invalidResponse();
        }

        if (! isset($data['translations'])) {
            return self::FALLBACK_LANGUAGES;
        }

        $languages = ['en_US' => 'English (United States)'];

        foreach (Value::array($data['translations']) as $translation) {
            $translation = Value::array($translation);
            $languages[Value::string($translation['language'] ?? '')] = sprintf(
                '%s - %s',
                Value::string($translation['english_name'] ?? ''),
                Value::string($translation['native_name'] ?? '')
            );
        }

        return $languages;
    }
}
