<?php

namespace App\Domain\Charging\Services;

use App\Domain\Charging\Models\ChargingReading;
use App\Domain\Charging\Models\ChargingSession;
use App\Domain\Charging\Models\ChargingTariff;
use App\Domain\Customers\Models\Customer;
use App\Domain\Devices\Actions\DispatchDeviceCommandAction;
use App\Domain\Devices\Enums\CommandType;
use App\Domain\Devices\Models\AgentBox;
use App\Domain\Finance\Services\RevenueShareService;
use App\Domain\Finance\Support\MoneyMath;
use App\Domain\Payments\Enums\PaymentStatus;
use App\Domain\Payments\Models\Payment;
use App\Domain\Payments\Services\PaymentService;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ChargingService
{
    public function __construct(
        private readonly PaymentService $paymentService,
        private readonly DispatchDeviceCommandAction $commandAction,
        private readonly RevenueShareService $revenueShareService,
    ) {}

    public function quote(string $serviceTier, string $targetKwh): array
    {
        $tariff = ChargingTariff::where('service_tier', $serviceTier)
            ->where('is_active', true)
            ->firstOrFail();

        $rawAmount = bcmul((string) $targetKwh, (string) $tariff->rate_tzs_per_kwh, 4);
        $amountTzs = MoneyMath::roundHalfUp($rawAmount, 2);

        return [
            'tariff' => $tariff,
            'target_kwh' => number_format((float) $targetKwh, 4, '.', ''),
            'quoted_amount_tzs' => $amountTzs,
        ];
    }

    public function initiateSession(
        Customer $customer,
        AgentBox $agentBox,
        string $serviceTier,
        string $targetKwh,
        string $provider,
        string $phoneNumber,
        string $idempotencyKey,
    ): ChargingSession {
        if (! $agentBox->agent || ! $agentBox->agent->canOperateDevices()) {
            throw ValidationException::withMessages([
                'device' => 'This Agent Box is not assigned to an approved active agent.',
            ]);
        }

        if (! in_array($serviceTier, ['standard_direct', 'premium_direct'], true)) {
            throw ValidationException::withMessages([
                'service_tier' => 'Invalid direct charging tier.',
            ]);
        }

        $quote = $this->quote($serviceTier, $targetKwh);

        return DB::transaction(function () use (
            $customer,
            $agentBox,
            $serviceTier,
            $quote,
            $provider,
            $phoneNumber,
            $idempotencyKey,
        ): ChargingSession {
            $session = ChargingSession::create([
                'customer_id' => $customer->id,
                'agent_id' => $agentBox->agent_id,
                'agent_box_id' => $agentBox->id,
                'tariff_id' => $quote['tariff']->id,
                'service_tier' => $serviceTier,
                'target_kwh' => $quote['target_kwh'],
                'quoted_amount_tzs' => $quote['quoted_amount_tzs'],
                'status' => 'pending_payment',
            ]);

            $payment = $this->paymentService->initiate([
                'customer_id' => $customer->id,
                'agent_id' => $agentBox->agent_id,
                'payable_type' => ChargingSession::class,
                'payable_id' => $session->id,
                'provider' => $provider,
                'phone_number' => $phoneNumber,
                'amount' => $quote['quoted_amount_tzs'],
                'idempotency_key' => $idempotencyKey,
            ]);

            $session->update(['payment_id' => $payment->id]);

            return $session->fresh(['payment', 'tariff']);
        });
    }

    public function authorizeAfterPayment(ChargingSession $session, Payment $payment): ChargingSession
    {
        if ($payment->status !== PaymentStatus::Succeeded) {
            throw ValidationException::withMessages([
                'payment' => 'Cannot authorize charging session without confirmed payment.',
            ]);
        }

        if ($session->status !== 'pending_payment') {
            return $session;
        }

        return DB::transaction(function () use ($session): ChargingSession {
            $session->update([
                'status' => 'authorized',
                'started_at' => now(),
            ]);

            $this->commandAction->execute(
                agentBox: $session->agentBox,
                commandType: CommandType::StartCharging,
                payload: [
                    'session_reference' => $session->reference,
                    'target_kwh' => $session->target_kwh,
                ],
                actor: null,
                paymentConfirmed: true,
            );

            return $session->fresh();
        });
    }

    public function completeSession(ChargingSession $session, string $actualEnergyKwh, array $readingData = []): array
    {
        if ($session->status === 'completed') {
            return ['session' => $session, 'allocation' => null];
        }

        $session->loadMissing(['tariff', 'agent', 'payment']);

        return DB::transaction(function () use ($session, $actualEnergyKwh, $readingData): array {
            ChargingReading::create([
                'charging_session_id' => $session->id,
                'agent_box_id' => $session->agent_box_id,
                'energy_kwh' => $actualEnergyKwh,
                'power_kw' => $readingData['power_kw'] ?? 0,
                'voltage' => $readingData['voltage'] ?? 0,
                'current' => $readingData['current'] ?? 0,
                'is_verified' => true,
                'recorded_at' => now(),
            ]);

            $rawElecCost = bcmul((string) $actualEnergyKwh, (string) $session->tariff->grid_cost_tzs_per_kwh, 4);
            $electricityCost = MoneyMath::roundHalfUp($rawElecCost, 2);

            $session->update([
                'actual_energy_kwh' => $actualEnergyKwh,
                'actual_electricity_cost_tzs' => $electricityCost,
                'status' => 'completed',
                'ended_at' => now(),
            ]);

            $allocation = $this->revenueShareService->allocateDirectPayment(
                agent: $session->agent,
                paymentAmount: (string) $session->quoted_amount_tzs,
                paymentReference: $session->payment?->reference ?? $session->reference,
                electricityCost: $electricityCost,
            );

            return [
                'session' => $session->fresh(),
                'allocation' => $allocation,
            ];
        });
    }
}
