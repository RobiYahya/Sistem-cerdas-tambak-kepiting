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

    'aquacrab' => [
        'dispatch_enabled'         => (bool) env('ALERT_DISPATCH_ENABLED', true),
        'mqtt_host'                => env('MQTT_BROKER_HOST', 'broker.emqx.io'),
        'mqtt_port'                => (int) env('MQTT_BROKER_PORT', 8883),
        'mqtt_tls'                 => (bool) env('MQTT_TLS_ENABLED', true),
        'mqtt_username'            => env('MQTT_USERNAME'),
        'mqtt_password'            => env('MQTT_PASSWORD'),
        'telegram_bot_token'       => env('TELEGRAM_BOT_TOKEN'),
        'telegram_default_chat_id' => env('TELEGRAM_DEFAULT_CHAT_ID'),
        'callmebot_user'           => env('CALLMEBOT_USER'),
        'fonnte_token'             => env('FONNTE_TOKEN'),
        'fonnte_default_target'    => env('FONNTE_DEFAULT_TARGET'),
    ],

];
