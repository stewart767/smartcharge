<?php

namespace App\Domain\Incidents\Models;

use App\Domain\Agents\Models\Agent;
use App\Domain\Agents\Models\AgentStation;
use App\Domain\Charging\Models\ChargingSession;
use App\Domain\Customers\Models\Customer;
use App\Domain\Identity\Models\User;
use App\Domain\Stations\Models\ChargingPort;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

class Incident extends Model
{
    protected $fillable = [
        'uuid',
        'reference',
        'reporter_id',
        'customer_id',
        'agent_id',
        'station_id',
        'charging_port_id',
        'charging_session_id',
        'category',
        'priority',
        'status',
        'description',
        'attachments',
        'assigned_to',
        'response_deadline_at',
        'first_responded_at',
        'resolved_at',
        'closed_at',
        'resolution_notes',
    ];

    protected function casts(): array
    {
        return [
            'attachments' => 'array',
            'response_deadline_at' => 'datetime',
            'first_responded_at' => 'datetime',
            'resolved_at' => 'datetime',
            'closed_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (self $incident): void {
            if (empty($incident->uuid)) {
                $incident->uuid = (string) Str::uuid();
            }
            if (empty($incident->reference)) {
                $incident->reference = 'INC-'.strtoupper(Str::random(8));
            }
        });
    }

    public function reporter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reporter_id');
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function agent(): BelongsTo
    {
        return $this->belongsTo(Agent::class);
    }

    public function station(): BelongsTo
    {
        return $this->belongsTo(AgentStation::class, 'station_id');
    }

    public function chargingPort(): BelongsTo
    {
        return $this->belongsTo(ChargingPort::class, 'charging_port_id');
    }

    public function chargingSession(): BelongsTo
    {
        return $this->belongsTo(ChargingSession::class, 'charging_session_id');
    }

    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_to');
    }
}
