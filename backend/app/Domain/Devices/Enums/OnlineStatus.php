<?php

namespace App\Domain\Devices\Enums;

enum OnlineStatus: string
{
    case Online = 'online';
    case Offline = 'offline';
    case Maintenance = 'maintenance';
}
