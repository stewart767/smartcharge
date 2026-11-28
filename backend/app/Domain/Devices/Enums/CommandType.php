<?php

namespace App\Domain\Devices\Enums;

enum CommandType: string
{
    case StartCharging = 'start_charging';
    case StopCharging = 'stop_charging';
    case Lock = 'lock';
    case Unlock = 'unlock';
    case StatusRequest = 'status_request';
    case Reboot = 'reboot';

    public function requiresPaymentAuthorization(): bool
    {
        return $this === self::StartCharging;
    }
}
