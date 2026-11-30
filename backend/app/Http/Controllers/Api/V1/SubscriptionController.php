<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\Devices\Models\AgentBox;
use App\Domain\Subscriptions\Models\Subscription;
use App\Domain\Subscriptions\Models\SubscriptionPlan;
use App\Domain\Subscriptions\Services\SubscriptionService;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SubscriptionController extends Controller
{
    public function __construct(private readonly SubscriptionService $subscriptions) {}

    /**
     * GET /api/v1/subscriptions/plans
     * List all active subscription plans (public — no auth required for plan discovery).
     */
    public function plans(): JsonResponse
    {
        $plans = $this->subscriptions->getActivePlans()->map(fn (SubscriptionPlan $p) => [
            'uuid'               => $p->uuid,
            'code'               => $p->code,
            'name'               => $p->name,
            'monthly_fee_tzs'    => $p->monthly_fee_tzs,
            'grace_period_days'  => $p->grace_period_days,
        ]);

        return response()->json(['data' => $plans]);
    }

    /**
     * POST /api/v1/subscriptions/subscribe
     * Subscribe agent's device to a plan.
     */
    public function subscribe(Request $request): JsonResponse
    {
        $user = $request->user();
        $agent = $user->agent;

        if (! $agent) {
            return response()->json(['message' => 'Agent profile not found.'], 403);
        }

        $validated = $request->validate([
            'plan_uuid'      => ['required', 'string', 'exists:subscription_plans,uuid'],
            'agent_box_uuid' => ['required', 'string', 'exists:agent_boxes,uuid'],
        ]);

        $plan     = SubscriptionPlan::where('uuid', $validated['plan_uuid'])->firstOrFail();
        $agentBox = AgentBox::where('uuid', $validated['agent_box_uuid'])->firstOrFail();

        try {
            $subscription = $this->subscriptions->subscribe($agent, $agentBox, $plan);
        } catch (\RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json([
            'message'      => 'Subscription created successfully.',
            'subscription' => $this->formatSubscription($subscription->load('plan')),
        ], 201);
    }

    /**
     * GET /api/v1/subscriptions/current
     * Return the agent's current active subscription.
     */
    public function current(Request $request): JsonResponse
    {
        $agent = $request->user()->agent;

        if (! $agent) {
            return response()->json(['message' => 'Agent profile not found.'], 403);
        }

        $sub = $this->subscriptions->currentSubscription($agent);

        if (! $sub) {
            return response()->json(['subscription' => null]);
        }

        return response()->json(['subscription' => $this->formatSubscription($sub)]);
    }

    /**
     * POST /api/v1/subscriptions/cancel
     * Cancel the agent's current active subscription.
     */
    public function cancel(Request $request): JsonResponse
    {
        $agent = $request->user()->agent;

        if (! $agent) {
            return response()->json(['message' => 'Agent profile not found.'], 403);
        }

        $validated = $request->validate([
            'subscription_uuid' => ['required', 'string', 'exists:subscriptions,uuid'],
        ]);

        $subscription = Subscription::where('uuid', $validated['subscription_uuid'])
            ->where('agent_id', $agent->id)
            ->firstOrFail();

        try {
            $subscription = $this->subscriptions->cancel($subscription);
        } catch (\RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json([
            'message'      => 'Subscription cancelled.',
            'subscription' => $this->formatSubscription($subscription),
        ]);
    }

    // ─── Helpers ─────────────────────────────────────────────────────────────

    private function formatSubscription(Subscription $s): array
    {
        return [
            'uuid'               => $s->uuid,
            'status'             => $s->status,
            'starts_at'          => $s->starts_at?->toIso8601String(),
            'renews_at'          => $s->renews_at?->toIso8601String(),
            'plan'               => $s->plan ? [
                'uuid'            => $s->plan->uuid,
                'code'            => $s->plan->code,
                'name'            => $s->plan->name,
                'monthly_fee_tzs' => $s->plan->monthly_fee_tzs,
            ] : null,
        ];
    }
}
