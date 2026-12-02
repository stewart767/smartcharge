<?php

namespace App\Domain\Batteries\Services;

use App\Domain\Batteries\Models\Battery;
use App\Domain\Batteries\Models\BatteryMovement;
use App\Domain\Batteries\Models\BatteryRecharge;
use App\Domain\Batteries\Models\BatterySwap;
use App\Domain\Charging\Models\ChargingTariff;
use App\Domain\Customers\Models\Customer;
use App\Domain\Devices\Models\AgentBox;
use App\Domain\Devices\Models\DeviceTelemetry;
use App\Domain\Escrow\Services\EscrowService;
use App\Domain\Finance\Support\MoneyMath;
use App\Domain\Payments\Enums\PaymentStatus;
use App\Domain\Payments\Models\Payment;
use App\Domain\Payments\Services\PaymentService;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class BatterySwapService
{
    public function __construct(
        private readonly PaymentService $paymentService,
        private readonly EscrowService $escrowService,
    ) {}

    public function initiateSwap(
        Customer $customer,
        Battery $issuedBattery,
        ?Battery $returnedBattery,
        string $amountTzs,
        string $provider,
        string $phoneNumber,
        string $idempotencyKey,
    ): BatterySwap {
        if ($issuedBattery->status !== 'available' || ! $issuedBattery->agent || ! $issuedBattery->agent->canOperateDevices()) {
            throw ValidationException::withMessages([
                'issued_battery' => 'Selected battery is not available for swap.',
            ]);
        }

        if (! $issuedBattery->isSafeForSwap()) {
            throw ValidationException::withMessages([
                'issued_battery' => 'Selected battery failed safety/health checks and cannot be issued for swapping.',
            ]);
        }

        $normalizedAmount = MoneyMath::normalize($amountTzs);

        return DB::transaction(function () use (
            $customer,
            $issuedBattery,
            $returnedBattery,
            $normalizedAmount,
            $provider,
            $phoneNumber,
            $idempotencyKey,
        ): BatterySwap {
            $swap = BatterySwap::create([
                'customer_id' => $customer->id,
                'agent_id' => $issuedBattery->agent_id,
                'station_id' => $issuedBattery->station_id,
                'issued_battery_id' => $issuedBattery->id,
                'returned_battery_id' => $returnedBattery?->id,
                'amount_tzs' => $normalizedAmount,
                'issued_soc_pct' => $issuedBattery->state_of_charge_pct,
                'issued_soh_pct' => $issuedBattery->health_pct,
                'returned_soc_pct' => $returnedBattery?->state_of_charge_pct,
                'returned_soh_pct' => $returnedBattery?->health_pct,
                'status' => 'pending_payment',
            ]);

            $payment = $this->paymentService->initiate([
                'customer_id' => $customer->id,
                'agent_id' => $issuedBattery->agent_id,
                'payable_type' => BatterySwap::class,
                'payable_id' => $swap->id,
                'provider' => $provider,
                'phone_number' => $phoneNumber,
                'amount' => $normalizedAmount,
                'idempotency_key' => $idempotencyKey,
            ]);

            $swap->update(['payment_id' => $payment->id]);

            return $swap->fresh(['payment']);
        });
    }

    public function confirmSwapPayment(BatterySwap $swap, Payment $payment): BatterySwap
    {
        if ($payment->status !== PaymentStatus::Succeeded) {
            throw ValidationException::withMessages([
                'payment' => 'Swap payment is not confirmed.',
            ]);
        }

        if ($swap->status !== 'pending_payment') {
            return $swap;
        }

        return DB::transaction(function () use ($swap): BatterySwap {
            $swap->loadMissing(['agent', 'issuedBattery', 'returnedBattery']);

            $swap->issuedBattery->update(['status' => 'in_use']);
            BatteryMovement::create([
                'battery_id' => $swap->issued_battery_id,
                'from_status' => 'available',
                'to_status' => 'in_use',
                'reference' => $swap->reference,
                'notes' => 'Issued to customer on battery swap',
            ]);

            if ($swap->returnedBattery) {
                $oldStatus = $swap->returnedBattery->status;
                $swap->returnedBattery->update(['status' => 'depleted', 'agent_id' => $swap->agent_id]);
                BatteryMovement::create([
                    'battery_id' => $swap->returned_battery_id,
                    'from_status' => $oldStatus,
                    'to_status' => 'depleted',
                    'reference' => $swap->reference,
                    'notes' => 'Returned depleted battery awaiting recharge',
                ]);
            }

            $swap->update([
                'status' => 'swapped',
                'swapped_at' => now(),
            ]);

            $this->escrowService->holdSwapCommission(
                $swap->agent,
                (string) $swap->amount_tzs,
                $swap->reference,
            );

            return $swap->fresh();
        });
    }

    public function startRecharge(BatterySwap $swap, AgentBox $agentBox): BatteryRecharge
    {
        if ($swap->status !== 'swapped' || ! $swap->returned_battery_id) {
            throw ValidationException::withMessages([
                'swap' => 'Swap must be in swapped status with a returned depleted battery.',
            ]);
        }

        return DB::transaction(function () use ($swap, $agentBox): BatteryRecharge {
            $swap->update(['status' => 'recharging']);
            $swap->returnedBattery->update(['status' => 'charging']);

            return BatteryRecharge::create([
                'battery_swap_id' => $swap->id,
                'battery_id' => $swap->returned_battery_id,
                'agent_box_id' => $agentBox->id,
                'status' => 'charging',
                'started_at' => now(),
            ]);
        });
    }

    public function completeRecharge(BatteryRecharge $recharge, string $energyKwh): array
    {
        if ($recharge->status === 'completed') {
            return ['recharge' => $recharge, 'reconciliation' => null];
        }

        $recharge->loadMissing(['swap.agent', 'battery']);
        $tariff = ChargingTariff::where('service_tier', 'battery_swap')->first();
        $gridRate = $tariff ? (string) $tariff->grid_cost_tzs_per_kwh : '357.00';

        return DB::transaction(function () use ($recharge, $energyKwh, $gridRate): array {
            $telemetry = DeviceTelemetry::create([
                'agent_box_id' => $recharge->agent_box_id,
                'voltage' => '230.00',
                'current' => '10.00',
                'power_kw' => '2.3000',
                'energy_kwh' => $energyKwh,
                'duration_seconds' => 3600,
                'charging_status' => 'idle',
                'recorded_at' => now(),
            ]);

            $rawCost = bcmul((string) $energyKwh, $gridRate, 4);
            $electricityCost = MoneyMath::roundHalfUp($rawCost, 2);

            $recharge->update([
                'energy_kwh' => $energyKwh,
                'electricity_cost_tzs' => $electricityCost,
                'status' => 'completed',
                'completed_at' => now(),
            ]);

            $recharge->battery->update([
                'status' => 'available',
                'state_of_charge_pct' => 100,
            ]);

            $reconciliation = $this->escrowService->reconcileSwapRecharge(
                agent: $recharge->swap->agent,
                swapReference: $recharge->swap->reference,
                rechargeReference: $recharge->reference,
                electricityCost: $electricityCost,
                verifiedReadingId: $telemetry->id,
            );

            $recharge->swap->update([
                'status' => 'reconciled',
                'reconciled_at' => now(),
            ]);

            return [
                'recharge' => $recharge->fresh(),
                'reconciliation' => $reconciliation,
            ];
        });
    }
}
