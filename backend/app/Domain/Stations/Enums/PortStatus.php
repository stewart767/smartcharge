<?php

namespace App\Domain\Stations\Enums;

enum PortStatus: string
{
    case Available = 'available';
    case Preparing = 'preparing';
    case Reserved = 'reserved';
    case Charging = 'charging';
    case Finishing = 'finishing';
    case Offline = 'offline';
    case Faulted = 'faulted';
    case Maintenance = 'maintenance';

    public function isAvailableForCharging(): bool
    {
        return $this === self::Available;
    }

    public function isOperational(): bool
    {
        return in_array($this, [
            self::Available,
            self::Preparing,
            self::Reserved,
            self::Charging,
            self::Finishing,
        ], true);
    }
}
