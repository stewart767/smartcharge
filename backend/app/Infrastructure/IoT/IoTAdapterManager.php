<?php

namespace App\Infrastructure\IoT;

use App\Domain\Devices\Models\AgentBox;
use App\Infrastructure\IoT\Adapters\StandardMqttV1Adapter;
use App\Infrastructure\IoT\Contracts\DeviceAdapterInterface;
use InvalidArgumentException;

class IoTAdapterManager
{
    /** @var array<string, DeviceAdapterInterface> */
    private array $adapters = [];

    public function __construct(StandardMqttV1Adapter $defaultAdapter)
    {
        $this->register($defaultAdapter);
    }

    public function register(DeviceAdapterInterface $adapter): void
    {
        $this->adapters[$adapter->protocolVersion()] = $adapter;
    }

    public function resolveFor(AgentBox $device): DeviceAdapterInterface
    {
        $version = $device->protocol_version ?: 'mqtt-v1';

        if (! isset($this->adapters[$version])) {
            throw new InvalidArgumentException("Unsupported IoT protocol version: {$version}");
        }

        return $this->adapters[$version];
    }
}
