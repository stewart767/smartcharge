<?php

return [
    'heartbeat_timeout_seconds' => (int) env('IOT_HEARTBEAT_TIMEOUT_SECONDS', 180),

    'command_timeout_seconds' => (int) env('IOT_COMMAND_TIMEOUT_SECONDS', 120),

    'telemetry' => [
        'max_stale_seconds' => (int) env('IOT_TELEMETRY_MAX_STALE_SECONDS', 600),
        'voltage_max'       => (float) env('IOT_TELEMETRY_VOLTAGE_MAX', 500),
        'current_max'       => (float) env('IOT_TELEMETRY_CURRENT_MAX', 100),
        'temperature_max'   => (float) env('IOT_TELEMETRY_TEMPERATURE_MAX', 85),
        'temperature_min'   => (float) env('IOT_TELEMETRY_TEMPERATURE_MIN', -20),
    ],

    'mqtt' => [
        'broker_host'  => env('MQTT_BROKER_HOST', '127.0.0.1'),
        'broker_port'  => (int) env('MQTT_BROKER_PORT', 1883),
        'broker_tls'   => (bool) env('MQTT_BROKER_TLS', false),
        'topic_prefix' => env('MQTT_TOPIC_PREFIX', 'smartcharge/devices'),
        'topics'       => [
            'telemetry' => '{prefix}/{device_id}/telemetry',
            'status'    => '{prefix}/{device_id}/status',
            'commands'  => '{prefix}/{device_id}/commands',
            'responses' => '{prefix}/{device_id}/responses',
            'alerts'    => '{prefix}/{device_id}/alerts',
        ],
    ],
];
