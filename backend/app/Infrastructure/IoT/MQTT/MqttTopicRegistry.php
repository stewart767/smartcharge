<?php

namespace App\Infrastructure\IoT\MQTT;

use App\Domain\Devices\Models\AgentBox;

class MqttTopicRegistry
{
    public function topicFor(AgentBox $device, string $channel): string
    {
        $prefix = config('iot.mqtt.topic_prefix', 'smartcharge/devices');
        $template = config("iot.mqtt.topics.{$channel}", '{prefix}/{device_id}/'.$channel);

        return str_replace(
            ['{prefix}', '{device_id}'],
            [$prefix, $device->serial_number],
            $template,
        );
    }
}
