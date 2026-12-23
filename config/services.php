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
        'local_seed_password' => env('AQUACRAB_LOCAL_SEED_PASSWORD'),
        // Pertahankan akses teknis akun lama saat konfigurasi beralih ke dua peran.
        'technician_emails' => array_values(array_filter(array_map(
            fn (string $email): string => strtolower(trim($email)),
            explode(',', env('AQUACRAB_TECHNICIAN_EMAILS', '').','.env('AQUACRAB_ADMIN_EMAILS', '')),
        ))),
        'dispatch_enabled' => (bool) env('ALERT_DISPATCH_ENABLED', false),
        'mqtt_host' => env('MQTT_BROKER_HOST', '127.0.0.1'),
        'mqtt_port' => (int) env('MQTT_BROKER_PORT', 1883),
        'mqtt_tls' => (bool) env('MQTT_TLS_ENABLED', false),
        'mqtt_ca_file' => env('MQTT_CA_FILE'),
        'mqtt_client_cert' => env('MQTT_CLIENT_CERT_FILE'),
        'mqtt_client_key' => env('MQTT_CLIENT_KEY_FILE'),
        'mqtt_client_key_passphrase' => env('MQTT_CLIENT_KEY_PASSPHRASE'),
        'mqtt_publish_enabled' => (bool) env('MQTT_PUBLISH_ENABLED', false),
        'mqtt_actuation_enabled' => (bool) env('MQTT_ACTUATION_ENABLED', false),
        'commissioned_units' => array_values(array_filter(array_map(
            'trim', explode(',', (string) env('AQUACRAB_COMMISSIONED_UNITS', '')),
        ))),
        'prototype_enabled' => (bool) env('AQUACRAB_PROTOTYPE_ENABLED', false),
        'prototype_archive_enabled' => (bool) env('AQUACRAB_PROTOTYPE_ARCHIVE_ENABLED', false),
        'six_sensor_enabled' => (bool) env('AQUACRAB_SIX_SENSOR_ENABLED', false),
        'mqtt_username' => env('MQTT_USERNAME'),
        'mqtt_password' => env('MQTT_PASSWORD'),
        'telegram_bot_token' => env('TELEGRAM_BOT_TOKEN'),
        'telegram_default_chat_id' => env('TELEGRAM_DEFAULT_CHAT_ID'),
        'web_push_key_file' => env('WEB_PUSH_VAPID_PRIVATE_KEY_FILE'),
        'web_push_openssl_config' => env('WEB_PUSH_OPENSSL_CONFIG'),
        'web_push_subject' => env('WEB_PUSH_VAPID_SUBJECT'),
        'callmebot_user' => env('CALLMEBOT_USER'),
        'fonnte_token' => env('FONNTE_TOKEN'),
        'fonnte_default_target' => env('FONNTE_DEFAULT_TARGET'),
    ],

];
