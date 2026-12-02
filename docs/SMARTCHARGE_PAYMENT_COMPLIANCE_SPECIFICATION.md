# SmartCharge Tanzania — Payment Compliance Specification
**Date:** 2026-12-02  
**Status:** `ALREADY IMPLEMENTED AND VERIFIED` (Ledger, Mobile Money Core, Agent-Assisted Cash, Card Interface) | `REQUIRES EXTERNAL PROVIDER` (Live Sandbox Creds & Card Gateway) | `REQUIRES EWURA CLARIFICATION` (Mobile Money Recognition)

## 1. Financial Engine Protection (42% / 58% Split)
- Existing BCMath double-entry ledger (`LedgerService`, `RevenueShareService`, `MoneyMath`, `EscrowService`, `SettlementService`) is **100% preserved untouched**.
- Revenue split: **42% Company (`COMP-REV-001`) / 58% Agent (`AGT-AVAIL-{id}`)** calculated on gross payment amount with exact remainder subtraction; grid electricity cost (`357 TZS/kWh` default) is deducted from the agent's allocation/escrow. Zero floating-point arithmetic is used.

## 2. EWURA Dual-Mode Payment Implementation
| Payment Mode | Implementation | Classification |
|---|---|---|
| **Mobile Money (M-Pesa, Mixx, Airtel)** | Preserved `PaymentService` + HMAC webhook verification + deduplication + expiry | `PARTIALLY IMPLEMENTED` (`REQUIRES EXTERNAL PROVIDER` for live sandbox/prod creds) |
| **Agent-Assisted Cash** | `POST /api/v1/payments/sessions/{uuid}/cash` -> `DualModePaymentService::confirmCashPayment()` creates auditable `cash_payment_transactions` with unique `CASH-*` receipt, dispatches `PaymentSucceeded`, and supports admin reconciliation | `ALREADY IMPLEMENTED AND VERIFIED` |
| **Credit / Debit Card** | `POST /api/v1/payments/sessions/{uuid}/card` + `CardPaymentGatewayInterface` + `UnconfiguredCardGatewayAdapter` + `card_payment_transactions`. Explicitly refuses to fake confirmation until a PCI-DSS acquirer is integrated | `REQUIRES EXTERNAL PROVIDER` |
