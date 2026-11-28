<?php

namespace App\Domain\Charging\Listeners;

use App\Domain\Batteries\Models\BatterySwap;
use App\Domain\Batteries\Services\BatterySwapService;
use App\Domain\Charging\Models\ChargingSession;
use App\Domain\Charging\Services\ChargingService;
use App\Domain\Payments\Events\PaymentSucceeded;

class HandlePaymentSucceededListener
{
    public function __construct(
        private readonly ChargingService $chargingService,
        private readonly BatterySwapService $batterySwapService,
    ) {}

    public function handle(PaymentSucceeded $event): void
    {
        $payment = $event->payment;

        if ($payment->payable_type === ChargingSession::class && $payment->payable_id) {
            $session = ChargingSession::find($payment->payable_id);
            if ($session) {
                $this->chargingService->authorizeAfterPayment($session, $payment);
            }
        } elseif ($payment->payable_type === BatterySwap::class && $payment->payable_id) {
            $swap = BatterySwap::find($payment->payable_id);
            if ($swap) {
                $this->batterySwapService->confirmSwapPayment($swap, $payment);
            }
        }
    }
}
