<?php

namespace App\Domain\Metering\Services;

use App\Domain\Identity\Models\AuditLog;
use App\Domain\Identity\Models\User;
use App\Domain\Metering\Models\MeterCalibration;
use App\Domain\Metering\Models\MeterDevice;
use App\Domain\Metering\Models\MeterReading;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class MeteringService
{
    public const MAX_SINGLE_DELTA_KWH = 250.0;

    /**
     * EWURA Section 5.3: Public charge-point meter accuracy must be within ±1% (or configured tolerance).
     */
    public function recordCalibration(MeterDevice $meter, array $data, ?User $verifier = null): MeterCalibration
    {
        $measuredError = abs((float) $data['measured_error_pct']);
        $tolerance = (float) ($meter->tolerance_pct ?? 1.0);
        $withinTolerance = $measuredError <= $tolerance;

        return DB::transaction(function () use ($meter, $data, $withinTolerance, $verifier): MeterCalibration {
            $calibration = MeterCalibration::create([
                'meter_device_id' => $meter->id,
                'calibration_date' => $data['calibration_date'],
                'expiry_date' => $data['expiry_date'],
                'certificate_number' => $data['certificate_number'],
                'accredited_lab' => $data['accredited_lab'],
                'measured_error_pct' => $data['measured_error_pct'],
                'within_tolerance' => $withinTolerance,
                'file_path' => $data['file_path'] ?? null,
                'verified_by' => $verifier?->id,
                'verified_at' => $verifier ? now() : null,
                'notes' => $data['notes'] ?? null,
            ]);

            $meter->update([
                'last_calibration_date' => $data['calibration_date'],
                'calibration_expiry_date' => $data['expiry_date'],
                'calibration_certificate_number' => $data['certificate_number'],
                'status' => $withinTolerance ? 'active' : 'faulted',
            ]);

            return $calibration;
        });
    }

    /**
     * Record a meter reading with EWURA anomaly & calibration checks.
     */
    public function recordReading(MeterDevice $meter, array $data): MeterReading
    {
        $energyKwh = (float) $data['energy_kwh'];
        $anomalies = [];

        if ($energyKwh < 0) {
            $anomalies[] = 'Negative energy reading detected.';
        }

        if ($meter->isCalibrationExpired()) {
            $anomalies[] = 'Meter calibration certificate is expired.';
        }

        if ($meter->status === 'faulted') {
            $anomalies[] = 'Meter is currently marked faulted (outside ±1% accuracy tolerance).';
        }

        $previousReading = $meter->readings()
            ->where('reading_type', '!=', 'audit_correction')
            ->latest('recorded_at')
            ->first();

        if ($previousReading) {
            $prevEnergy = (float) $previousReading->energy_kwh;
            if ($energyKwh < $prevEnergy && ($data['reading_type'] ?? 'periodic') === 'periodic') {
                $anomalies[] = "Unexpected reading drop from {$prevEnergy} kWh to {$energyKwh} kWh.";
            }
            if (($energyKwh - $prevEnergy) > self::MAX_SINGLE_DELTA_KWH) {
                $anomalies[] = 'Abnormal energy consumption jump exceeds configured threshold.';
            }
        }

        $verificationStatus = count($anomalies) > 0 ? 'flagged_anomaly' : 'verified';

        return MeterReading::create([
            'meter_device_id' => $meter->id,
            'charging_session_id' => $data['charging_session_id'] ?? null,
            'agent_box_id' => $data['agent_box_id'] ?? $meter->agent_box_id,
            'reading_type' => $data['reading_type'] ?? 'periodic',
            'energy_kwh' => $data['energy_kwh'],
            'power_kw' => $data['power_kw'] ?? null,
            'source' => $data['source'] ?? 'device_telemetry',
            'device_identity' => $data['device_identity'] ?? $meter->meter_serial,
            'verification_status' => $verificationStatus,
            'anomaly_reason' => count($anomalies) > 0 ? implode(' ', $anomalies) : null,
            'recorded_at' => $data['recorded_at'] ?? now(),
        ]);
    }

    /**
     * Never silently modify historical meter readings: create a traceable audit correction record.
     */
    public function correctReading(
        MeterReading $original,
        string $correctedEnergyKwh,
        User $admin,
        string $reason,
    ): MeterReading {
        if ((float) $correctedEnergyKwh < 0) {
            throw ValidationException::withMessages([
                'energy_kwh' => 'Corrected meter reading cannot be negative.',
            ]);
        }

        return DB::transaction(function () use ($original, $correctedEnergyKwh, $admin, $reason): MeterReading {
            $correction = MeterReading::create([
                'meter_device_id' => $original->meter_device_id,
                'charging_session_id' => $original->charging_session_id,
                'agent_box_id' => $original->agent_box_id,
                'reading_type' => 'audit_correction',
                'energy_kwh' => $correctedEnergyKwh,
                'power_kw' => $original->power_kw,
                'source' => 'manual_audit',
                'device_identity' => $original->device_identity,
                'verification_status' => 'corrected',
                'anomaly_reason' => $reason,
                'corrects_reading_id' => $original->id,
                'corrected_by' => $admin->id,
                'recorded_at' => now(),
            ]);

            AuditLog::create([
                'user_id' => $admin->id,
                'event' => 'meter_reading.corrected',
                'auditable_type' => MeterReading::class,
                'auditable_id' => $original->id,
                'old_values' => ['energy_kwh' => $original->energy_kwh],
                'new_values' => ['corrected_energy_kwh' => $correctedEnergyKwh, 'correction_uuid' => $correction->uuid, 'reason' => $reason],
            ]);

            return $correction;
        });
    }
}
