<?php

namespace App\Http\Controllers\Admin;

use App\Domain\Escrow\Models\Reconciliation;
use App\Domain\Finance\Models\LedgerAccount;
use App\Domain\Finance\Models\LedgerTransaction;
use App\Domain\Finance\Services\LedgerService;
use App\Domain\Settlements\Models\PayoutRequest;
use App\Http\Controllers\Controller;
use Inertia\Inertia;
use Inertia\Response;

class FinanceController extends Controller
{
    public function index(LedgerService $ledgerService): Response
    {
        $ledgerService->ensureSystemAccounts();

        $accounts = LedgerAccount::orderBy('code')
            ->get()
            ->map(fn (LedgerAccount $a) => [
                'uuid' => $a->uuid,
                'code' => $a->code,
                'name' => $a->name,
                'account_type' => $a->account_type->value,
                'category' => $a->category,
                'balance' => $a->balance,
            ]);

        $transactions = LedgerTransaction::with('entries.account:id,code,name')
            ->latest('posted_at')
            ->limit(25)
            ->get()
            ->map(fn (LedgerTransaction $tx) => [
                'uuid' => $tx->uuid,
                'reference' => $tx->reference,
                'transaction_type' => $tx->transaction_type,
                'description' => $tx->description,
                'total_amount' => $tx->total_amount,
                'status' => $tx->status,
                'posted_at' => $tx->posted_at->timezone(config('smartcharge.display_timezone'))->format('Y-m-d H:i:s'),
            ]);

        $payoutRequests = PayoutRequest::with('agent:id,uuid,agent_code,business_name')
            ->latest()
            ->limit(20)
            ->get()
            ->map(fn (PayoutRequest $p) => [
                'uuid' => $p->uuid,
                'reference' => $p->reference,
                'agent_name' => $p->agent?->business_name,
                'agent_code' => $p->agent?->agent_code,
                'amount' => $p->amount,
                'destination_phone' => $p->destination_phone,
                'provider' => $p->provider,
                'status' => $p->status,
                'created_at' => $p->created_at?->timezone(config('smartcharge.display_timezone'))->format('Y-m-d H:i'),
            ]);

        $reconciliations = Reconciliation::with('agent:id,agent_code,business_name')
            ->latest()
            ->limit(15)
            ->get()
            ->map(fn (Reconciliation $r) => [
                'uuid' => $r->uuid,
                'swap_reference' => $r->swap_reference,
                'agent_name' => $r->agent?->business_name,
                'gross_commission' => $r->gross_commission,
                'electricity_cost' => $r->electricity_cost,
                'net_profit_released' => $r->net_profit_released,
                'shortfall_amount' => $r->shortfall_amount,
                'status' => $r->status,
            ]);

        return Inertia::render('Admin/Finance/Index', [
            'accounts' => $accounts,
            'transactions' => $transactions,
            'payoutRequests' => $payoutRequests,
            'reconciliations' => $reconciliations,
        ]);
    }
}
