<?php

namespace App\Domain\Devices\Services;

use App\Domain\Devices\Models\AgentBox;
use App\Domain\Devices\Models\OfflineSessionEvent;
use Illuminate\Validation\ValidationException;

class OfflineSyncService
{
    public const DEFAULT_MAX_OFFLINE_ENERGY_KWH = 25.0;

    /**
     * EWURA Section 5.5: Controlled offline session event synchronization.
     * Enforces device offline capability, station approval, safety, signature check, and duplicate rejection.
     */
    public function syncEvents(AgentBox $box, array $events): array
    {
        if (! $box->supports_offline_mode) {
            throw ValidationException::withMessages([
                'offline_mode' => 'This Agent Box is not authorized or equipped for offline charging synchronization.',
            ]);
        }

        if (! $box->isSafeForCharging()) {
            throw ValidationException::withMessages([
                'safety' => 'Unsafe or locked-out device cannot synchronize offline charging events.',
            ]);
        }

        if ($box->station && ! $box->station->canAcceptPublicCharging()) {
            throw ValidationException::withMessages([
                'station' => 'Unapproved or inactive public station cannot accept offline charging events.',
            ]);
        }

        $maxEnergy = (float) config('iot.offline_max_energy_kwh', self::DEFAULT_MAX_OFFLINE_ENERGY_KWH);
        $deviceKey = $box->credential?->device_key ?? $box->uuid;

        $results = [
            'accepted' => 0,
            'duplicates_rejected' => 0,
            'flagged_for_review' => 0,
            'events' => [],
        ];

        foreach ($events as $eventData) {
            $localEventId = (string) $eventData['local_event_id'];

            if (OfflineSessionEvent::where('local_event_id', $localEventId)->exists()) {
                $results['duplicates_rejected']++;
                $results['events'][] = [
                    'local_event_id' => $localEventId,
                    'status' => 'duplicate_rejected',
                ];
                continue;
            }

            $energyKwh = (float) ($eventData['energy_kwh'] ?? 0);
            $expectedSig = hash_hmac('sha256', "{$localEventId}|{$eventData['event_type']}|{$energyKwh}", $deviceKey);
            $providedSig = (string) ($eventData['signature'] ?? '');
            $signatureValid = $providedSig !== '' && hash_equals($expectedSig, $providedSig);

            $notes = [];
            if (! $signatureValid) {
                $notes[] = 'Invalid or missing offline event signature.';
            }
            if ($energyKwh > $maxEnergy) {
                $notes[] = "Offline energy ({$energyKwh} kWh) exceeds configured exposure policy ({$maxEnergy} kWh).";
            }
            if ($energyKwh < 0) {
                $notes[] = 'Negative energy reading in offline event.';
            }

            $status = count($notes) > 0 ? 'flagged_review' : 'reconciled';

            $stored = OfflineSessionEvent::create([
                'agent_box_id' => $box->id,
                'local_event_id' => $localEventId,
                'event_type' => $eventData['event_type'],
                'energy_kwh' => $energyKwh,
                'meter_start_kwh' => $eventData['meter_start_kwh'] ?? null,
                'meter_end_kwh' => $eventData['meter_end_kwh'] ?? null,
                'signature' => $providedSig ?: null,
                'signature_valid' => $signatureValid,
                'occurred_at' => $eventData['occurred_at'],
                'synced_at' => now(),
                'reconciliation_status' => $status,
                'notes' => count($notes) > 0 ? implode(' ', $notes) : null,
            ]);

            if ($status === 'reconciled') {
                $results['accepted']++;
            } else {
                $results['flagged_for_review']++;
            }

            $results['events'][] = [
                'uuid' => $stored->uuid,
                'local_event_id' => $localEventId,
                'status' => $status,
                'signature_valid' => $signatureValid,
            ];
        }

        return $results;
    }
}
