# SmartCharge Tanzania — Phase 8D Financial Audit

**Date:** 2026-11-30

---

## 1. Financial Architecture Verification

### 1.1 Double-Entry Ledger Engine

| Property | Implementation | Verified |
|----------|---------------|----------|
| Balanced transactions | `LedgerService::post()` enforces `totalDebits === totalCredits` | ✅ SC-015 |
| BCMath-only arithmetic | `MoneyMath` helper with `bcadd`, `bcsub`, `bcmul`, `bccomp` | ✅ |
| No floating-point | All amounts stored as `DECIMAL(16,2)` or `DECIMAL(12,4)` | ✅ |
| Idempotent posting | `LedgerTransaction.idempotency_key` unique constraint | ✅ SC-009 |
| Transaction reversal | `LedgerService::reverse()` creates contra-entries | ✅ SC-012 |
| Account balance tracking | Running `balance` on `LedgerAccount` updated with each entry | ✅ |

### 1.2 Revenue Sharing Model

| Split | Percentage | Source |
|-------|------------|--------|
| Company (SmartCharge) | 42% | `system_settings.revenue_share.company_percentage` |
| Agent | 58% | `system_settings.revenue_share.agent_percentage` |

**Rounding:** Company share calculated first via `bcmul`, agent share = `total - company_share` (guarantees exact total).

**Verified calculation (8580 TZS):**
- Company: 8580 × 0.42 = 3603.60 TZS ✅
- Agent: 8580 - 3603.60 = 4976.40 TZS ✅
- Sum: 3603.60 + 4976.40 = 8580.00 TZS ✅

### 1.3 Electricity Cost Deduction

- Grid cost per kWh stored on `ChargingTariff.grid_cost_tzs_per_kwh`
- Deducted from agent's available balance after revenue split
- Shortfall (electricity > agent commission) is calculated but doesn't crash — produces negative `agent_net_profit` (SC-010 verified)

### 1.4 Escrow for Battery Swaps

| Phase | Service Method | Idempotency Key |
|-------|---------------|-----------------|
| Hold | `EscrowService::holdSwapCommission()` | `escrow_hold:{swapReference}` |
| Release | `EscrowService::reconcileSwapRecharge()` | `recon:{swapReference}` |

- Hold: Credits escrow ledger account, debits payment clearing
- Release: Debits escrow, credits electricity cost + agent available balance
- Shortfall detection: If electricity cost > held escrow, status = `manual_review`

---

## 2. Financial Test Scenarios

| # | Scenario | Test | Status |
|---|----------|------|--------|
| F1 | 42/58 split on direct charging payment | `FinancialEngineTest` | ✅ Pass |
| F2 | Electricity deduction from agent commission | `FinancialEngineTest` | ✅ Pass |
| F3 | Idempotent payment allocation (duplicate guard) | SC-009, `FinancialEngineTest` | ✅ Pass |
| F4 | Agent wallet credited correctly | E2E test | ✅ Pass |
| F5 | Ledger balanced after allocation | SC-015 | ✅ Pass |
| F6 | Unbalanced transaction rejected | SC-015 | ✅ Pass |
| F7 | Reversal creates contra-entries | SC-012 | ✅ Pass |
| F8 | Reversed transaction marked as `reversed` | SC-012 | ✅ Pass |
| F9 | Electricity shortfall (cost > commission) | SC-010 | ✅ Pass |
| F10 | Escrow hold for battery swap | `EscrowAndSettlementTest` | ✅ Pass |
| F11 | Escrow release with electricity deduction | `EscrowAndSettlementTest` | ✅ Pass |
| F12 | Duplicate escrow reconciliation prevented | `EscrowAndSettlementTest` | ✅ Pass |
| F13 | Settlement payout request | `EscrowAndSettlementTest` | ✅ Pass |
| F14 | Complete charging flow with revenue allocation | E2E test | ✅ Pass |

---

## 3. System Account Registry

| Code | Name | Type | Purpose |
|------|------|------|---------|
| `PAY-CLR-001` | Mobile Money Payment Clearing | Asset | Receives customer payments |
| `COMP-REV-001` | SmartCharge Company Revenue (42%) | Revenue | Company's share |
| `ELEC-COST-001` | Grid Electricity Cost Recovery | Expense | Electricity deductions |
| `REFUND-001` | Refunds & Reversals | Expense | Customer refund tracking |
| `SETTLE-001` | Agent Payout Settlement Clearing | Liability | Settlement processing |
| `AGT-COMM-{id}` | Agent Commission | Liability | Per-agent commission tracking |
| `AGT-AVAIL-{id}` | Agent Available Balance | Liability | Agent withdrawable balance |
| `AGT-ESCROW-{id}` | Agent Virtual Escrow | Liability | Swap escrow holds |
