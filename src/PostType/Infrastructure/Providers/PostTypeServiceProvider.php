<?php

declare(strict_types=1);

namespace Pollora\PostType\Infrastructure\Providers;

use Illuminate\Contracts\Container\Container;
use Illuminate\Support\ServiceProvider;
use Pollora\PostType\Application\Services\PostTypeService;
use Pollora\PostType\Domain\Contracts\PostTypeFactoryInterface;
use Pollora\PostType\Domain\Contracts\PostTypeRegistryInterface;
use Pollora\PostType\Domain\Contracts\PostTypeRepositoryInterface;
use Pollora\PostType\Domain\Contracts\PostTypeServiceInterface;
use Pollora\PostType\Infrastructure\Adapters\WordPressPostTypeRegistry;
use Pollora\PostType\Infrastructure\Factories\PostTypeFactory;
use Pollora\PostType\Infrastructure\Repositories\PostTypeRepository;
use Pollora\PostType\Infrastructure\Services\PostTypeDiscovery;
use Pollora\PostType\UI\Console\PostTypeMakeCommand;
use Psr\Log\LoggerInterface;

/**
 * Service provider for post type functionality.
 *
 * This provider registers all the necessary services, factories, and repositories
 * following hexagonal architecture principles and dependency injection patterns.
 */
class PostTypeServiceProvider extends ServiceProvider
{
    /**
     * Register the post type services.
     */
    public function register(): void
    {
        // Bind interfaces to implementations
        $this->app->singleton(PostTypeFactoryInterface::class, PostTypeFactory::class);
        $this->app->singleton(PostTypeRegistryInterface::class, WordPressPostTypeRegistry::class);

        // Register the repository
        $this->app->singleton(PostTypeRepositoryInterface::class, fn (Container $app): PostTypeRepository => new PostTypeRepository(
            $app->make(PostTypeRegistryInterface::class)
        ));

        // Register the PostTypeService with interface binding
        $this->app->singleton(PostTypeServiceInterface::class, fn (Container $app): PostTypeService => new PostTypeService(
            $app->make(PostTypeFactoryInterface::class),
            $app->make(PostTypeRegistryInterface::class)
        ));

        // Also bind concrete class for backward compatibility
        $this->app->singleton(PostTypeService::class, fn (Container $app) => $app->make(PostTypeServiceInterface::class));

        // Register PostType Discovery
        $this->app->singleton(PostTypeDiscovery::class, fn (Container $app): PostTypeDiscovery => new PostTypeDiscovery(
            $app->make(PostTypeServiceInterface::class),
            $app->bound(LoggerInterface::class) ? $app->make(LoggerInterface::class) : null,
        ));

        // Register commands
        if ($this->app->runningInConsole()) {
            $this->commands([
                PostTypeMakeCommand::class,
            ]);
        }
    }
}
