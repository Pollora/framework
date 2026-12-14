<?php

declare(strict_types=1);

namespace Pollora\Logging\Infrastructure\Providers;

use Illuminate\Contracts\Container\Container;
use Illuminate\Support\ServiceProvider;
use Pollora\Logging\Application\Services\WordPressErrorLoggingService;
use Pollora\Logging\Domain\Contracts\WordPressErrorHookRegistrarInterface;
use Pollora\Logging\Domain\Contracts\WordPressErrorLoggerInterface;
use Pollora\Logging\Domain\Contracts\WordPressErrorReporterInterface;
use Pollora\Logging\Domain\Services\WordPressErrorHandler;
use Pollora\Logging\Infrastructure\Adapters\LaravelWordPressErrorLogger;
use Pollora\Logging\Infrastructure\Services\WordPressErrorHookRegistrar;
use Pollora\Support\Domain\Value;

class LoggingServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->registerLoggingChannels();
        $this->registerServices();
    }

    public function boot(): void
    {
        $hookRegistrar = $this->app->make(WordPressErrorHookRegistrarInterface::class);
        $hookRegistrar->registerErrorHandlers();
    }

    private function registerLoggingChannels(): void
    {
        $existingChannels = config('logging.channels', []);
        $polloraChannels = $this->getDefaultLoggingChannels();
        $mergedChannels = array_merge($polloraChannels, Value::array($existingChannels));
        config(['logging.channels' => $mergedChannels]);
    }

    private function registerServices(): void
    {
        $this->app->bind(WordPressErrorLoggerInterface::class, LaravelWordPressErrorLogger::class);
        $this->app->bind(WordPressErrorHookRegistrarInterface::class, WordPressErrorHookRegistrar::class);

        $this->app->singleton(WordPressErrorHandler::class);
        $this->app->singleton(WordPressErrorLoggingService::class);
        $this->app->singleton(WordPressErrorReporterInterface::class, fn (Container $app) => $app->make(WordPressErrorLoggingService::class));
    }

    /**
     * @return array<mixed>
     */
    protected function getDefaultLoggingChannels(): array
    {
        return [
            'wordpress' => [
                'driver' => 'single',
                'path' => storage_path('logs/wordpress.log'),
                'level' => config('logging.channels.wordpress.level', 'debug'),
                'days' => config('logging.channels.wordpress.days', 7),
                'replace_placeholders' => true,
            ],
        ];
    }
}
