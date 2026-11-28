<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class SystemSettingsSeeder extends Seeder
{
    public function run(): void
    {
        $settings = [
            [
                'key' => 'revenue_share.company_percentage',
                'value' => '42.00',
                'type' => 'decimal',
                'group' => 'finance',
                'description' => 'Company percentage share of each customer payment',
                'is_public' => false,
            ],
            [
                'key' => 'revenue_share.agent_percentage',
                'value' => '58.00',
                'type' => 'decimal',
                'group' => 'finance',
                'description' => 'Agent gross commission percentage of each customer payment',
                'is_public' => false,
            ],
            [
                'key' => 'tariff.standard_direct_tzs_per_kwh',
                'value' => '630.00',
                'type' => 'decimal',
                'group' => 'tariffs',
                'description' => 'Standard Direct charging rate in TZS per kWh',
                'is_public' => true,
            ],
            [
                'key' => 'tariff.premium_direct_tzs_per_kwh',
                'value' => '926.00',
                'type' => 'decimal',
                'group' => 'tariffs',
                'description' => 'Premium Direct charging rate in TZS per kWh',
                'is_public' => true,
            ],
            [
                'key' => 'tariff.battery_swap_tzs_per_kwh',
                'value' => '1071.00',
                'type' => 'decimal',
                'group' => 'tariffs',
                'description' => 'Battery Swap rate in TZS per kWh',
                'is_public' => true,
            ],
            [
                'key' => 'hardware.agent_box_price_tzs',
                'value' => '250000.00',
                'type' => 'decimal',
                'group' => 'hardware',
                'description' => 'Default Agent Box hardware unit price in TZS',
                'is_public' => true,
            ],
            [
                'key' => 'subscription.monthly_fee_tzs',
                'value' => '5000.00',
                'type' => 'decimal',
                'group' => 'subscriptions',
                'description' => 'Default monthly cloud subscription per Agent Box in TZS',
                'is_public' => true,
            ],
        ];

        foreach ($settings as $setting) {
            DB::table('system_settings')->updateOrInsert(
                ['key' => $setting['key']],
                array_merge($setting, ['updated_at' => now(), 'created_at' => now()])
            );
        }
    }
}
