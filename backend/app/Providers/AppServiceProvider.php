<?php

namespace App\Providers;

use App\Domain\Agents\Models\Agent;
use App\Domain\Charging\Listeners\HandlePaymentSucceededListener;
use App\Domain\Identity\Policies\AgentPolicy;
use App\Domain\Notifications\Listeners\NotifyOnPaymentFailedListener;
use App\Domain\Notifications\Listeners\NotifyOnPaymentSucceededListener;
use App\Domain\Payments\Events\PaymentFailed;
use App\Domain\Payments\Events\PaymentSucceeded;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        Gate::policy(Agent::class, AgentPolicy::class);
        Event::listen(PaymentSucceeded::class, HandlePaymentSucceededListener::class);
        Event::listen(PaymentSucceeded::class, NotifyOnPaymentSucceededListener::class);
        Event::listen(PaymentFailed::class, NotifyOnPaymentFailedListener::class);
    }
}
