<?php

declare(strict_types=1);

namespace Pollora\Theme\Domain\Models;

use Pollora\Config\Domain\Contracts\ConfigRepositoryInterface;
use Pollora\Hook\Domain\Contract\Action;
use Pollora\Support\Domain\Value;
use Pollora\Theme\Domain\Contracts\ThemeComponent;
use Pollora\Theme\Domain\Support\ThemeConfig;
use Psr\Container\ContainerInterface;

/**
 * Class Templates
 *
 * This class is responsible for registering theme templates and retrieving page templates for a specific post type.
 */
class Templates implements ThemeComponent
{
    protected Action $action;

    public function __construct(protected ContainerInterface $app, protected ConfigRepositoryInterface $config)
    {
        $this->action = $this->app->get(Action::class);
    }

    public function register(): void
    {
        $this->action->add('theme_page_templates', $this->registerTemplates(...), 10, 3);
    }

    /**
     * Register all of the site's theme templates.
     *
     * @param  array<string, string>  $pageTemplates  Template names by template file, from the theme_page_templates filter
     * @param  \WP_Theme  $wp_themes  The theme the templates belong to
     * @param  \WP_Post|null  $post  The post being edited, if any
     * @return array<string, string> An associative array of page templates, where the keys are the template slugs
     */
    public function registerTemplates($pageTemplates, $wp_themes, $post): array
    {
        if (! $post) {
            return $pageTemplates;
        }

        $themePageTemplates = $this->getThemePageTemplates($post->post_type);

        return array_merge($pageTemplates, $themePageTemplates);
    }

    /**
     * Retrieves the page templates available for a specific post type.
     *
     * @param  string  $postType  The post type for which to retrieve the page templates.
     * @return array<string, string> An associative array of page templates, where the keys are the template slugs
     *                               and the values are the template labels.
     */
    public function getThemePageTemplates($postType): array
    {
        $configPageTemplates = Value::array(ThemeConfig::get('templates', []));

        $pageTemplates = [];

        foreach ($configPageTemplates as $slug => $template) {
            $template = Value::array($template);

            if (! isset($template['post_types'])) {
                continue;
            }

            if (! in_array($postType, (array) $template['post_types'])) {
                continue;
            }

            $pageTemplates[(string) $slug] = Value::string($template['label'] ?? '');
        }

        return $pageTemplates;
    }
}
