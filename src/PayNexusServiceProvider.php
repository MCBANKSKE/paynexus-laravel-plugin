<?php

namespace PayNexus;

use Illuminate\Support\ServiceProvider;
use PayNexus\Http\Middleware\VerifyPayNexusWebhook;

class PayNexusServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__ . '/../config/paynexus.php', 'paynexus');

        $this->app->singleton(PayNexusClient::class, function () {
            $this->validateConfig();

            return new PayNexusClient(
                apiKey:  config('paynexus.api_key'),
                baseUrl: config('paynexus.base_url'),
            );
        });

        $this->app->alias(PayNexusClient::class, 'paynexus');
    }

    public function boot(): void
    {
        // Configuration
        $this->publishes([
            __DIR__ . '/../config/paynexus.php' => config_path('paynexus.php'),
        ], 'paynexus-config');

        // Migrations
        $this->publishes([
            __DIR__ . '/../database/migrations' => database_path('migrations'),
        ], 'paynexus-migrations');

        $this->loadMigrationsFrom(__DIR__ . '/../database/migrations');

        // Routes (webhook receiver)
        $this->loadRoutesFrom(__DIR__ . '/../routes/webhook.php');

        // Middleware alias
        $this->app['router']->aliasMiddleware('paynexus.webhook', VerifyPayNexusWebhook::class);
    }

    protected function validateConfig(): void
    {
        $apiKey = config('paynexus.api_key');

        if (empty($apiKey)) {
            throw new \InvalidArgumentException(
                'PayNexus API key is required. Set PAYNEXUS_API_KEY in your .env file.'
            );
        }

        $baseUrl = config('paynexus.base_url');

        if (empty($baseUrl) || !filter_var($baseUrl, FILTER_VALIDATE_URL)) {
            throw new \InvalidArgumentException(
                'PayNexus base_url must be a valid URL. Check PAYNEXUS_BASE_URL in your .env file.'
            );
        }
    }
}
