<?php

namespace Database\Seeders;

use App\Domain\Identity\Enums\UserStatus;
use App\Domain\Identity\Enums\UserType;
use App\Domain\Identity\Models\Role;
use App\Domain\Identity\Models\User;
use Illuminate\Database\Seeder;

class AdminUserSeeder extends Seeder
{
    public function run(): void
    {
        $admin = User::updateOrCreate(
            ['phone' => '+255700000001'],
            [
                'name' => 'SmartCharge Super Admin',
                'email' => 'admin@smartcharge.co.tz',
                'email_verified_at' => now(),
                'phone_verified_at' => now(),
                'user_type' => UserType::Admin,
                'status' => UserStatus::Active,
                'password' => 'Admin@SmartCharge2026!',
            ]
        );

        $superAdminRole = Role::where('slug', 'super-admin')->first();
        if ($superAdminRole) {
            $admin->roles()->syncWithoutDetaching([$superAdminRole->id]);
        }
    }
}
