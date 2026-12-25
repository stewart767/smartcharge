# SmartCharge Tanzania — Partner & External System Integration API Guide

This guide explains how external systems (ERP, CRM, analytics, partner apps) integrate with SmartCharge Tanzania to securely read **Agent**, **Client (Customer)**, **Station**, and **Charging Session** information.

---

## 1. Key Files
- **API Routes File:** `backend/routes/integrations.php` (mounted under `/api/v1/integrations`)
- **Controller:** `backend/app/Http/Controllers/Api/V1/PartnerIntegrationController.php`
- **Auth & Scope Middleware:** `backend/app/Http/Middleware/AuthenticateApiClient.php`
- **OpenAPI 3.0 Spec (importable into Postman / Swagger):** `docs/SMARTCHARGE_INTEGRATION_API.yaml`
- **Key Issuer Command:** `php artisan api-client:issue`

---

## 2. Issuing a Scoped Integration API Key

Run this command in `backend/`:

```bash
php artisan api-client:issue "Partner CRM" "SmartCharge Partner Ltd" --scopes=agents:read,clients:read,stations:read,sessions:read --rate-limit=120
```

Available scopes:
- `agents:read` — Read agent profiles, stations, devices, and wallet summaries
- `clients:read` — Read client/customer profiles, vehicles, and recent charging sessions
- `stations:read` — Read charging station registry
- `sessions:read` — Read charging sessions

> **Security Note:** Standard EWURA public API keys (`stations:read`, `availability:read`, `pricing:read`) are **automatically blocked (HTTP 403)** from accessing `/integrations/agents` and `/integrations/clients`. Passwords, tokens, OTP hashes, and device secrets are never exposed on any endpoint.

---

## 3. Endpoints & Examples

Send your issued key in the `X-Api-Key` header:

### List Agents
```bash
curl -H "Accept: application/json" \
     -H "X-Api-Key: YOUR_INTEGRATION_KEY" \
     "http://127.0.0.1:8010/api/v1/integrations/agents?region=Dar%20es%20Salaam&per_page=25"
```

### Get Single Agent Detail
```bash
curl -H "Accept: application/json" \
     -H "X-Api-Key: YOUR_INTEGRATION_KEY" \
     "http://127.0.0.1:8010/api/v1/integrations/agents/{agent_uuid}"
```

### List Clients (Customers)
```bash
curl -H "Accept: application/json" \
     -H "X-Api-Key: YOUR_INTEGRATION_KEY" \
     "http://127.0.0.1:8010/api/v1/integrations/clients?status=active&per_page=25"
```

### Get Single Client Detail
```bash
curl -H "Accept: application/json" \
     -H "X-Api-Key: YOUR_INTEGRATION_KEY" \
     "http://127.0.0.1:8010/api/v1/integrations/clients/{client_uuid}"
```

### Incremental Sync (`updated_since`)
Pass `?updated_since=2026-12-01T00:00:00Z` on `/agents`, `/clients`, or `/sessions` to fetch only records updated since your last sync.
