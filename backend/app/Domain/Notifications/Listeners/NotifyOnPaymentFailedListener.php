<?php

namespace App\Domain\Notifications\Listeners;

use App\Domain\Notifications\Services\NotificationService;
use App\Domain\Payments\Events\PaymentFailed;

class NotifyOnPaymentFailedListener
{
    public function __construct(private readonly NotificationService $notifications) {}

    public function handle(PaymentFailed $event): void
    {
        $payment = $event->payment->loadMissing(['customer.user']);

        if ($payment->customer?->user) {
            $this->notifications->send(
                user: $payment->customer->user,
                type: 'payment_failed',
                title: 'Payment Failed',
                body: "Your payment {$payment->reference} of TZS {$payment->amount} could not be completed.",
                data: [
                    'payment_uuid' => $payment->uuid,
                    'reference'    => $payment->reference,
                    'reason'       => $event->reason,
                ],
            );
        }
    }
}
