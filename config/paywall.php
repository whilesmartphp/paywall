<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Subscription Provider
    |--------------------------------------------------------------------------
    |
    | Choose how subscriptions are managed:
    | - 'external': Use external subscription microservice via API
    | - 'local': Use local database models for subscription management
    | - 'custom': Use custom provider registered via Paywall::extend()
    |
    */
    'provider' => env('PAYWALL_PROVIDER', 'external'),

    /*
    |--------------------------------------------------------------------------
    | External Service Configuration
    |--------------------------------------------------------------------------
    |
    | Configure communication with the subscriptions microservice.
    | Only used when provider is set to 'external'.
    |
    */
    'external' => [
        'enabled' => env('PAYWALL_EXTERNAL_ENABLED', true),
        'base_url' => env('PAYWALL_EXTERNAL_URL', 'http://localhost:3000'),
        'api_key' => env('PAYWALL_EXTERNAL_API_KEY'),
        'timeout' => env('PAYWALL_EXTERNAL_TIMEOUT', 30),
        'subscriber_type' => env('PAYWALL_SUBSCRIBER_TYPE', 'user'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Local Provider Configuration
    |--------------------------------------------------------------------------
    |
    | Configure local subscription management using database models.
    | Only used when provider is set to 'local'.
    |
    */
    'local' => [
        'subscription_model' => env('PAYWALL_SUBSCRIPTION_MODEL', 'App\\Models\\Subscription'),
        'user_relationship' => 'subscription',
        'feature_relationship' => 'features',
    ],

    /*
    |--------------------------------------------------------------------------
    | Cache Configuration
    |--------------------------------------------------------------------------
    */
    'cache' => [
        'enabled' => env('PAYWALL_CACHE_ENABLED', true),
        'ttl' => env('PAYWALL_CACHE_TTL', 300),
        'prefix' => 'paywall:',
        'store' => env('PAYWALL_CACHE_STORE', 'default'),
        'tags' => ['paywall', 'subscriptions'],
    ],

    /*
    |--------------------------------------------------------------------------
    | Feature Gates
    |--------------------------------------------------------------------------
    |
    | Define the features that can be gated by the paywall system.
    | Each feature can have a default_access and bypass_roles.
    | Actual limits and quotas are managed by the subscription provider.
    |
    */
    'features' => [
        // 'project_creation' => [
        //     'name' => 'Project Creation',
        //     'description' => 'Create and manage projects',
        //     'default_access' => false,
        //     'bypass_roles' => ['admin', 'super-admin'],
        // ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Access Control
    |--------------------------------------------------------------------------
    */
    'access_control' => [
        'default_access' => env('PAYWALL_DEFAULT_ACCESS', false),
        'grace_period_days' => env('PAYWALL_GRACE_PERIOD_DAYS', 0),
        'strict_mode' => env('PAYWALL_STRICT_MODE', true),
        'bypass_for_roles' => ['admin', 'super-admin'],
        'fallback_on_error' => env('PAYWALL_FALLBACK_ON_ERROR', true),
    ],

    /*
    |--------------------------------------------------------------------------
    | Usage Buffer
    |--------------------------------------------------------------------------
    |
    | Buffer usage records locally and flush to the microservice in batches.
    | This prevents HTTP calls during request lifecycle.
    |
    */
    'usage_buffer' => [
        'enabled' => env('PAYWALL_USAGE_BUFFER_ENABLED', true),
        'batch_size' => env('PAYWALL_USAGE_BUFFER_BATCH_SIZE', 100),
        'flush_interval' => env('PAYWALL_USAGE_FLUSH_INTERVAL', 60),
    ],

    /*
    |--------------------------------------------------------------------------
    | Middleware Configuration
    |--------------------------------------------------------------------------
    */
    'middleware' => [
        'redirect_on_denied' => env('PAYWALL_REDIRECT_ON_DENIED', '/upgrade'),
        'json_response' => env('PAYWALL_JSON_RESPONSE', true),
        'status_code' => env('PAYWALL_STATUS_CODE', 402),
    ],

    /*
    |--------------------------------------------------------------------------
    | Logging
    |--------------------------------------------------------------------------
    */
    'logging' => [
        'enabled' => env('PAYWALL_LOGGING_ENABLED', true),
        'channel' => env('PAYWALL_LOG_CHANNEL', 'default'),
        'log_access_attempts' => env('PAYWALL_LOG_ACCESS_ATTEMPTS', true),
        'log_subscription_checks' => env('PAYWALL_LOG_SUBSCRIPTION_CHECKS', false),
        'log_cache_hits' => env('PAYWALL_LOG_CACHE_HITS', false),
    ],
];
