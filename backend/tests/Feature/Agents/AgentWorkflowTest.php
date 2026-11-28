<?php

use App\Domain\Agents\Enums\AgentStatus;
use App\Domain\Agents\Models\Agent;
use App\Domain\Identity\Enums\UserStatus;
use App\Domain\Identity\Enums\UserType;
use App\Domain\Identity\Models\Role;
use App\Domain\Identity\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
});

function createAdminUser(): User
{
    $admin = User::create([
        'name' => 'Platform Admin',
        'phone' => '+255700000099',
        'email' => 'ops@smartcharge.co.tz',
        'user_type' => UserType::Admin,
        'status' => UserStatus::Active,
        'password' => 'AdminPass123!',
    ]);
    $admin->roles()->attach(Role::where('slug', 'super-admin')->first());

    return $admin;
}

function createPendingAgent(): Agent
{
    $user = User::create([
        'name' => 'Neema Ally',
        'phone' => '+255766445566',
        'user_type' => UserType::Agent,
        'status' => UserStatus::Active,
        'password' => 'AgentPass123!',
    ]);

    return Agent::create([
        'user_id' => $user->id,
        'business_name' => 'Kariakoo Power Station',
        'region' => 'Dar es Salaam',
        'status' => AgentStatus::Pending,
    ]);
}

it('allows admin to approve and suspend an agent with audit logging', function () {
    $admin = createAdminUser();
    $agent = createPendingAgent();

    expect($agent->canOperateDevices())->toBeFalse();

    $this->actingAs($admin)
        ->post("/admin/agents/{$agent->uuid}/approve")
        ->assertRedirect();

    $agent->refresh();
    expect($agent->status)->toBe(AgentStatus::Approved);
    expect($agent->approved_by)->toBe($admin->id);
    expect($agent->canOperateDevices())->toBeTrue();

    $this->actingAs($admin)
        ->post("/admin/agents/{$agent->uuid}/suspend", [
            'reason' => 'Compliance inspection required',
        ])
        ->assertRedirect();

    $agent->refresh();
    expect($agent->status)->toBe(AgentStatus::Suspended);
    expect($agent->canOperateDevices())->toBeFalse();
});

it('prevents non-admin from approving an agent', function () {
    $agent = createPendingAgent();

    $this->actingAs($agent->user)
        ->post("/admin/agents/{$agent->uuid}/approve")
        ->assertForbidden();
});
