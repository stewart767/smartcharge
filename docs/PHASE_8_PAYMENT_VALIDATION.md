# SmartCharge Tanzania — Phase 8C Payment Validation

**Date:** 2026-11-30

---

## 1. Payment Gateway Architecture

```
PaymentService (Domain)
    ↓
PaymentGatewayManager (Infrastructure)
    ├── MpesaGatewayAdapter
    ├── MixxGatewayAdapter
    └── AirtelMoneyGatewayAdapter
```

Each adapter implements `PaymentGatewayInterface`:
- `initiatePayment(Payment): PaymentInitiationResult`
- `verifyWebhookSignature(Request): bool`
- `parseWebhook(Request): WebhookParsedData`
- `supportsRefunds(): bool`
- `refund(Payment, amount, reason): RefundResult`

---

## 2. Payment Flow Verification

| Step | Verification | Test Coverage |
|------|-------------|---------------|
| 1. Initiation | Idempotent via `idempotency_key` | `MobileMoneyPaymentTest` |
| 2. STK Push / USSD | Gateway-specific, returns `PaymentInitiationResult` | Adapter unit tests |
| 3. Webhook receipt | All callbacks stored (even invalid signatures) | `MobileMoneyPaymentTest` |
| 4. Signature verification | HMAC validation before processing | `MobileMoneyPaymentTest` |
| 5. Duplicate webhook rejection | `PaymentWebhook.idempotency_key` unique constraint | SC-004 |
| 6. Payment state transition | Only non-terminal payments updated | `PaymentService::handleWebhook()` |
| 7. `PaymentSucceeded` event | Dispatched after confirmed payment | `ChargingAndSwapFlowTest` |
| 8. Payment expiry | `payments:expire-stale` artisan command | E2E test |
| 9. Refund processing | Reversal with balance guard | `MobileMoneyPaymentTest` |
| 10. Failed payment guard | Never authorizes charging | SC-014 |

---

## 3. Payment Expiry Command

```bash
# Expire pending payments past their expires_at timestamp
php artisan payments:expire-stale

# Dry run (report only)
php artisan payments:expire-stale --dry-run
```

**Recommended scheduler:**
```php
Schedule::command('payments:expire-stale')->everyFiveMinutes();
```

---

## 4. Required `.env` Variables (Per Provider)

### M-Pesa (Vodacom Tanzania)
```env
MPESA_API_URL=https://openapi.m-pesa.com/sandbox
MPESA_API_KEY=                    # Sandbox API key (do NOT use production)
MPESA_PUBLIC_KEY=                 # Sandbox public key
MPESA_SERVICE_PROVIDER_CODE=     # Sandbox short code
MPESA_WEBHOOK_SECRET=            # HMAC secret for webhook verification
PAYMENTS_MPESA_ENABLED=true
```

### Mixx by Tigo
```env
MIXX_API_URL=https://sandbox.mixxpay.co.tz/api
MIXX_CLIENT_ID=                  # Sandbox client ID
MIXX_CLIENT_SECRET=              # Sandbox client secret
MIXX_WEBHOOK_SECRET=             # HMAC secret
PAYMENTS_MIXX_ENABLED=true
```

### Airtel Money Tanzania
```env
AIRTEL_API_URL=https://openapiuat.airtel.africa
AIRTEL_CLIENT_ID=                # Sandbox client ID
AIRTEL_CLIENT_SECRET=            # Sandbox client secret
AIRTEL_WEBHOOK_SECRET=           # HMAC secret
PAYMENTS_AIRTEL_ENABLED=true
```

> **⚠️ WARNING:** Never use production credentials in sandbox/development environments. All payment adapters check for the presence of API keys and return mock responses when keys are empty.

---

## 5. Sandbox Testing Checklist

| Provider | Test | Expected | Verified |
|----------|------|----------|----------|
| M-Pesa | Initiate payment | Returns `accepted: true` | ⬜ Needs sandbox creds |
| M-Pesa | Webhook success | Updates payment to `Succeeded` | ⬜ Needs sandbox creds |
| M-Pesa | Webhook failure | Updates payment to `Failed` | ⬜ Needs sandbox creds |
| M-Pesa | Duplicate webhook | Returns 200, no duplicate | ✅ Verified in tests |
| Mixx | Initiate payment | Returns `accepted: true` | ⬜ Needs sandbox creds |
| Airtel | Initiate payment | Returns `accepted: true` | ⬜ Needs sandbox creds |
| All | Stale payment expiry | Marks as `Expired` | ✅ Verified in tests |
| All | Invalid signature | Returns 401, stores webhook | ✅ Verified in tests |
