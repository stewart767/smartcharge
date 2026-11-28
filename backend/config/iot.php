<?php

return [
    'heartbeat_timeout_seconds' => (int) env('IOT_HEARTBEAT_TIMEOUT_SECONDS', 180),

    'mqtt' => [
        'broker_host' => env('MQTT_BROKER_HOST', '127.0.0.1'),
        'broker_port' => (int) env('MQTT_BROKER_PORT', 1883),
        'topic_prefix' => env('MQTT_TOPIC_PREFIX', 'smartcharge/devices'),
        'topics' => [
            'telemetry' => '{prefix}/{device_id}/telemetry',
            'status' => '{prefix}/{device_id}/status',
            'commands' => '{prefix}/{device_id}/commands',
            'responses' => '{prefix}/{device_id}/responses',
            'alerts' => '{prefix}/{device_id}/alerts',
        ],
    ],
];
