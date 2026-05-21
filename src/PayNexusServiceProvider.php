<?php

namespace PayNexus;

use Illuminate\Support\ServiceProvider;

class PayNexusServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__ . '/../config/paynexus.php', 'paynexus');

        $this->app->singleton(PayNexusClient::class, function ($app) {
            $this->validateConfig();
            
            return new PayNexusClient(
                apiKey: config('paynexus.api_key'),
                secretKey: config('paynexus.secret_key'),
                baseUrl: config('paynexus.base_url'),
            );
        });

        $this->app->alias(PayNexusClient::class, 'paynexus');
    }

    protected function validateConfig(): void
    {
        $required = ['api_key', 'secret_key', 'base_url'];
        
        foreach ($required as $key) {
            if (empty(config("paynexus.{$key}"))) {
                throw new \InvalidArgumentException("PayNexus configuration key '{$key}' is required");
            }
        }

        if (!filter_var(config('paynexus.base_url'), FILTER_VALIDATE_URL)) {
            throw new \InvalidArgumentException('PayNexus base_url must be a valid URL');
        }
    }

    public function boot(): void
    {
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
}
