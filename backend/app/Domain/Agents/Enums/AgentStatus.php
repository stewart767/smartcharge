<?php

namespace App\Domain\Agents\Enums;

enum AgentStatus: string
{
    case Pending = 'pending';
    case Approved = 'approved';
    case Rejected = 'rejected';
    case Suspended = 'suspended';
    case Active = 'active';
    case Inactive = 'inactive';

    public function canOperateDevices(): bool
    {
        return in_array($this, [self::Approved, self::Active], true);
    }
}
