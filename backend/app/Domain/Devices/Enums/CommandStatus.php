<?php

namespace App\Domain\Devices\Enums;

enum CommandStatus: string
{
    case Pending = 'pending';
    case Dispatched = 'dispatched';
    case Acknowledged = 'acknowledged';
    case Executing = 'executing';
    case Completed = 'completed';
    case Failed = 'failed';
    case Timeout = 'timeout';
    case Cancelled = 'cancelled';
    case Expired = 'expired';

    public function isTerminal(): bool
    {
        return in_array($this, [
            self::Completed,
            self::Failed,
            self::Timeout,
            self::Cancelled,
            self::Expired,
        ], true);
    }

    public function canTransitionTo(self $next): bool
    {
        return match ($this) {
            self::Pending    => in_array($next, [self::Dispatched, self::Cancelled], true),
            self::Dispatched => in_array($next, [self::Acknowledged, self::Failed, self::Timeout, self::Cancelled], true),
            self::Acknowledged => in_array($next, [self::Executing, self::Failed, self::Completed], true),
            self::Executing  => in_array($next, [self::Completed, self::Failed, self::Timeout], true),
            default          => false,
        };
    }
}
