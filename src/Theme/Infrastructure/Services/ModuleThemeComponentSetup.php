<?php

declare(strict_types=1);

namespace Pollora\Theme\Infrastructure\Services;

use Pollora\BlockPattern\UI\PatternComponent;
use Pollora\Modules\Infrastructure\Services\ModuleComponentManager;
use Pollora\Theme\Domain\Contracts\ThemeComponentSetupInterface;
use Pollora\Theme\Domain\Models\ImageSize;
use Pollora\Theme\Domain\Models\Menus;
use Pollora\Theme\Domain\Models\Sidebar;
use Pollora\Theme\Domain\Models\Templates;
use Pollora\Theme\Domain\Models\ThemeInitializer;

/**
 * Theme components run by the module component manager.
 */
final readonly class ModuleThemeComponentSetup implements ThemeComponentSetupInterface
{
    public function __construct(private ModuleComponentManager $components) {}

    public function setup(string $moduleId): void
    {
        // Order matters
        $this->components->registerModuleComponents($moduleId, [
            ThemeInitializer::class,
            PatternComponent::class,
            Menus::class,
            Support::class,
            Sidebar::class,
            Templates::class,
            ImageSize::class,
        ]);
        $this->components->initializeModuleComponents($moduleId);
    }
}
