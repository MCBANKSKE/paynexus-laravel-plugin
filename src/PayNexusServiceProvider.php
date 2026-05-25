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
                secretKey: config('paynexus.secret_key'),
                baseUrl:  config('paynexus.base_url'),
                publicKey: config('paynexus.public_key'),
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
        $secretKey = config('paynexus.secret_key');

        if (empty($secretKey)) {
            throw new \InvalidArgumentException(
                'PayNexus secret key is required. Set PAYNEXUS_SECRET_KEY (or PAYNEXUS_API_KEY for backwards compatibility) in your .env file.'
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
