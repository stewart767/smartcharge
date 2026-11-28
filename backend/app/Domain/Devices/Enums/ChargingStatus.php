<?php

namespace App\Domain\Devices\Enums;

enum ChargingStatus: string
{
    case Idle = 'idle';
    case Charging = 'charging';
    case Fault = 'fault';
    case Locked = 'locked';
}
