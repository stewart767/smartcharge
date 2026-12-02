<?php

namespace App\Http\Controllers\Admin;

use App\Domain\Batteries\Models\BatteryIncident;
use App\Domain\Compliance\Models\EwuraReportExport;
use App\Domain\Compliance\Models\StationComplianceDocument;
use App\Domain\Compliance\Services\EwuraComplianceService;
use App\Domain\Compliance\Services\EwuraReportingService;
use App\Domain\Incidents\Models\Incident;
use App\Domain\Metering\Models\MeterDevice;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ComplianceController extends Controller
{
    public function index(EwuraComplianceService $complianceService): Response
    {
        return Inertia::render('Admin/Compliance/Index', [
            'summary' => $complianceService->getComplianceDashboardSummary(),
            'documents' => StationComplianceDocument::with('station:id,name,code')
                ->latest()
                ->limit(25)
                ->get()
                ->map(fn (StationComplianceDocument $d) => [
                    'uuid' => $d->uuid,
                    'station_name' => $d->station?->name,
                    'document_type' => $d->document_type,
                    'document_number' => $d->document_number,
                    'issuing_organization' => $d->issuing_organization,
                    'expiry_date' => $d->expiry_date?->toDateString(),
                    'verification_status' => $d->verification_status,
                    'is_expired' => $d->isExpired(),
                ]),
            'meters' => MeterDevice::with('station:id,name')
                ->latest()
                ->limit(20)
                ->get()
                ->map(fn (MeterDevice $m) => [
                    'uuid' => $m->uuid,
                    'meter_serial' => $m->meter_serial,
                    'station_name' => $m->station?->name,
                    'accuracy_class' => $m->accuracy_class,
                    'calibration_expiry_date' => $m->calibration_expiry_date?->toDateString(),
                    'status' => $m->status,
                    'is_expired' => $m->isCalibrationExpired(),
                ]),
            'incidents' => Incident::with('station:id,name')
                ->latest()
                ->limit(20)
                ->get()
                ->map(fn (Incident $i) => [
                    'uuid' => $i->uuid,
                    'reference' => $i->reference,
                    'station_name' => $i->station?->name,
                    'category' => $i->category,
                    'priority' => $i->priority,
                    'status' => $i->status,
                    'created_at' => $i->created_at?->format('Y-m-d H:i'),
                ]),
            'batteryIncidents' => BatteryIncident::with('battery:id,serial_number')
                ->latest()
                ->limit(15)
                ->get()
                ->map(fn (BatteryIncident $b) => [
                    'uuid' => $b->uuid,
                    'battery_serial' => $b->battery?->serial_number,
                    'incident_type' => $b->incident_type,
                    'severity' => $b->severity,
                    'status' => $b->status,
                    'equipment_locked_out' => $b->equipment_locked_out,
                ]),
            'exports' => EwuraReportExport::with('exporter:id,name')
                ->latest('exported_at')
                ->limit(20)
                ->get()
                ->map(fn (EwuraReportExport $e) => [
                    'uuid' => $e->uuid,
                    'report_type' => $e->report_type,
                    'format' => $e->format,
                    'submission_status' => $e->submission_status,
                    'exported_by' => $e->exporter?->name,
                    'exported_at' => $e->exported_at?->format('Y-m-d H:i'),
                ]),
        ]);
    }

    public function generateReport(Request $request, EwuraReportingService $reportingService): RedirectResponse
    {
        $validated = $request->validate([
            'report_type' => ['required', 'in:semi_annual_summary,station_registration,charging_energy,port_availability,uptime,tariffs,battery_inventory,battery_swaps,battery_incidents,meter_calibration,customer_complaints'],
            'format' => ['required', 'in:csv,pdf_html,json'],
        ]);

        $reportingService->generateExport(
            reportType: $validated['report_type'],
            exportedBy: $request->user(),
            format: $validated['format'],
        );

        return back()->with('success', 'EWURA compliance report generated (status: Not Yet Submitted).');
    }

    public function downloadReport(EwuraReportExport $export): StreamedResponse
    {
        return Storage::disk('local')->download($export->file_path);
    }
}
