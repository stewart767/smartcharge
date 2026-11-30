<?php

namespace App\Domain\Notifications\Listeners;

use App\Domain\Notifications\Services\NotificationService;
use App\Domain\Payments\Events\PaymentSucceeded;

class NotifyOnPaymentSucceededListener
{
    public function __construct(private readonly NotificationService $notifications) {}

    public function handle(PaymentSucceeded $event): void
    {
        $payment = $event->payment->loadMissing(['customer.user', 'agent.user']);

        if ($payment->customer?->user) {
            $this->notifications->send(
                user: $payment->customer->user,
                type: 'payment_confirmed',
                title: 'Payment Confirmed',
                body: "Your payment of TZS {$payment->amount} ({$payment->reference}) was confirmed.",
                data: [
                    'payment_uuid' => $payment->uuid,
                    'reference'    => $payment->reference,
                    'amount'       => (string) $payment->amount,
                    'provider'     => $payment->provider,
                ],
            );
        }

        if ($payment->agent?->user) {
            $this->notifications->send(
                user: $payment->agent->user,
                type: 'agent_payment_received',
                title: 'Customer Payment Received',
                body: "Payment {$payment->reference} of TZS {$payment->amount} confirmed at your station.",
                data: [
                    'payment_uuid' => $payment->uuid,
                    'reference'    => $payment->reference,
                    'amount'       => (string) $payment->amount,
                ],
            );
        }
    }
}
