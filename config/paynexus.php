<?php

return [
    /*
    |--------------------------------------------------------------------------
    | PayNexus API Credentials
    |--------------------------------------------------------------------------
    |
    | Your PayNexus secret key. Get this from your merchant dashboard at
    | https://paynexus.co.ke/merchant/merchant-api-keys
    |
    */
    'secret_key' => env('PAYNEXUS_SECRET_KEY', ''),

    /*
    |--------------------------------------------------------------------------
    | Base URL
    |--------------------------------------------------------------------------
    |
    | The PayNexus API base URL. Change this only if you're using a
    | self-hosted or staging instance.
    |
    */
    'base_url' => env('PAYNEXUS_BASE_URL', 'https://paynexus.co.ke/api'),

    /*
    |--------------------------------------------------------------------------
    | Default Currency
    |--------------------------------------------------------------------------
    */
    'currency' => env('PAYNEXUS_CURRENCY', 'KES'),

    /*
    |--------------------------------------------------------------------------
    | Payment Account ID
    |--------------------------------------------------------------------------
    |
    | Your PayNexus M-Pesa payment account ID. This is automatically discovered
    | via API if not configured. You can find this in your merchant dashboard.
    |
    */
    'payment_account_id' => env('PAYNEXUS_PAYMENT_ACCOUNT_ID'),

    /*
    |--------------------------------------------------------------------------
    | Webhook Configuration
    |--------------------------------------------------------------------------
    */
    'webhook' => [
        'secret' => env('PAYNEXUS_WEBHOOK_SECRET', ''),
        'path' => '/paynexus/webhook',
        'tolerance' => 300, // seconds
    ],

    /*
    |--------------------------------------------------------------------------
    | Payment Page
    |--------------------------------------------------------------------------
    |
    | Enable the built-in payment page route at /paynexus/pay
    |
    */
    'payment_page' => [
        'enabled' => true,
        'route_prefix' => 'paynexus',
    ],

    /*
    |--------------------------------------------------------------------------
    | HTTP Client Settings
    |--------------------------------------------------------------------------
    */
    'timeout' => env('PAYNEXUS_TIMEOUT', 30),
    'retry_times' => env('PAYNEXUS_RETRY_TIMES', 0),

    /*
    |--------------------------------------------------------------------------
    | Filament Integration
    |--------------------------------------------------------------------------
    |
    | Enable Filament resources and widgets when Filament is installed.
    | Set to false to use the package without Filament admin panel integration.
    |
    */
    'filament' => [
        'enabled' => env('PAYNEXUS_FILAMENT_ENABLED', false),
        'navigation_group' => env('PAYNEXUS_FILAMENT_GROUP', 'PayNexus'),
        'auto_register' => env('PAYNEXUS_FILAMENT_AUTO_REGISTER', true),
    ],

    /*
    |--------------------------------------------------------------------------
    | Logging
    |--------------------------------------------------------------------------
    */
    'log_channel' => env('PAYNEXUS_LOG_CHANNEL', null),
];
