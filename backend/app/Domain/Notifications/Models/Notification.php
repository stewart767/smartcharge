<?php

namespace App\Domain\Notifications\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Support\Str;

class Notification extends Model
{
    protected $table = 'notifications';

    protected $fillable = [
        'uuid',
        'notifiable_type',
        'notifiable_id',
        'type',
        'title',
        'body',
        'data',
        'channel',
        'status',
        'scheduled_at',
        'sent_at',
        'read_at',
        'error_message',
    ];

    protected $casts = [
        'data'         => 'array',
        'scheduled_at' => 'datetime',
        'sent_at'      => 'datetime',
        'read_at'      => 'datetime',
    ];

    protected static function booting(): void
    {
        static::creating(function (self $model): void {
            if (empty($model->uuid)) {
                $model->uuid = (string) Str::uuid();
            }
            if (empty($model->scheduled_at)) {
                $model->scheduled_at = now();
            }
        });
    }

    // ─── Relationships ────────────────────────────────────────────────────────

    public function notifiable(): MorphTo
    {
        return $this->morphTo();
    }

    // ─── Scopes ───────────────────────────────────────────────────────────────

    public function scopePending($query): mixed
    {
        return $query->where('status', 'pending')
                     ->where('scheduled_at', '<=', now());
    }

    public function scopeUnread($query): mixed
    {
        return $query->whereNull('read_at');
    }

    // ─── Helpers ─────────────────────────────────────────────────────────────

    public function markRead(): void
    {
        if (! $this->read_at) {
            $this->update(['read_at' => now(), 'status' => 'read']);
        }
    }

    public function markSent(): void
    {
        $this->update(['sent_at' => now(), 'status' => 'sent']);
    }

    public function markFailed(string $error): void
    {
        $this->update(['status' => 'failed', 'error_message' => $error]);
    }
}
