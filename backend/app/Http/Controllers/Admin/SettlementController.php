<?php

namespace App\Http\Controllers\Admin;

use App\Domain\Settlements\Models\PayoutRequest;
use App\Domain\Settlements\Services\SettlementService;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class SettlementController extends Controller
{
    public function approve(PayoutRequest $payoutRequest, Request $request, SettlementService $service): RedirectResponse
    {
        $service->approveAndSettle($payoutRequest, $request->user());

        return back()->with('success', "Payout {$payoutRequest->reference} settled.");
    }

    public function reject(PayoutRequest $payoutRequest, Request $request, SettlementService $service): RedirectResponse
    {
        $validated = $request->validate([
            'reason' => ['required', 'string', 'max:500'],
        ]);

        $service->rejectWithdrawal($payoutRequest, $request->user(), $validated['reason']);

        return back()->with('success', "Payout {$payoutRequest->reference} rejected.");
    }
}
