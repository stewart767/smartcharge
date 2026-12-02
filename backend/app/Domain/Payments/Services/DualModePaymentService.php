<?php

namespace App\Domain\Payments\Services;

use App\Domain\Agents\Models\Agent;
use App\Domain\Charging\Models\ChargingSession;
use App\Domain\Finance\Support\MoneyMath;
use App\Domain\Identity\Models\User;
use App\Domain\Payments\Enums\PaymentStatus;
use App\Domain\Payments\Events\PaymentSucceeded;
use App\Domain\Payments\Models\CardPaymentTransaction;
use App\Domain\Payments\Models\CashPaymentTransaction;
use App\Domain\Payments\Models\Payment;
use App\Infrastructure\Payments\Contracts\CardPaymentGatewayInterface;
use App\Infrastructure\Payments\UnconfiguredCardGatewayAdapter;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class DualModePaymentService
{
    private readonly CardPaymentGatewayInterface $cardGateway;

    public function __construct(?CardPaymentGatewayInterface $cardGateway = null)
    {
        $this->cardGateway = $cardGateway ?? new UnconfiguredCardGatewayAdapter();
    }

    /**
     * EWURA Section 4.6: Auditable agent-assisted cash payment workflow with confirmation and reconciliation.
     */
    public function confirmCashPayment(
        Agent $agent,
        User $receivedBy,
        ChargingSession $session,
        string $idempotencyKey,
        ?string $notes = null,
    ): CashPaymentTransaction {
        if ($session->agent_id !== $agent->id) {
            throw ValidationException::withMessages([
                'session' => 'Agent cannot confirm cash payment for another agent\'s session.',
            ]);
        }

        $existingPayment = Payment::where('idempotency_key', $idempotencyKey)->first();
        if ($existingPayment) {
            $existingCash = CashPaymentTransaction::where('payment_id', $existingPayment->id)->first();
            if ($existingCash) {
                return $existingCash;
            }
        }

        $amount = MoneyMath::normalize((string) $session->quoted_amount_tzs);
        if (! MoneyMath::isPositive($amount)) {
            throw ValidationException::withMessages([
                'amount' => 'Session amount must be positive.',
            ]);
        }

        return DB::transaction(function () use ($agent, $receivedBy, $session, $amount, $idempotencyKey, $notes): CashPaymentTransaction {
            $payment = Payment::create([
                'idempotency_key' => $idempotencyKey,
                'customer_id' => $session->customer_id,
                'agent_id' => $agent->id,
                'payable_type' => ChargingSession::class,
                'payable_id' => $session->id,
                'provider' => 'cash',
                'phone_number' => $session->customer?->user?->phone ?? 'CASH',
                'amount' => $amount,
                'currency' => config('smartcharge.currency', 'TZS'),
                'status' => PaymentStatus::Succeeded,
                'provider_reference' => 'CASH-'.strtoupper(substr(md5($idempotencyKey), 0, 10)),
                'initiated_at' => now(),
                'confirmed_at' => now(),
                'metadata' => ['payment_mode' => 'cash', 'received_by_user_id' => $receivedBy->id],
            ]);

            $session->update(['payment_id' => $payment->id]);

            $cashTx = CashPaymentTransaction::create([
                'payment_id' => $payment->id,
                'station_id' => $session->agentBox?->station_id,
                'agent_id' => $agent->id,
                'received_by_user_id' => $receivedBy->id,
                'amount_tzs' => $amount,
                'reconciliation_status' => 'confirmed',
                'notes' => $notes,
            ]);

            PaymentSucceeded::dispatch($payment->fresh());

            return $cashTx->fresh(['payment']);
        });
    }

    public function reconcileCashPayment(CashPaymentTransaction $cashTx, User $admin, ?string $notes = null): CashPaymentTransaction
    {
        $cashTx->update([
            'reconciliation_status' => 'reconciled',
            'reconciled_by' => $admin->id,
            'reconciled_at' => now(),
            'notes' => $notes ?? $cashTx->notes,
        ]);

        return $cashTx->fresh();
    }

    /**
     * EWURA Section 4.6: Card payment interface — never fakes card confirmation when unconfigured.
     */
    public function initiateCardPayment(
        ChargingSession $session,
        string $idempotencyKey,
        array $cardContext = [],
    ): CardPaymentTransaction {
        $amount = MoneyMath::normalize((string) $session->quoted_amount_tzs);

        return DB::transaction(function () use ($session, $amount, $idempotencyKey, $cardContext): CardPaymentTransaction {
            $payment = Payment::firstOrCreate(
                ['idempotency_key' => $idempotencyKey],
                [
                    'customer_id' => $session->customer_id,
                    'agent_id' => $session->agent_id,
                    'payable_type' => ChargingSession::class,
                    'payable_id' => $session->id,
                    'provider' => 'card',
                    'phone_number' => $session->customer?->user?->phone ?? 'CARD',
                    'amount' => $amount,
                    'currency' => config('smartcharge.currency', 'TZS'),
                    'status' => PaymentStatus::Initiated,
                    'initiated_at' => now(),
                ]
            );

            $result = $this->cardGateway->chargeCard($payment, $cardContext);

            $cardTx = CardPaymentTransaction::create([
                'payment_id' => $payment->id,
                'gateway_name' => $this->cardGateway->gatewayName(),
                'authorization_code' => $result['authorization_code'],
                'card_brand' => $result['card_brand'],
                'card_last4' => $result['card_last4'],
                'amount_tzs' => $amount,
                'status' => $result['status'],
                'provider_reference' => $result['provider_reference'],
                'failure_reason' => $result['accepted'] ? null : $result['message'],
            ]);

            if (! $result['accepted']) {
                $payment->update([
                    'status' => PaymentStatus::Failed,
                    'failure_reason' => $result['message'],
                ]);

                throw ValidationException::withMessages([
                    'card' => $result['message'],
                ]);
            }

            $payment->update([
                'status' => PaymentStatus::Succeeded,
                'provider_reference' => $result['provider_reference'],
                'confirmed_at' => now(),
            ]);

            $session->update(['payment_id' => $payment->id]);
            PaymentSucceeded::dispatch($payment->fresh());

            return $cardTx->fresh(['payment']);
        });
    }
}
