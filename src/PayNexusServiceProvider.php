<?php

declare(strict_types=1);

namespace PayNexus;

use Illuminate\Support\ServiceProvider;
use PayNexus\Exceptions\PayNexusConfigurationException;

class PayNexusServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__ . '/../config/paynexus.php', 'paynexus');

        $this->app->singleton(PayNexusClient::class, function ($app) {
            return new PayNexusClient(
                secretKey: config('paynexus.secret_key', ''),
                baseUrl: config('paynexus.base_url', ''),
                timeout: (int) config('paynexus.timeout', 30),
                retryTimes: (int) config('paynexus.retry_times', 0),
            );
        });

        $this->app->alias(PayNexusClient::class, 'paynexus');

        // Register service classes
        $this->app->singleton(\PayNexus\Services\MerchantService::class, function ($app) {
            return new \PayNexus\Services\MerchantService($app->make(PayNexusClient::class));
        });

        $this->app->singleton(\PayNexus\Services\ValidationService::class, function ($app) {
            return new \PayNexus\Services\ValidationService($app->make(PayNexusClient::class));
        });

        $this->app->singleton(\PayNexus\Services\PaymentService::class, function ($app) {
            return new \PayNexus\Services\PaymentService($app->make(PayNexusClient::class));
        });

        $this->app->singleton(\PayNexus\Services\PaymentRecordService::class);
    }

    public function boot(): void
    {
        $this->validateConfig();

        // Config
        $this->publishes([
            __DIR__ . '/../config/paynexus.php' => config_path('paynexus.php'),
        ], 'paynexus-config');

        // Views
        $this->loadViewsFrom(__DIR__ . '/../resources/views', 'paynexus');
        $this->publishes([
            __DIR__ . '/../resources/views' => resource_path('views/vendor/paynexus'),
        ], 'paynexus-views');

        // Routes
        $this->loadRoutesFrom(__DIR__ . '/../routes/web.php');

        // Migrations
        $this->publishes([
            __DIR__ . '/../database/migrations' => database_path('migrations'),
        ], 'paynexus-migrations');

        // Blade components
        $this->loadViewComponentsAs('paynexus', [
            Views\Components\PayButton::class,
        ]);

        // Register Filament service provider if enabled
        if (config('paynexus.filament.enabled', false)) {
            $this->app->register(Filament\FilamentServiceProvider::class);
        }
    }

    protected function validateConfig(): void
    {
        $required = ['secret_key', 'base_url'];

        foreach ($required as $key) {
            if (empty(config("paynexus.{$key}"))) {
                throw new PayNexusConfigurationException("PayNexus configuration key '{$key}' is required");
            }
        }

        if (!filter_var(config('paynexus.base_url'), FILTER_VALIDATE_URL)) {
            throw new PayNexusConfigurationException('PayNexus base_url must be a valid URL');
        }
    }
}
