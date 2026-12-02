<?php

use App\Domain\Agents\Enums\AgentStatus;
use App\Domain\Agents\Models\Agent;
use App\Domain\Agents\Models\AgentStation;
use App\Domain\Batteries\Models\Battery;
use App\Domain\Batteries\Models\RecyclingCompany;
use App\Domain\Batteries\Models\RecyclingContract;
use App\Domain\Batteries\Services\BatterySafetyService;
use App\Domain\Batteries\Services\BatterySwapService;
use App\Domain\Charging\Models\ChargingSession;
use App\Domain\Charging\Services\ChargingService;
use App\Domain\Compliance\Models\StationComplianceDocument;
use App\Domain\Compliance\Models\StationInspection;
use App\Domain\Compliance\Models\WorkforceQualification;
use App\Domain\Compliance\Services\EwuraComplianceService;
use App\Domain\Compliance\Services\EwuraReportingService;
use App\Domain\Customers\Models\Customer;
use App\Domain\Devices\Actions\RegisterAgentBoxAction;
use App\Domain\Devices\Enums\OnlineStatus;
use App\Domain\Devices\Services\SmartChargingService;
use App\Domain\Identity\Enums\UserType;
use App\Domain\Identity\Models\User;
use App\Domain\Metering\Models\MeterDevice;
use App\Domain\Metering\Services\MeteringService;
use App\Domain\PublicApi\Models\ApiClient;
use App\Domain\Stations\Enums\ComplianceStatus;
use App\Domain\Stations\Enums\PortStatus;
use App\Domain\Stations\Models\ChargingPort;
use App\Domain\Stations\Services\UptimeAnalyticsService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Database\Seeders\SystemSettingsSeeder;
use Database\Seeders\TariffsAndCatalogSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->seed([
        RolesAndPermissionsSeeder::class,
        SystemSettingsSeeder::class,
        TariffsAndCatalogSeeder::class,
    ]);
});

function createPhase8Actors(): array
{
    $admin = User::create([
        'name' => 'EWURA Compliance Admin',
        'email' => 'ewura.admin.'.uniqid().'@smartcharge.co.tz',
        'phone' => '+255700'.rand(100000, 999999),
        'password' => bcrypt('password123'),
        'user_type' => UserType::Admin,
        'status' => 'active',
    ]);

    $agentUser = User::create([
        'name' => 'Kinondoni Agent',
        'email' => 'agent.'.uniqid().'@smartcharge.co.tz',
        'phone' => '+255711'.rand(100000, 999999),
        'password' => bcrypt('password123'),
        'user_type' => UserType::Agent,
        'status' => 'active',
    ]);

    $agent = Agent::create([
        'user_id' => $agentUser->id,
        'business_name' => 'Kinondoni EV Hub',
        'region' => 'Dar es Salaam',
        'status' => AgentStatus::Approved,
        'approved_by' => $admin->id,
        'approved_at' => now(),
    ]);

    $customerUser = User::create([
        'name' => 'Amina Driver',
        'email' => 'customer.'.uniqid().'@smartcharge.co.tz',
        'phone' => '+255722'.rand(100000, 999999),
        'password' => bcrypt('password123'),
        'user_type' => UserType::Customer,
        'status' => 'active',
    ]);

    $customer = Customer::create([
        'user_id' => $customerUser->id,
        'preferred_language' => 'sw',
        'status' => 'active',
    ]);

    return compact('admin', 'agentUser', 'agent', 'customerUser', 'customer');
}

it('enforces EWURA station compliance approval gate and blocks unapproved public stations from charging', function (): void {
    extract(createPhase8Actors());

    $station = AgentStation::create([
        'agent_id' => $agent->id,
        'name' => 'Masaki Super Hub',
        'region' => 'Dar es Salaam',
        'district' => 'Kinondoni',
        'address' => 'Haile Selassie Rd',
        'latitude' => -6.7520,
        'longitude' => 39.2790,
        'is_public' => true,
        'supports_battery_swap' => true,
        'compliance_status' => ComplianceStatus::Draft,
        'operational_status' => 'operational',
        'safety_status' => 'safe',
        'is_active' => true,
    ]);

    $registered = app(RegisterAgentBoxAction::class)->execute(['serial_number' => 'SC-EWURA-001', 'hardware_model' => 'SC-BOX-V2']);
    $box = $registered['agent_box'];
    $box->update([
        'agent_id' => $agent->id,
        'station_id' => $station->id,
        'online_status' => OnlineStatus::Online,
    ]);

    $port = ChargingPort::create([
        'station_id' => $station->id,
        'agent_box_id' => $box->id,
        'label' => 'Bay 1 - Type 2',
        'connector_type' => 'Type2',
        'charging_level' => 'AC_Level2',
        'rated_power_kw' => 22.00,
        'status' => PortStatus::Available,
        'safety_status' => 'safe',
    ]);

    // 1. Unapproved station cannot be approved without mandatory evidence
    $complianceService = app(EwuraComplianceService::class);
    expect(fn () => $complianceService->approveStation($station, $admin))
        ->toThrow(ValidationException::class);

    // 2. Unapproved public station must NEVER report reliably available or allow charging
    expect($port->isReliablyAvailable())->toBeFalse();

    $qrRes = $this->actingAs($customerUser, 'sanctum')
        ->postJson('/api/v1/charging/qr/resolve', ['qr_code' => $port->qr_code_token])
        ->assertOk();
    expect($qrRes->json('data.can_start_charging'))->toBeFalse();
    expect($qrRes->json('data.agent_box'))->not->toHaveKey('secret_hash');

    expect(fn () => app(ChargingService::class)->initiateSession(
        $customer, $box, 'standard_direct', '5', 'mpesa', '+255712000111', 'unapproved-test-1', $port
    ))->toThrow(ValidationException::class);

    // 3. Upload & verify mandatory documents, inspection, workforce, and recycling contract
    foreach (EwuraComplianceService::MANDATORY_DOCUMENT_TYPES as $docType) {
        StationComplianceDocument::create([
            'station_id' => $station->id,
            'document_type' => $docType,
            'document_number' => 'DOC-'.strtoupper($docType),
            'issuing_organization' => 'EWURA / TANESCO',
            'issue_date' => now()->subMonths(2),
            'expiry_date' => now()->addYear(),
            'file_path' => "compliance/{$docType}.pdf",
            'verification_status' => 'verified',
            'verified_by' => $admin->id,
            'verified_at' => now(),
        ]);
    }

    StationInspection::create([
        'station_id' => $station->id,
        'inspection_type' => 'commissioning',
        'inspector_name' => 'Eng. Juma Mwangi',
        'inspector_license' => 'ERB-12345',
        'result' => 'passed',
        'conducted_date' => now()->subWeek(),
        'recorded_by' => $admin->id,
    ]);

    WorkforceQualification::create([
        'station_id' => $station->id,
        'agent_id' => $agent->id,
        'person_name' => 'Hassan Fundi',
        'role_title' => 'Licensed Electrician',
        'qualification_type' => 'ewura_electrical_license',
        'certificate_number' => 'EWURA-EL-998',
        'issuing_body' => 'EWURA',
        'expiry_date' => now()->addYears(2),
        'verification_status' => 'verified',
        'verified_by' => $admin->id,
        'verified_at' => now(),
    ]);

    $recycler = RecyclingCompany::create([
        'name' => 'GreenCycle Tanzania Ltd',
        'license_number' => 'NEMC-RC-2026-01',
        'is_active' => true,
    ]);

    RecyclingContract::create([
        'station_id' => $station->id,
        'recycling_company_id' => $recycler->id,
        'contract_number' => 'RC-CTR-001',
        'start_date' => now()->subMonth(),
        'end_date' => now()->addYear(),
        'verification_status' => 'verified',
        'verified_by' => $admin->id,
        'verified_at' => now(),
    ]);

    // 4. Now station can be approved and becomes reliably available
    $approved = $complianceService->approveStation($station->fresh(), $admin, 'All evidence verified.');
    expect($approved->compliance_status)->toBe(ComplianceStatus::Approved);
    expect($port->fresh()->isReliablyAvailable())->toBeTrue();

    // 5. Customer discovery map returns station with available port
    $this->actingAs($customerUser, 'sanctum')
        ->getJson('/api/v1/stations?available_only=1&battery_swap=1&q=Masaki')
        ->assertOk()
        ->assertJsonPath('data.0.name', 'Masaki Super Hub')
        ->assertJsonPath('data.0.availability.available_ports', 1);
});

it('supports dual-mode cash confirmation, rejects unconfigured card payments, and allows authorized stop charging', function (): void {
    extract(createPhase8Actors());

    $registered = app(RegisterAgentBoxAction::class)->execute(['serial_number' => 'SC-CASH-001', 'hardware_model' => 'SC-BOX-V1']);
    $box = $registered['agent_box'];
    $box->update(['agent_id' => $agent->id, 'online_status' => OnlineStatus::Online]);

    $session = app(ChargingService::class)->initiateSession(
        $customer, $box, 'standard_direct', '5', 'mpesa', '+255712000111', 'sess-dual-1'
    );

    // Unconfigured card payment must fail honestly (never fake confirmation)
    $this->actingAs($customerUser, 'sanctum')
        ->postJson("/api/v1/payments/sessions/{$session->uuid}/card", [
            'idempotency_key' => 'card-attempt-1',
        ])
        ->assertStatus(422);

    // Agent-assisted Cash confirmation succeeds and authorizes charging
    $this->actingAs($agentUser, 'sanctum')
        ->postJson("/api/v1/payments/sessions/{$session->uuid}/cash", [
            'idempotency_key' => 'cash-confirm-1',
            'notes' => 'Received cash at kiosk',
        ])
        ->assertCreated()
        ->assertJsonPath('payment_status', 'succeeded');

    expect($session->fresh()->status)->toBe('authorized');

    // Unrelated customer cannot view or stop someone else's session
    $otherCustomer = User::create([
        'name' => 'Other Customer',
        'email' => 'other.'.uniqid().'@smartcharge.co.tz',
        'phone' => '+255733'.rand(100000, 999999),
        'password' => bcrypt('password123'),
        'user_type' => UserType::Customer,
        'status' => 'active',
    ]);
    Customer::create(['user_id' => $otherCustomer->id, 'status' => 'active']);

    $this->actingAs($otherCustomer, 'sanctum')
        ->postJson("/api/v1/charging/sessions/{$session->uuid}/stop")
        ->assertForbidden();

    // Owner customer can stop session
    $this->actingAs($customerUser, 'sanctum')
        ->postJson("/api/v1/charging/sessions/{$session->uuid}/stop", ['reason' => 'user_done'])
        ->assertOk()
        ->assertJsonPath('status', 'stopping');
});

it('enforces ±1% metering accuracy, flags abnormal readings, and keeps immutable correction audit trail', function (): void {
    extract(createPhase8Actors());

    $station = AgentStation::create([
        'agent_id' => $agent->id,
        'name' => 'Upanga Station',
        'region' => 'Dar es Salaam',
        'address' => 'Ali Hassan Mwinyi Rd',
    ]);

    $meter = MeterDevice::create([
        'station_id' => $station->id,
        'meter_serial' => 'MTR-TZ-001',
        'manufacturer' => 'Schneider',
        'model' => 'iEM3155',
        'tolerance_pct' => 1.00,
        'calibration_expiry_date' => now()->addYear(),
    ]);

    $metering = app(MeteringService::class);

    // Calibration within ±1% passes
    $calOk = $metering->recordCalibration($meter, [
        'calibration_date' => now()->toDateString(),
        'expiry_date' => now()->addYear()->toDateString(),
        'certificate_number' => 'TBS-CAL-001',
        'accredited_lab' => 'TBS Metrology Lab',
        'measured_error_pct' => 0.45,
    ], $admin);
    expect($calOk->within_tolerance)->toBeTrue();

    // Normal reading is verified
    $r1 = $metering->recordReading($meter->fresh(), ['energy_kwh' => '120.5000', 'reading_type' => 'periodic']);
    expect($r1->verification_status)->toBe('verified');

    // Negative reading is flagged as anomaly
    $rBad = $metering->recordReading($meter->fresh(), ['energy_kwh' => '-5.0000', 'reading_type' => 'periodic']);
    expect($rBad->verification_status)->toBe('flagged_anomaly');

    // Correction creates a new immutable audit record without altering original
    $correction = $metering->correctReading($rBad, '125.0000', $admin, 'Verified against physical sub-meter photo');
    expect($correction->corrects_reading_id)->toBe($rBad->id);
    expect((float) $rBad->fresh()->energy_kwh)->toBe(-5.0);

    // Out-of-tolerance calibration (>1%) marks meter faulted
    $calFail = $metering->recordCalibration($meter->fresh(), [
        'calibration_date' => now()->toDateString(),
        'expiry_date' => now()->addYear()->toDateString(),
        'certificate_number' => 'TBS-CAL-002',
        'accredited_lab' => 'TBS Metrology Lab',
        'measured_error_pct' => 1.75,
    ], $admin);
    expect($calFail->within_tolerance)->toBeFalse();
    expect($meter->fresh()->status)->toBe('faulted');
});

it('enforces smart charging hardware capability check and controlled offline sync with duplicate rejection', function (): void {
    extract(createPhase8Actors());

    $registered = app(RegisterAgentBoxAction::class)->execute(['serial_number' => 'SC-SMART-001', 'hardware_model' => 'SC-BOX-V2']);
    $box = $registered['agent_box'];
    $key = $registered['credentials']['device_key'];
    $secret = $registered['credentials']['device_secret'];
    $box->update(['agent_id' => $agent->id, 'supports_power_control' => false, 'supports_offline_mode' => true]);

    // 1. Hardware without power control must reject modulation (never simulate success)
    $smart = app(SmartChargingService::class);
    expect(fn () => $smart->executeControlCommand($box, $admin, 'set_power_limit', ['power_limit_kw' => 7.0]))
        ->toThrow(ValidationException::class);

    // 2. Enable hardware support -> command succeeds
    $box->update(['supports_power_control' => true]);
    $cmd = $smart->executeControlCommand($box->fresh(), $admin, 'set_power_limit', ['power_limit_kw' => 7.0]);
    expect($cmd->execution_result)->toBe('sent');
    expect((float) $box->fresh()->current_power_limit_kw)->toBe(7.0);

    // 3. Offline sync accepts signed event and rejects duplicate
    $sig = hash_hmac('sha256', 'EVT-OFF-001|session_end|4.5', $key);
    $payload = [
        'events' => [[
            'local_event_id' => 'EVT-OFF-001',
            'event_type' => 'session_end',
            'energy_kwh' => 4.5,
            'signature' => $sig,
            'occurred_at' => now()->subMinutes(10)->toIso8601String(),
        ]],
    ];

    $this->withHeaders(['X-Device-Key' => $key, 'X-Device-Secret' => $secret])
        ->postJson('/api/v1/iot/offline-sync', $payload)
        ->assertOk()
        ->assertJsonPath('accepted', 1)
        ->assertJsonPath('duplicates_rejected', 0);

    // Duplicate replay rejected
    $this->withHeaders(['X-Device-Key' => $key, 'X-Device-Secret' => $secret])
        ->postJson('/api/v1/iot/offline-sync', $payload)
        ->assertOk()
        ->assertJsonPath('accepted', 0)
        ->assertJsonPath('duplicates_rejected', 1);
});

it('quarantines batteries on BMS thermal warning, blocks unsafe swaps, and tracks safety incidents & EWURA reports', function (): void {
    extract(createPhase8Actors());

    $station = AgentStation::create([
        'agent_id' => $agent->id,
        'name' => 'Kariakoo Swap Hub',
        'region' => 'Dar es Salaam',
        'address' => 'Msimbazi St',
        'compliance_status' => ComplianceStatus::Approved,
        'operational_status' => 'operational',
        'safety_status' => 'safe',
        'is_active' => true,
        'is_public' => true,
    ]);

    $battery = Battery::create([
        'serial_number' => 'BAT-LFP-9001',
        'manufacturer' => 'CATL',
        'chemistry' => 'LFP',
        'agent_id' => $agent->id,
        'station_id' => $station->id,
        'capacity_kwh' => 3.50,
        'state_of_charge_pct' => 95,
        'health_pct' => 96,
        'status' => 'available',
        'safety_state' => 'available',
    ]);

    // Thermal runaway warning (>=60C) automatically quarantines battery
    $safety = app(BatterySafetyService::class);
    $res = $safety->ingestBmsTelemetry($battery, [
        'temperature_c' => 64.5,
        'soc_pct' => 92,
        'soh_pct' => 95,
    ]);

    expect($res['battery']->safety_state)->toBe('quarantined');
    expect($res['incident'])->not->toBeNull();
    expect($res['incident']->severity)->toBe('critical');

    // Unsafe quarantined battery is rejected from swap
    expect(fn () => app(BatterySwapService::class)->initiateSwap(
        $customer, $battery->fresh(), null, '6500', 'mpesa', '+255712000111', 'unsafe-swap-1'
    ))->toThrow(ValidationException::class);

    // Customer safety incident locks out station
    $this->actingAs($customerUser, 'sanctum')
        ->postJson('/api/v1/incidents', [
            'category' => 'safety_concern',
            'priority' => 'critical',
            'description' => 'Sparking observed at connector bay 2.',
            'station_uuid' => $station->uuid,
        ])
        ->assertCreated();

    expect($station->fresh()->safety_status)->toBe('locked_out');

    // EWURA semi-annual report export generated with generated_not_submitted status
    $export = app(EwuraReportingService::class)->generateExport('semi_annual_summary', $admin, 'csv');
    expect($export->submission_status)->toBe('generated_not_submitted');
    expect(\Illuminate\Support\Facades\Storage::disk('local')->exists($export->file_path))->toBeTrue();
});

it('exposes EWURA 4.12.3 Public API with API key auth, audit logging, and zero PII', function (): void {
    extract(createPhase8Actors());

    $station = AgentStation::create([
        'agent_id' => $agent->id,
        'name' => 'Posta Public Fast Charge',
        'region' => 'Dar es Salaam',
        'district' => 'Ilala',
        'address' => 'Samora Ave',
        'latitude' => -6.8160,
        'longitude' => 39.2894,
        'compliance_status' => ComplianceStatus::Approved,
        'operational_status' => 'operational',
        'safety_status' => 'safe',
        'is_active' => true,
        'is_public' => true,
    ]);

    $port = ChargingPort::create([
        'station_id' => $station->id,
        'label' => 'DC Bay 1',
        'connector_type' => 'CCS2',
        'charging_level' => 'DC_Fast',
        'rated_power_kw' => 60.00,
        'status' => PortStatus::Available,
        'safety_status' => 'safe',
    ]);
    $port->transitionStatus(PortStatus::Charging, 'Test uptime log');
    $port->transitionStatus(PortStatus::Available, 'Test uptime log');

    $uptime = app(UptimeAnalyticsService::class)->calculateForStation($station->id);
    expect($uptime['meets_ewura_98_target'])->toBeTrue();

    // Missing API key -> 401
    $this->getJson('/api/v1/public/stations')->assertUnauthorized();

    // Valid API key -> 200 with EWURA 4.12.3 fields and zero PII
    $issued = ApiClient::issueKey('EWURA Portal', 'EWURA', $admin);
    $response = $this->withHeader('X-Api-Key', $issued['plain_api_key'])
        ->getJson('/api/v1/public/stations')
        ->assertOk()
        ->assertJsonPath('standard_alignment', 'EWURA-2026-4.12.3')
        ->assertJsonPath('data.0.unique_station_id', $station->code)
        ->assertJsonPath('data.0.number_of_charging_ports', 1);

    $body = $response->getContent();
    expect($body)->not->toContain($customerUser->email);
    expect($body)->not->toContain($agentUser->phone);
    expect($issued['client']->requestLogs()->count())->toBe(1);

    // Admin NOC & Compliance routes accessible to admin, forbidden to customer
    $this->actingAs($admin)->get('/admin/dashboard')->assertOk();
    $this->actingAs($admin)->get('/admin/stations')->assertOk();
    $this->actingAs($admin)->get('/admin/compliance')->assertOk();
    $this->actingAs($customerUser)->get('/admin/compliance')->assertForbidden();
});
