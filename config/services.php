<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Resend, Postmark, AWS, and more. This file provides the de facto
    | location for this type of information, allowing packages to have
    | a conventional file to locate the various service credentials.
    |
    */

    'postmark' => [
        'key' => env('POSTMARK_API_KEY'),
    ],

    'resend' => [
        'key' => env('RESEND_API_KEY'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

    'fcm' => [
        'credentials' => env('FCM_CREDENTIALS', env('FIREBASE_CREDENTIALS')),
        'async' => filter_var(env('FCM_ASYNC', true), FILTER_VALIDATE_BOOL),
    ],

    'firebase' => [
        'credentials' => env('FIREBASE_CREDENTIALS', env('FCM_CREDENTIALS')),
    ],

    'mogokin_alerts' => [
        'webhook_url' => env('MOGOKIN_ALERT_WEBHOOK_URL'),
        'telegram_chat_id' => env('MOGOKIN_ALERT_TELEGRAM_CHAT_ID'),
        'slow_request_ms' => (int) env('MOGOKIN_SLOW_REQUEST_MS', 1500),
        'slow_query_ms' => (int) env('MOGOKIN_SLOW_QUERY_MS', 500),
        'dedupe_seconds' => (int) env('MOGOKIN_ALERT_DEDUPE_SECONDS', 60),
    ],

];
