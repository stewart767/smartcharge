<?php

namespace App\Domain\Agents\Actions;

use App\Domain\Agents\Enums\AgentStatus;
use App\Domain\Agents\Models\Agent;
use App\Domain\Agents\Models\AgentStation;
use App\Domain\Stations\Enums\ComplianceStatus;
use App\Domain\Identity\Enums\UserStatus;
use App\Domain\Identity\Enums\UserType;
use App\Domain\Identity\Models\Role;
use App\Domain\Identity\Models\User;
use App\Domain\Identity\Services\AuditLogger;
use App\Domain\Identity\Services\OtpService;
use Illuminate\Support\Facades\DB;

class RegisterAgentAction
{
    public function __construct(
        private readonly OtpService $otpService,
        private readonly AuditLogger $auditLogger,
    ) {}

    public function execute(array $data): array
    {
        return DB::transaction(function () use ($data): array {
            $user = User::create([
                'name' => $data['name'],
                'phone' => $data['phone'],
                'email' => $data['email'] ?? null,
                'user_type' => UserType::Agent,
                'status' => UserStatus::Active,
                'password' => $data['password'],
            ]);

            $user->profile()->create([
                'first_name' => $data['first_name'] ?? null,
                'last_name' => $data['last_name'] ?? null,
                'national_id' => $data['nida_number'] ?? null,
                'region' => $data['region'],
                'district' => $data['district'] ?? null,
                'ward' => $data['ward'] ?? null,
                'address' => $data['address'] ?? null,
            ]);

            $agentRole = Role::where('slug', 'agent')->first();
            if ($agentRole) {
                $user->roles()->attach($agentRole->id);
            }

            $agent = Agent::create([
                'user_id' => $user->id,
                'business_name' => $data['business_name'],
                'tin_number' => $data['tin_number'] ?? null,
                'nida_number' => $data['nida_number'] ?? null,
                'region' => $data['region'],
                'district' => $data['district'] ?? null,
                'ward' => $data['ward'] ?? null,
                'status' => AgentStatus::Pending,
            ]);

            AgentStation::create([
                'agent_id' => $agent->id,
                'name' => $agent->business_name,
                'station_owner' => $user->name,
                'cpo_name' => $agent->business_name,
                'region' => $agent->region,
                'district' => $agent->district,
                'ward' => $agent->ward,
                'address' => $data['address'] ?? $agent->region,
                'contact_phone' => $user->phone,
                'contact_email' => $user->email,
                'station_category' => 'public_charging',
                'is_public' => true,
                'operational_status' => 'inactive',
                'compliance_status' => ComplianceStatus::Draft,
                'safety_status' => 'safe',
                'is_active' => true,
            ]);

            $otp = $this->otpService->generate($user->phone, 'phone_verification', $user);

            $this->auditLogger->log(
                event: 'agent.registered',
                actor: $user,
                auditable: $agent,
                newValues: [
                    'agent_code' => $agent->agent_code,
                    'business_name' => $agent->business_name,
                    'status' => AgentStatus::Pending->value,
                ],
            );

            return [
                'user' => $user,
                'agent' => $agent,
                'otp' => app()->environment('local', 'testing') ? $otp : null,
            ];
        });
    }
}
