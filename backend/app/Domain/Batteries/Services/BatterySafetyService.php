<?php

namespace App\Domain\Batteries\Services;

use App\Domain\Batteries\Models\Battery;
use App\Domain\Batteries\Models\BatteryDisposal;
use App\Domain\Batteries\Models\BatteryIncident;
use App\Domain\Batteries\Models\BatteryTelemetryLog;
use App\Domain\Batteries\Models\RecyclingCompany;
use App\Domain\Batteries\Models\RecyclingContract;
use App\Domain\Devices\Models\AgentBox;
use App\Domain\Identity\Models\User;
use Illuminate\Support\Facades\DB;

class BatterySafetyService
{
    public const THERMAL_RUNAWAY_THRESHOLD_C = 60.0;
    public const CELL_IMBALANCE_THRESHOLD_V = 0.30;

    /**
     * Ingest BMS telemetry and automatically quarantine unsafe batteries on thermal/fault conditions.
     */
    public function ingestBmsTelemetry(Battery $battery, array $data): array
    {
        return DB::transaction(function () use ($battery, $data): array {
            $log = BatteryTelemetryLog::create([
                'battery_id' => $battery->id,
                'agent_box_id' => $data['agent_box_id'] ?? null,
                'pack_voltage_v' => $data['pack_voltage_v'] ?? null,
                'min_cell_voltage_v' => $data['min_cell_voltage_v'] ?? null,
                'max_cell_voltage_v' => $data['max_cell_voltage_v'] ?? null,
                'current_a' => $data['current_a'] ?? null,
                'temperature_c' => $data['temperature_c'] ?? null,
                'soc_pct' => $data['soc_pct'] ?? null,
                'soh_pct' => $data['soh_pct'] ?? null,
                'cycle_count' => $data['cycle_count'] ?? null,
                'fault_codes' => $data['fault_codes'] ?? null,
                'recorded_at' => $data['recorded_at'] ?? now(),
            ]);

            $updates = [];
            if (isset($data['soc_pct'])) {
                $updates['state_of_charge_pct'] = (int) round((float) $data['soc_pct']);
            }
            if (isset($data['soh_pct'])) {
                $updates['health_pct'] = (int) round((float) $data['soh_pct']);
            }
            if (isset($data['temperature_c'])) {
                $updates['temperature_c'] = $data['temperature_c'];
            }
            if (isset($data['cycle_count'])) {
                $updates['cycle_count'] = $data['cycle_count'];
            }

            $incident = null;
            $temp = isset($data['temperature_c']) ? (float) $data['temperature_c'] : null;
            $faults = $data['fault_codes'] ?? [];
            $cellDelta = (isset($data['max_cell_voltage_v'], $data['min_cell_voltage_v']))
                ? ((float) $data['max_cell_voltage_v'] - (float) $data['min_cell_voltage_v'])
                : 0.0;

            if ($temp !== null && $temp >= self::THERMAL_RUNAWAY_THRESHOLD_C) {
                $updates['safety_state'] = 'quarantined';
                $updates['quarantine_reason'] = "Thermal runaway warning: {$temp}°C detected by BMS.";
                $incident = $this->triggerSafetyIncident($battery, [
                    'agent_box_id' => $data['agent_box_id'] ?? null,
                    'incident_type' => 'thermal_runaway_warning',
                    'severity' => 'critical',
                    'description' => "BMS reported critical temperature {$temp}°C (>= ".self::THERMAL_RUNAWAY_THRESHOLD_C.'°C). Battery quarantined.',
                    'telemetry_snapshot' => $data,
                ]);
            } elseif (! empty($faults) || $cellDelta > self::CELL_IMBALANCE_THRESHOLD_V) {
                $updates['safety_state'] = 'fault_detected';
                $updates['quarantine_reason'] = ! empty($faults)
                    ? 'BMS fault codes: '.implode(', ', $faults)
                    : 'Cell voltage imbalance exceeds threshold.';
                $incident = $this->triggerSafetyIncident($battery, [
                    'agent_box_id' => $data['agent_box_id'] ?? null,
                    'incident_type' => ! empty($faults) ? 'bms_fault' : 'cell_imbalance',
                    'severity' => 'high',
                    'description' => $updates['quarantine_reason'],
                    'telemetry_snapshot' => $data,
                ]);
            }

            if (! empty($updates)) {
                $battery->update($updates);
            }

            return [
                'telemetry' => $log,
                'battery' => $battery->fresh(),
                'incident' => $incident,
            ];
        });
    }

    public function triggerSafetyIncident(Battery $battery, array $data, ?User $reporter = null): BatteryIncident
    {
        $severity = $data['severity'] ?? 'high';
        $lockEquipment = $severity === 'critical';

        if ($lockEquipment && ! empty($data['agent_box_id'])) {
            AgentBox::where('id', $data['agent_box_id'])->update(['safety_status' => 'locked_out']);
        }

        if ($severity === 'critical') {
            $battery->update([
                'safety_state' => 'quarantined',
                'quarantine_reason' => $data['description'] ?? 'Critical battery safety incident',
            ]);
        }

        return BatteryIncident::create([
            'battery_id' => $battery->id,
            'station_id' => $data['station_id'] ?? $battery->station_id,
            'agent_box_id' => $data['agent_box_id'] ?? null,
            'incident_type' => $data['incident_type'],
            'severity' => $severity,
            'description' => $data['description'],
            'equipment_locked_out' => $lockEquipment,
            'telemetry_snapshot' => $data['telemetry_snapshot'] ?? null,
            'status' => 'open',
            'reported_by' => $reporter?->id,
        ]);
    }

    /**
     * EWURA Section 5.9: Never automatically resume unsafe equipment without authorized inspection and clearance.
     */
    public function clearIncident(
        BatteryIncident $incident,
        User $admin,
        string $clearanceNotes,
        bool $retireBattery = false,
    ): BatteryIncident {
        return DB::transaction(function () use ($incident, $admin, $clearanceNotes, $retireBattery): BatteryIncident {
            $incident->update([
                'status' => $retireBattery ? 'battery_retired' : 'cleared',
                'cleared_by' => $admin->id,
                'cleared_at' => now(),
                'clearance_notes' => $clearanceNotes,
            ]);

            $incident->battery->update([
                'safety_state' => $retireBattery ? 'awaiting_recycling' : 'available',
                'quarantine_reason' => $retireBattery ? 'Retired after safety incident clearance' : null,
            ]);

            if ($incident->equipment_locked_out && $incident->agent_box_id) {
                AgentBox::where('id', $incident->agent_box_id)->update(['safety_status' => 'safe']);
            }

            return $incident->fresh(['battery']);
        });
    }

    public function scheduleDisposal(
        Battery $battery,
        RecyclingCompany $company,
        string $collectionLocation,
        User $recordedBy,
        ?RecyclingContract $contract = null,
        ?string $manifestNumber = null,
    ): BatteryDisposal {
        return DB::transaction(function () use ($battery, $company, $collectionLocation, $recordedBy, $contract, $manifestNumber): BatteryDisposal {
            $battery->update([
                'safety_state' => 'awaiting_recycling',
                'status' => 'retired',
            ]);

            return BatteryDisposal::create([
                'battery_id' => $battery->id,
                'station_id' => $battery->station_id,
                'recycling_company_id' => $company->id,
                'recycling_contract_id' => $contract?->id,
                'collection_location' => $collectionLocation,
                'transport_manifest_number' => $manifestNumber,
                'status' => 'scheduled_collection',
                'recorded_by' => $recordedBy->id,
            ]);
        });
    }
}
