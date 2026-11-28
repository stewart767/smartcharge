<?php

use App\Domain\Agents\Enums\AgentStatus;
use App\Domain\Agents\Models\Agent;
use App\Domain\Devices\Actions\AssignAgentBoxAction;
use App\Domain\Devices\Actions\DispatchDeviceCommandAction;
use App\Domain\Devices\Actions\RegisterAgentBoxAction;
use App\Domain\Devices\Enums\CommandType;
use App\Domain\Devices\Enums\OnlineStatus;
use App\Domain\Devices\Models\AgentBox;
use App\Domain\Identity\Enums\UserStatus;
use App\Domain\Identity\Enums\UserType;
use App\Domain\Identity\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
});

function makeAgent(AgentStatus $status): Agent
{
    $user = User::create([
        'name' => 'Agent '.uniqid(),
        'phone' => '+2557'.random_int(10000000, 99999999),
        'user_type' => UserType::Agent,
        'status' => UserStatus::Active,
        'password' => 'AgentPass123!',
    ]);

    return Agent::create([
        'user_id' => $user->id,
        'business_name' => 'Station '.uniqid(),
        'region' => 'Dar es Salaam',
        'status' => $status,
    ]);
}

it('provisions an Agent Box with hashed credentials', function () {
    $result = app(RegisterAgentBoxAction::class)->execute([
        'serial_number' => 'SC-TZ-1001',
        'hardware_model' => 'SC-BOX-V1',
    ]);

    /** @var AgentBox $box */
    $box = $result['agent_box'];
    $creds = $result['credentials'];

    expect($box->serial_number)->toBe('SC-TZ-1001');
    expect($box->online_status)->toBe(OnlineStatus::Offline);
    expect(Hash::check($creds['device_secret'], $box->credential->secret_hash))->toBeTrue();
});

it('prevents assigning an Agent Box to a pending agent and allows approved agent', function () {
    $box = app(RegisterAgentBoxAction::class)->execute(['serial_number' => 'SC-TZ-1002'])['agent_box'];
    $pendingAgent = makeAgent(AgentStatus::Pending);
    $approvedAgent = makeAgent(AgentStatus::Approved);

    expect(fn () => app(AssignAgentBoxAction::class)->execute($box, $pendingAgent))
        ->toThrow(ValidationException::class);

    $assigned = app(AssignAgentBoxAction::class)->execute($box, $approvedAgent);
    expect($assigned->agent_id)->toBe($approvedAgent->id);
});

it('authenticates device heartbeat and ingests telemetry', function () {
    $result = app(RegisterAgentBoxAction::class)->execute(['serial_number' => 'SC-TZ-1003']);
    $creds = $result['credentials'];
    $box = $result['agent_box'];

    $this->postJson('/api/v1/iot/heartbeat', [], [
        'X-Device-Key' => $creds['device_key'],
        'X-Device-Secret' => 'wrong-secret',
    ])->assertUnauthorized();

    $this->postJson('/api/v1/iot/heartbeat', [
        'firmware_version' => '1.2.0',
        'charging_status' => 'idle',
    ], [
        'X-Device-Key' => $creds['device_key'],
        'X-Device-Secret' => $creds['device_secret'],
    ])->assertOk()->assertJsonPath('online_status', 'online');

    $this->postJson('/api/v1/iot/telemetry', [
        'voltage' => 230.5,
        'current' => 12.4,
        'power_kw' => 2.85,
        'energy_kwh' => 1.425,
        'duration_seconds' => 1800,
        'temperature_c' => 34.2,
        'charging_status' => 'charging',
    ], [
        'X-Device-Key' => $creds['device_key'],
        'X-Device-Secret' => $creds['device_secret'],
    ])->assertCreated()->assertJsonPath('status', 'recorded');

    $box->refresh();
    expect($box->online_status)->toBe(OnlineStatus::Online);
    expect($box->telemetry()->count())->toBe(1);
});

it('detects stale offline devices via artisan command', function () {
    $box = app(RegisterAgentBoxAction::class)->execute(['serial_number' => 'SC-TZ-1004'])['agent_box'];
    $box->update([
        'online_status' => OnlineStatus::Online,
        'last_communication_at' => now()->subMinutes(10),
    ]);

    $this->artisan('devices:detect-offline')->assertSuccessful();

    $box->refresh();
    expect($box->online_status)->toBe(OnlineStatus::Offline);
    expect($box->events()->where('event_type', 'offline_detected')->exists())->toBeTrue();
});

it('blocks start_charging command without confirmed payment authorization', function () {
    $box = app(RegisterAgentBoxAction::class)->execute(['serial_number' => 'SC-TZ-1005'])['agent_box'];
    $approvedAgent = makeAgent(AgentStatus::Approved);
    app(AssignAgentBoxAction::class)->execute($box, $approvedAgent);

    expect(fn () => app(DispatchDeviceCommandAction::class)->execute(
        $box,
        CommandType::StartCharging,
        [],
        null,
        false,
    ))->toThrow(ValidationException::class);
});
