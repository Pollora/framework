<?php

declare(strict_types=1);

namespace Pollora\Theme\Domain\Models;

use Pollora\Config\Domain\Contracts\ConfigRepositoryInterface;
use Pollora\Hook\Domain\Contract\Action;
use Pollora\Services\Translater;
use Pollora\Support\Domain\Value;
use Pollora\Theme\Domain\Contracts\ThemeComponent;
use Pollora\Theme\Domain\Contracts\ThemeFeatureRegistrarInterface;
use Pollora\Theme\Domain\Support\ThemeConfig;
use Psr\Container\ContainerInterface;

/**
 * Class Sidebar
 *
 * This class is responsible for registering theme sidebars.
 */
class Sidebar implements ThemeComponent
{
    protected Action $action;

    public function __construct(protected ContainerInterface $app, protected ConfigRepositoryInterface $config)
    {
        $this->action = $this->app->get(Action::class);
    }

    public function register(): void
    {
        $this->action->add('widgets_init', $this->registerSidebars(...), 1);
    }

    /**
     * Register all of the site's theme sidebars.
     */
    public function registerSidebars(): void
    {
        $translater = new Translater(Value::map(ThemeConfig::get('sidebars', [])), 'sidebars');
        $sidebars = $translater->translate(['*.name', '*.description']);

        $features = $this->app->get(ThemeFeatureRegistrarInterface::class);

        foreach ($sidebars as $value) {
            if (is_string($value)) {
                $features->registerSidebar($value);
            } elseif (is_array($value)) {
                $features->registerSidebar(Value::map($value));
            }
        }
    }
}
