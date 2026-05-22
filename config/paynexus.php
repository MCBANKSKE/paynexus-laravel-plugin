<?php

return [

    /*
    |--------------------------------------------------------------------------
    | PayNexus API Key
    |--------------------------------------------------------------------------
    |
    | Your PayNexus API key (secret key). Obtain this from the PayNexus
    | merchant dashboard at https://paynexus.co.ke/merchant/merchant-api-keys
    |
    | Keys prefixed with sk_ have full write access (initiate payments, manage
    | webhooks). Keys prefixed with pk_ are read-only.
    |
    */
    'api_key' => env('PAYNEXUS_API_KEY', ''),

    /*
    |--------------------------------------------------------------------------
    | PayNexus Base URL
    |--------------------------------------------------------------------------
    |
    | The base URL of the PayNexus API. Change only for staging or
    | self-hosted instances.
    |
    */
    'base_url' => env('PAYNEXUS_BASE_URL', 'https://paynexus.co.ke'),

    /*
    |--------------------------------------------------------------------------
    | Default Currency
    |--------------------------------------------------------------------------
    */
    'currency' => env('PAYNEXUS_CURRENCY', 'KES'),

    /*
    |--------------------------------------------------------------------------
    | Webhook Configuration
    |--------------------------------------------------------------------------
    |
    | PayNexus will POST payment status updates to the path below.
    | The signature header (X-PayNexus-Signature) is verified using
    | the webhook secret you configure in the PayNexus dashboard.
    |
    */
    'webhook' => [
        'secret' => env('PAYNEXUS_WEBHOOK_SECRET', ''),
        'path'   => env('PAYNEXUS_WEBHOOK_PATH', '/paynexus/webhook'),
        'tolerance' => 300, // seconds — reject payloads older than this
    ],

    /*
    |--------------------------------------------------------------------------
    | Status Polling
    |--------------------------------------------------------------------------
    |
    | When you call PayNexus::pollStatus(), these settings control the
    | polling behaviour.
    |
    */
    'polling' => [
        'interval' => env('PAYNEXUS_POLL_INTERVAL', 3),        // seconds between polls
        'timeout'  => env('PAYNEXUS_POLL_TIMEOUT', 120),       // max seconds to poll
    ],

    /*
    |--------------------------------------------------------------------------
    | HTTP Client
    |--------------------------------------------------------------------------
    */
    'http' => [
        'timeout'     => env('PAYNEXUS_HTTP_TIMEOUT', 30),
        'retry_times' => env('PAYNEXUS_HTTP_RETRIES', 2),
        'retry_sleep' => env('PAYNEXUS_HTTP_RETRY_SLEEP', 500), // milliseconds
    ],

    /*
    |--------------------------------------------------------------------------
    | Logging
    |--------------------------------------------------------------------------
    |
    | Set a channel name to send PayNexus SDK logs to a dedicated channel.
    | Leave null to use the default Laravel log channel.
    |
    */
    'log_channel' => env('PAYNEXUS_LOG_CHANNEL'),
];
