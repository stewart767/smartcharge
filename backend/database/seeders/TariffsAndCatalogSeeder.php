<?php

namespace Database\Seeders;

use App\Domain\Charging\Models\ChargingTariff;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class TariffsAndCatalogSeeder extends Seeder
{
    public function run(): void
    {
        $tariffs = [
            [
                'service_tier' => 'standard_direct',
                'name' => 'Standard Direct Charging',
                'rate_tzs_per_kwh' => '630.00',
                'grid_cost_tzs_per_kwh' => '357.00',
            ],
            [
                'service_tier' => 'premium_direct',
                'name' => 'Premium Direct Charging',
                'rate_tzs_per_kwh' => '926.00',
                'grid_cost_tzs_per_kwh' => '357.00',
            ],
            [
                'service_tier' => 'battery_swap',
                'name' => 'Battery Swap Service',
                'rate_tzs_per_kwh' => '1071.00',
                'grid_cost_tzs_per_kwh' => '357.00',
            ],
        ];

        foreach ($tariffs as $t) {
            ChargingTariff::updateOrCreate(['service_tier' => $t['service_tier']], $t);
        }

        DB::table('subscription_plans')->updateOrInsert(
            ['code' => 'CLOUD-MONTHLY'],
            [
                'uuid' => (string) Str::uuid(),
                'name' => 'Agent Box Monthly Cloud & 4G',
                'monthly_fee_tzs' => config('smartcharge.subscriptions.default_monthly_fee_tzs', '5000.00'),
                'grace_period_days' => config('smartcharge.subscriptions.default_grace_period_days', 7),
                'is_active' => true,
                'updated_at' => now(),
                'created_at' => now(),
            ],
        );

        DB::table('hardware_products')->updateOrInsert(
            ['sku' => 'SC-AGENT-BOX-V1'],
            [
                'uuid' => (string) Str::uuid(),
                'name' => 'SmartCharge Agent Box Unit',
                'unit_price_tzs' => config('smartcharge.hardware.default_agent_box_price_tzs', '250000.00'),
                'stock_quantity' => 50,
                'warranty_months' => 12,
                'is_active' => true,
                'updated_at' => now(),
                'created_at' => now(),
            ],
        );
    }
}
