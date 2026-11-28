<?php

use App\Domain\Agents\Enums\AgentStatus;
use App\Domain\Identity\Enums\UserStatus;
use App\Domain\Identity\Enums\UserType;
use App\Domain\Identity\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
});

it('registers a customer and verifies phone with OTP', function () {
    $response = $this->postJson('/api/v1/auth/register/customer', [
        'name' => 'Asha Juma',
        'phone' => '+255712345678',
        'password' => 'SecretPass123!',
        'password_confirmation' => 'SecretPass123!',
        'region' => 'Dar es Salaam',
    ]);

    $response->assertCreated()
        ->assertJsonPath('user.user_type', 'customer')
        ->assertJsonPath('user.phone_verified', false);

    $otp = $response->json('otp_preview');
    expect($otp)->toHaveLength(6);

    $verify = $this->postJson('/api/v1/auth/otp/verify', [
        'phone' => '+255712345678',
        'code' => $otp,
    ]);

    $verify->assertOk();

    $user = User::where('phone', '+255712345678')->first();
    expect($user->phone_verified_at)->not->toBeNull();
});

it('registers an agent in pending status who cannot operate devices yet', function () {
    $response = $this->postJson('/api/v1/auth/register/agent', [
        'name' => 'Baraka Mwamba',
        'phone' => '+255755112233',
        'password' => 'AgentPass123!',
        'password_confirmation' => 'AgentPass123!',
        'business_name' => 'Mwamba EV Hub',
        'region' => 'Arusha',
    ]);

    $response->assertCreated()
        ->assertJsonPath('user.user_type', 'agent')
        ->assertJsonPath('agent.status', AgentStatus::Pending->value);

    $user = User::where('phone', '+255755112233')->first();
    expect($user->agent->canOperateDevices())->toBeFalse();
});

it('logs in via API and retrieves authenticated profile', function () {
    User::create([
        'name' => 'Test Rider',
        'phone' => '+255711000999',
        'user_type' => UserType::Customer,
        'status' => UserStatus::Active,
        'password' => 'RiderPass123!',
    ]);

    $login = $this->postJson('/api/v1/auth/login', [
        'phone' => '+255711000999',
        'password' => 'RiderPass123!',
    ]);

    $login->assertOk()->assertJsonStructure(['token', 'user']);

    $token = $login->json('token');

    $me = $this->withToken($token)->getJson('/api/v1/auth/me');
    $me->assertOk()->assertJsonPath('user.phone', '+255711000999');
});

it('blocks non-admin users from accessing admin dashboard', function () {
    $customer = User::create([
        'name' => 'Regular Customer',
        'phone' => '+255711000111',
        'user_type' => UserType::Customer,
        'status' => UserStatus::Active,
        'password' => 'RiderPass123!',
    ]);

    $this->actingAs($customer)
        ->get('/admin/dashboard')
        ->assertForbidden();
});
