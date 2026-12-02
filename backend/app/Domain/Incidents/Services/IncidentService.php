<?php

namespace App\Domain\Incidents\Services;

use App\Domain\Agents\Models\AgentStation;
use App\Domain\Identity\Models\User;
use App\Domain\Incidents\Models\Incident;
use App\Domain\Stations\Enums\PortStatus;
use App\Domain\Stations\Models\ChargingPort;
use Illuminate\Support\Facades\DB;

class IncidentService
{
    public const SLA_HOURS = [
        'critical' => 1,
        'high' => 4,
        'medium' => 24,
        'low' => 48,
    ];

    public function report(User $reporter, array $data): Incident
    {
        $priority = $data['priority'] ?? ($data['category'] === 'safety_concern' ? 'critical' : 'medium');
        $slaHours = self::SLA_HOURS[$priority] ?? 24;

        return DB::transaction(function () use ($reporter, $data, $priority, $slaHours): Incident {
            $incident = Incident::create([
                'reporter_id' => $reporter->id,
                'customer_id' => $reporter->customer?->id,
                'agent_id' => $reporter->agent?->id,
                'station_id' => $data['station_id'] ?? null,
                'charging_port_id' => $data['charging_port_id'] ?? null,
                'charging_session_id' => $data['charging_session_id'] ?? null,
                'category' => $data['category'],
                'priority' => $priority,
                'status' => 'submitted',
                'description' => $data['description'],
                'attachments' => $data['attachments'] ?? null,
                'response_deadline_at' => now()->addHours($slaHours),
            ]);

            // Critical safety incidents must lock out affected equipment immediately
            if ($incident->category === 'safety_concern' && $incident->priority === 'critical') {
                if ($incident->charging_port_id) {
                    $port = ChargingPort::find($incident->charging_port_id);
                    if ($port) {
                        $port->update(['safety_status' => 'locked_out']);
                        $port->transitionStatus(PortStatus::Faulted, "Safety incident {$incident->reference}");
                    }
                }
                if ($incident->station_id) {
                    AgentStation::where('id', $incident->station_id)->update(['safety_status' => 'locked_out']);
                }
            }

            return $incident->fresh(['station', 'chargingPort']);
        });
    }

    public function updateStatus(Incident $incident, User $actor, string $status, ?string $resolutionNotes = null): Incident
    {
        $updates = ['status' => $status];

        if (! $incident->first_responded_at && in_array($status, ['acknowledged', 'assigned', 'investigating', 'resolved', 'closed'], true)) {
            $updates['first_responded_at'] = now();
        }
        if ($status === 'resolved' && ! $incident->resolved_at) {
            $updates['resolved_at'] = now();
        }
        if ($status === 'closed' && ! $incident->closed_at) {
            $updates['closed_at'] = now();
        }
        if ($resolutionNotes !== null) {
            $updates['resolution_notes'] = $resolutionNotes;
        }
        if (! $incident->assigned_to) {
            $updates['assigned_to'] = $actor->id;
        }

        $incident->update($updates);

        return $incident->fresh();
    }
}
