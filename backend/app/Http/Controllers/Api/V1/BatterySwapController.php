<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\Batteries\Models\Battery;
use App\Domain\Batteries\Models\BatteryRecharge;
use App\Domain\Batteries\Models\BatterySwap;
use App\Domain\Batteries\Services\BatterySwapService;
use App\Domain\Devices\Models\AgentBox;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class BatterySwapController extends Controller
{
    public function initiate(Request $request, BatterySwapService $swapService): JsonResponse
    {
        $customer = $request->user()->customer;
        if (! $customer) {
            return response()->json(['message' => 'Customer profile required.'], 403);
        }

        $validated = $request->validate([
            'issued_battery_uuid' => ['required', 'exists:batteries,uuid'],
            'returned_battery_uuid' => ['nullable', 'exists:batteries,uuid'],
            'amount_tzs' => ['required', 'numeric', 'min:100'],
            'provider' => ['required', 'in:mpesa,mixx,airtel'],
            'phone_number' => ['required', 'string', 'max:20'],
            'idempotency_key' => ['required', 'string', 'max:120'],
        ]);

        $issued = Battery::where('uuid', $validated['issued_battery_uuid'])->firstOrFail();
        $returned = isset($validated['returned_battery_uuid'])
            ? Battery::where('uuid', $validated['returned_battery_uuid'])->firstOrFail()
            : null;

        $swap = $swapService->initiateSwap(
            customer: $customer,
            issuedBattery: $issued,
            returnedBattery: $returned,
            amountTzs: (string) $validated['amount_tzs'],
            provider: $validated['provider'],
            phoneNumber: $validated['phone_number'],
            idempotencyKey: $validated['idempotency_key'],
        );

        return response()->json([
            'swap_uuid' => $swap->uuid,
            'reference' => $swap->reference,
            'status' => $swap->status,
            'payment_reference' => $swap->payment?->reference,
        ], 201);
    }

    public function startRecharge(BatterySwap $swap, Request $request, BatterySwapService $swapService): JsonResponse
    {
        $validated = $request->validate([
            'agent_box_uuid' => ['required', 'exists:agent_boxes,uuid'],
        ]);

        $box = AgentBox::where('uuid', $validated['agent_box_uuid'])->firstOrFail();
        $recharge = $swapService->startRecharge($swap, $box);

        return response()->json([
            'recharge_uuid' => $recharge->uuid,
            'reference' => $recharge->reference,
            'status' => $recharge->status,
        ], 201);
    }

    public function completeRecharge(BatteryRecharge $recharge, Request $request, BatterySwapService $swapService): JsonResponse
    {
        $validated = $request->validate([
            'energy_kwh' => ['required', 'numeric', 'min:0.1', 'max:50'],
        ]);

        $result = $swapService->completeRecharge($recharge, (string) $validated['energy_kwh']);

        return response()->json([
            'recharge_uuid' => $result['recharge']->uuid,
            'status' => $result['recharge']->status,
            'electricity_cost_tzs' => $result['recharge']->electricity_cost_tzs,
            'reconciliation_status' => $result['reconciliation']?->status,
            'net_profit_released' => $result['reconciliation']?->net_profit_released,
        ]);
    }
}
