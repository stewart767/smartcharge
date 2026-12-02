<?php

namespace App\Domain\Compliance\Services;

use App\Domain\Agents\Models\AgentStation;
use App\Domain\Batteries\Models\BatteryIncident;
use App\Domain\Compliance\Models\StationComplianceDocument;
use App\Domain\Compliance\Models\WorkforceQualification;
use App\Domain\Identity\Models\AuditLog;
use App\Domain\Identity\Models\User;
use App\Domain\Metering\Models\MeterDevice;
use App\Domain\Stations\Enums\ComplianceStatus;
use Illuminate\Validation\ValidationException;

class EwuraComplianceService
{
    public const MANDATORY_DOCUMENT_TYPES = [
        'electrical_completion_cert',
        'inspection_report',
        'commissioning_result',
        'insurance',
    ];

    public function evaluateStationReadiness(AgentStation $station): array
    {
        $station->loadMissing(['complianceDocuments', 'inspections', 'workforceQualifications', 'recyclingContracts']);

        $verifiedTypes = $station->complianceDocuments
            ->filter(fn (StationComplianceDocument $d) => $d->verification_status === 'verified' && ! $d->isExpired())
            ->pluck('document_type')
            ->unique()
            ->all();

        $missingMandatory = array_values(array_diff(self::MANDATORY_DOCUMENT_TYPES, $verifiedTypes));

        $expiredDocuments = $station->complianceDocuments
            ->filter(fn (StationComplianceDocument $d) => $d->isExpired())
            ->values();

        $expiringSoonDocuments = $station->complianceDocuments
            ->filter(fn (StationComplianceDocument $d) => $d->isExpiringSoon(30))
            ->values();

        $hasPassedInspection = $station->inspections
            ->contains(fn ($i) => $i->result === 'passed');

        $hasQualifiedWorkforce = $station->workforceQualifications
            ->contains(fn (WorkforceQualification $q) => $q->isValidNow());

        $recyclingContractValid = ! $station->supports_battery_swap || $station->hasActiveVerifiedRecyclingContract();

        $blockingIssues = [];
        if (count($missingMandatory) > 0) {
            $blockingIssues[] = 'Missing verified mandatory documents: '.implode(', ', $missingMandatory);
        }
        if ($expiredDocuments->where('is_mandatory', true)->isNotEmpty()) {
            $blockingIssues[] = 'One or more mandatory compliance documents have expired.';
        }
        if (! $hasPassedInspection) {
            $blockingIssues[] = 'No passed physical commissioning/safety inspection on record.';
        }
        if (! $hasQualifiedWorkforce) {
            $blockingIssues[] = 'No verified qualified electrical/technical personnel assigned.';
        }
        if (! $recyclingContractValid) {
            $blockingIssues[] = 'Battery-swapping station requires a verified active recycling company contract before operating.';
        }

        return [
            'station_uuid' => $station->uuid,
            'compliance_status' => $station->compliance_status?->value,
            'can_approve' => count($blockingIssues) === 0,
            'blocking_issues' => $blockingIssues,
            'missing_mandatory_documents' => $missingMandatory,
            'expired_document_count' => $expiredDocuments->count(),
            'expiring_soon_document_count' => $expiringSoonDocuments->count(),
            'has_passed_inspection' => $hasPassedInspection,
            'has_qualified_workforce' => $hasQualifiedWorkforce,
            'recycling_contract_valid' => $recyclingContractValid,
        ];
    }

    /**
     * EWURA rule: never approve a station without verified mandatory evidence.
     */
    public function approveStation(AgentStation $station, User $admin, ?string $notes = null): AgentStation
    {
        $readiness = $this->evaluateStationReadiness($station);

        if (! $readiness['can_approve']) {
            throw ValidationException::withMessages([
                'compliance' => $readiness['blocking_issues'],
            ]);
        }

        $oldStatus = $station->compliance_status?->value;

        $station->update([
            'compliance_status' => ComplianceStatus::Approved,
            'compliance_approved_by' => $admin->id,
            'compliance_approved_at' => now(),
            'compliance_notes' => $notes,
        ]);

        AuditLog::create([
            'user_id' => $admin->id,
            'event' => 'station.compliance_approved',
            'auditable_type' => AgentStation::class,
            'auditable_id' => $station->id,
            'old_values' => ['compliance_status' => $oldStatus],
            'new_values' => ['compliance_status' => ComplianceStatus::Approved->value, 'notes' => $notes],
        ]);

        return $station->fresh();
    }

    public function verifyDocument(
        StationComplianceDocument $document,
        User $admin,
        string $status,
        ?string $rejectionReason = null,
    ): StationComplianceDocument {
        if (! in_array($status, ['verified', 'rejected'], true)) {
            throw ValidationException::withMessages(['status' => 'Invalid verification status.']);
        }

        $document->update([
            'verification_status' => $status,
            'verified_by' => $admin->id,
            'verified_at' => now(),
            'rejection_reason' => $status === 'rejected' ? $rejectionReason : null,
        ]);

        return $document->fresh();
    }

    public function getComplianceDashboardSummary(): array
    {
        $stations = AgentStation::with(['complianceDocuments', 'inspections', 'workforceQualifications', 'recyclingContracts'])->get();

        $unapprovedStations = $stations->filter(fn (AgentStation $s) => $s->compliance_status !== ComplianceStatus::Approved)->count();

        $expiringDocuments = StationComplianceDocument::with('station')
            ->whereNotNull('expiry_date')
            ->whereDate('expiry_date', '<=', now()->addDays(30)->toDateString())
            ->get();

        $expiredDocumentsCount = $expiringDocuments->filter(fn ($d) => $d->isExpired())->count();
        $expiringSoonCount = $expiringDocuments->filter(fn ($d) => ! $d->isExpired())->count();

        $meterCalibrationWarnings = MeterDevice::whereNotNull('calibration_expiry_date')
            ->whereDate('calibration_expiry_date', '<=', now()->addDays(30)->toDateString())
            ->count();

        $unqualifiedWorkforceCount = WorkforceQualification::where(function ($q) {
            $q->where('verification_status', '!=', 'verified')
                ->orWhereDate('expiry_date', '<', now()->toDateString());
        })->count();

        $openBatterySafetyIncidents = BatteryIncident::whereIn('status', ['open', 'investigating'])->count();

        $swapStationsMissingRecycling = $stations
            ->filter(fn (AgentStation $s) => $s->supports_battery_swap && ! $s->hasActiveVerifiedRecyclingContract())
            ->count();

        return [
            'total_stations' => $stations->count(),
            'approved_stations' => $stations->count() - $unapprovedStations,
            'unapproved_stations' => $unapprovedStations,
            'expired_documents' => $expiredDocumentsCount,
            'expiring_soon_documents' => $expiringSoonCount,
            'meter_calibration_warnings' => $meterCalibrationWarnings,
            'unqualified_workforce_records' => $unqualifiedWorkforceCount,
            'open_battery_safety_incidents' => $openBatterySafetyIncidents,
            'swap_stations_missing_recycling_contract' => $swapStationsMissingRecycling,
        ];
    }
}
