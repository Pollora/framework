<?php

declare(strict_types=1);

namespace Pollora\Taxonomy\Infrastructure\Providers;

use Illuminate\Contracts\Container\Container;
use Illuminate\Support\ServiceProvider;
use Pollora\Taxonomy\Application\Services\TaxonomyService;
use Pollora\Taxonomy\Domain\Contracts\LabelTranslatorInterface;
use Pollora\Taxonomy\Domain\Contracts\TaxonomyFactoryInterface;
use Pollora\Taxonomy\Domain\Contracts\TaxonomyRegistryInterface;
use Pollora\Taxonomy\Domain\Contracts\TaxonomyRepositoryInterface;
use Pollora\Taxonomy\Domain\Contracts\TaxonomyServiceInterface;
use Pollora\Taxonomy\Domain\Models\AbstractTaxonomy;
use Pollora\Taxonomy\Infrastructure\Adapters\WordPressTaxonomyRegistry;
use Pollora\Taxonomy\Infrastructure\Factories\TaxonomyFactory;
use Pollora\Taxonomy\Infrastructure\Repositories\TaxonomyRepository;
use Pollora\Taxonomy\Infrastructure\Services\TaxonomyDiscovery;
use Pollora\Taxonomy\Infrastructure\Services\WordPressLabelTranslator;
use Pollora\Taxonomy\UI\Console\TaxonomyMakeCommand;
use Psr\Log\LoggerInterface;

/**
 * Service provider for taxonomy functionality.
 *
 * This provider registers all the necessary services, factories, and repositories
 * following hexagonal architecture principles and dependency injection patterns.
 */
class TaxonomyServiceProvider extends ServiceProvider
{
    /**
     * Register the taxonomy services.
     */
    public function register(): void
    {
        // Bind interfaces to implementations
        $this->app->singleton(TaxonomyFactoryInterface::class, TaxonomyFactory::class);
        $this->app->singleton(TaxonomyRegistryInterface::class, WordPressTaxonomyRegistry::class);
        $this->app->singleton(LabelTranslatorInterface::class, WordPressLabelTranslator::class);

        // Taxonomy classes are built without arguments: hand their default
        // labels the translator once, rather than through every constructor
        AbstractTaxonomy::useLabelTranslator($this->app->make(LabelTranslatorInterface::class));

        // Register the repository
        $this->app->singleton(TaxonomyRepositoryInterface::class, fn (Container $app): TaxonomyRepository => new TaxonomyRepository(
            $app->make(TaxonomyRegistryInterface::class)
        ));

        // Register the TaxonomyService with interface binding
        $this->app->singleton(TaxonomyServiceInterface::class, fn (Container $app): TaxonomyService => new TaxonomyService(
            $app->make(TaxonomyFactoryInterface::class),
            $app->make(TaxonomyRegistryInterface::class)
        ));

        // Also bind concrete class for backward compatibility
        $this->app->singleton(TaxonomyService::class, fn (Container $app) => $app->make(TaxonomyServiceInterface::class));

        // Register Taxonomy Discovery
        $this->app->singleton(TaxonomyDiscovery::class, fn (Container $app): TaxonomyDiscovery => new TaxonomyDiscovery(
            $app->make(TaxonomyServiceInterface::class),
            $app->bound(LoggerInterface::class) ? $app->make(LoggerInterface::class) : null,
        ));

        // Register commands
        if ($this->app->runningInConsole()) {
            $this->commands([
                TaxonomyMakeCommand::class,
            ]);
        }
    }
}
