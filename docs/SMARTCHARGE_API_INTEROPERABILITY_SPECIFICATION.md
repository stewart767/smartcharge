# SmartCharge Tanzania — Public API & Interoperability Specification
**Date:** 2026-12-02  
**Reference:** EWURA Guidelines Section 4.12.3  
**Status:** `ALREADY IMPLEMENTED AND VERIFIED` (Read-Only Discovery & Availability API) | `REQUIRES EXTERNAL PROVIDER` (Cross-Network Roaming Agreements)

## 1. Endpoints
- `GET /api/v1/public/stations` (optional `?region=`)
- `GET /api/v1/public/stations/{station:uuid}`

## 2. Authentication, Rate Limiting & Audit Logging
- Requires `X-Api-Key` header verified via SHA-256 hash against `api_clients.api_key_hash` (`AuthenticateApiClient` middleware).
- Enforces per-client rate limiting (`rate_limit_per_minute`, default `60/min`, returns HTTP `429` on excess).
- Every request is recorded in `api_request_logs` with `endpoint`, `method`, `status_code`, `ip_address`, and `response_time_ms`.

## 3. Exposed EWURA Section 4.12.3 Fields (Strict Data Minimization)
- `unique_station_id`, `station_uuid`, `station_name`
- `location` (`address`, `region`, `district`, `latitude`, `longitude`)
- `charging_station_operator_name`, `charging_network_provider_name`
- `station_status`, `station_access_information` (`public_access`, `operating_hours`, `accessibility`)
- `number_of_charging_ports` and per-port `port_code`, `connector_type`, `charging_level`, `rated_power_kw`, `real_time_port_status`, `last_status_at`
- `pricing_and_payment` (active tariffs in TZS + payment mode availability)
- **Zero PII / Zero Secrets:** Exposes no customer emails/phones, no agent personal details, and no device keys/secrets.
