<?php

namespace App\Domain\Subscriptions\Services;

use App\Domain\Agents\Models\Agent;
use App\Domain\Devices\Models\AgentBox;
use App\Domain\Subscriptions\Models\Subscription;
use App\Domain\Subscriptions\Models\SubscriptionPlan;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

class SubscriptionService
{
    /**
     * Return all currently active subscription plans.
     */
    public function getActivePlans(): Collection
    {
        return SubscriptionPlan::active()->orderBy('monthly_fee_tzs')->get();
    }

    /**
     * Get the agent's current active subscription (or null).
     */
    public function currentSubscription(Agent $agent): ?Subscription
    {
        return Subscription::with('plan')
            ->where('agent_id', $agent->id)
            ->whereIn('status', [Subscription::STATUS_ACTIVE, Subscription::STATUS_GRACE])
            ->orderByDesc('starts_at')
            ->first();
    }

    /**
     * Subscribe an agent + agent box to a plan.
     * Cancels any existing active subscription first.
     *
     * @throws \RuntimeException if the agent box doesn't belong to this agent.
     */
    public function subscribe(Agent $agent, AgentBox $agentBox, SubscriptionPlan $plan): Subscription
    {
        if ($agentBox->agent_id !== $agent->id) {
            throw new \RuntimeException('Agent Box does not belong to this agent.');
        }

        return DB::transaction(function () use ($agent, $agentBox, $plan): Subscription {
            // Cancel any existing active subscription for this box
            Subscription::where('agent_id', $agent->id)
                ->where('agent_box_id', $agentBox->id)
                ->whereIn('status', [Subscription::STATUS_ACTIVE, Subscription::STATUS_GRACE])
                ->update(['status' => Subscription::STATUS_CANCELLED]);

            $now = now();

            return Subscription::create([
                'agent_id'             => $agent->id,
                'agent_box_id'         => $agentBox->id,
                'subscription_plan_id' => $plan->id,
                'status'               => Subscription::STATUS_ACTIVE,
                'starts_at'            => $now,
                'renews_at'            => $now->copy()->addMonth(),
            ]);
        });
    }

    /**
     * Cancel an active or grace-period subscription.
     *
     * @throws \RuntimeException if not cancellable.
     */
    public function cancel(Subscription $subscription): Subscription
    {
        if (! $subscription->isCancellable()) {
            throw new \RuntimeException("Subscription status '{$subscription->status}' cannot be cancelled.");
        }

        $subscription->update(['status' => Subscription::STATUS_CANCELLED]);
        $subscription->refresh();

        return $subscription;
    }
}
