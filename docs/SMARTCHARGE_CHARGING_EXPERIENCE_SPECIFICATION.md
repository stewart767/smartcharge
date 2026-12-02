# SmartCharge Tanzania — Charging Experience Specification
**Date:** 2026-12-02  
**Status:** `ALREADY IMPLEMENTED AND VERIFIED` (Backend APIs & Flutter Core Flows) | `REQUIRES HARDWARE SUPPORT` (Live kW/Meter Streaming from Physical Agent Boxes)

## 1. Customer Discovery & Station Details
- `GET /api/v1/stations`: Search by query (`q`), region, city, GPS coordinates + radius; filter by `available_only`, `ac_only`, `dc_only`, `standard_charging`, `premium_charging`, `battery_swap`, `connector_type`, `max_price_tzs`, `operating_status`.
- `GET /api/v1/stations/{station:uuid}`: Full station details, per-port live availability, tariffs, accessibility & safety metadata, and Google/Apple Maps navigation URLs.
- Flutter `ExploreStationsScreen` provides live search, filter chips, availability indicators, port-level detail bottom sheet, and direct incident reporting.

## 2. QR Resolution & Anti-Tampering
- `POST /api/v1/charging/qr/resolve`: Resolves `charging_ports.qr_code_token` or `agent_boxes.qr_code_payload`, never exposes device secrets/credentials, checks station EWURA approval, port safety, availability, and returns active tariffs.
- `ChargingService::initiateSession()` enforces station/port ownership matching to prevent cross-station QR manipulation.

## 3. Live Charging, Secure Stop & History
- `GET /api/v1/charging/sessions/{session:uuid}`: Strictly scoped to the owning customer, assigned agent, or admin; returns live power (kW), delivered kWh, elapsed seconds, estimated cost (BCMath), and payment status.
- `POST /api/v1/charging/sessions/{session:uuid}/stop`: Backend-authorized stop command dispatching `StopCharging` to the Agent Box and transitioning the port to `finishing`.
- Flutter `LiveChargingScreen` displays live power/kWh/amount telemetry, Stop Charging CTA, Report Problem button, and post-session receipt modal.
