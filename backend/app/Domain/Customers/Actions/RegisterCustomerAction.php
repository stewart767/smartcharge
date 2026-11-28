<?php

namespace App\Domain\Customers\Actions;

use App\Domain\Customers\Models\Customer;
use App\Domain\Identity\Enums\UserStatus;
use App\Domain\Identity\Enums\UserType;
use App\Domain\Identity\Models\Role;
use App\Domain\Identity\Models\User;
use App\Domain\Identity\Services\AuditLogger;
use App\Domain\Identity\Services\OtpService;
use Illuminate\Support\Facades\DB;

class RegisterCustomerAction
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
                'user_type' => UserType::Customer,
                'status' => UserStatus::Active,
                'password' => $data['password'],
            ]);

            $user->profile()->create([
                'first_name' => $data['first_name'] ?? null,
                'last_name' => $data['last_name'] ?? null,
                'region' => $data['region'] ?? null,
            ]);

            $customerRole = Role::where('slug', 'customer')->first();
            if ($customerRole) {
                $user->roles()->attach($customerRole->id);
            }

            $customer = Customer::create([
                'user_id' => $user->id,
                'preferred_language' => $data['preferred_language'] ?? 'sw',
                'status' => 'active',
            ]);

            $otp = $this->otpService->generate($user->phone, 'phone_verification', $user);

            $this->auditLogger->log(
                event: 'customer.registered',
                actor: $user,
                auditable: $customer,
                newValues: ['phone' => $user->phone, 'customer_code' => $customer->customer_code],
            );

            return [
                'user' => $user,
                'customer' => $customer,
                'otp' => app()->environment('local', 'testing') ? $otp : null,
            ];
        });
    }
}
