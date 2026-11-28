<?php

namespace App\Domain\Devices\Enums;

enum CommandStatus: string
{
    case Pending = 'pending';
    case Dispatched = 'dispatched';
    case Acknowledged = 'acknowledged';
    case Failed = 'failed';
    case Expired = 'expired';
}
