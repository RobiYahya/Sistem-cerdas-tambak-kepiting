<?php

return [
    // This address is used by the ESP32. Laravel's subscriber can use an internal address.
    'broker_host' => env('AQUACRAB_DEVICE_BROKER_HOST'),
    'broker_port' => (int) env('AQUACRAB_DEVICE_BROKER_PORT', 8883),
    'broker_tls' => (bool) env('AQUACRAB_DEVICE_MQTT_TLS', true),
    'client_ca_file' => env('AQUACRAB_DEVICE_CLIENT_CA_FILE'),
];
