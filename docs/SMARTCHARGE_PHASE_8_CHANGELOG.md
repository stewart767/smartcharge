# SmartCharge Tanzania — Phase 8 Changelog
**Date:** 2026-12-02  
**Scope:** Tesla-Inspired Customer Experience & EWURA Regulatory Compliance (April 2026 Guidelines)

## Database (5 Reversible Migrations)
- `2026_12_02_000001_upgrade_stations_and_create_charging_ports_table`: Extended `agent_stations` with EWURA registry/compliance/accessibility/safety fields; created `charging_ports` and `charging_port_status_logs`.
- `2026_12_02_000002_create_ewura_compliance_and_metering_tables`: Created `station_compliance_documents`, `station_inspections`, `workforce_qualifications`, `meter_devices`, `meter_calibrations`, `meter_readings`.
- `2026_12_02_000003_create_smart_charging_and_offline_tables`: Extended `agent_boxes` and `charging_sessions`; created `smart_charging_schedules`, `power_control_commands`, `offline_session_events`.
- `2026_12_02_000004_upgrade_batteries_and_create_safety_recycling_tables`: Extended `batteries` and `battery_swaps`; created `battery_telemetry_logs`, `battery_incidents`, `fire_safety_inspections`, `recycling_companies`, `recycling_contracts`, `battery_disposals`.
- `2026_12_02_000005_create_incidents_payments_public_api_ewura_reports_tables`: Created `incidents`, `cash_payment_transactions`, `card_payment_transactions`, `api_clients`, `api_request_logs`, `ewura_reporting_periods`, `ewura_report_exports`.

## Backend Domain & APIs
- **Stations & Discovery:** `StationDiscoveryService`, `StationDiscoveryController` (`GET /api/v1/stations`, `GET /api/v1/stations/{uuid}`, `POST /api/v1/charging/qr/resolve`), `UptimeAnalyticsService`.
- **Charging & Dual-Mode Payments:** Station compliance & safety gate in `ChargingService`, `POST /api/v1/charging/sessions/{uuid}/stop`, `DualModePaymentService` (`POST /api/v1/payments/sessions/{uuid}/cash` & `/card`), `CardPaymentGatewayInterface`, `UnconfiguredCardGatewayAdapter`.
- **EWURA Compliance & Metering:** `EwuraComplianceService`, `EwuraReportingService`, `MeteringService`.
- **Smart Charging & Offline Sync:** `SmartChargingService`, `OfflineSyncService` (`POST /api/v1/iot/offline-sync`).
- **Battery Safety & Recycling:** `BatterySafetyService` with automated >=60°C quarantine, unsafe swap blocking, and end-of-life disposal tracking.
- **Incidents & Public API:** `IncidentService`, `IncidentController` (`GET/POST /api/v1/incidents`), `AuthenticateApiClient`, `PublicStationApiController` (`GET /api/v1/public/stations*`).

## Admin Dashboard (React / Inertia / TypeScript)
- Redesigned `Dashboard.tsx` into the SmartCharge Network Operations Center (NOC).
- Added `Stations/Index.tsx` (EWURA Station Registry & compliance approval gate) and `Compliance/Index.tsx` (certificates, ±1% meters, incidents, EWURA report generator/downloads).

## Flutter Mobile App
- Added `ExploreStationsScreen` (search, filters, real-time port availability, station details bottom sheet).
- Added `ReportIncidentScreen` (customer/safety incident reporting).
- Upgraded `LiveChargingScreen` with live power telemetry, Stop Charging action, and Report Problem shortcut; integrated `Explore` into `CustomerShell`.

## Tests & Documentation
- Added `EwuraComplianceAndTeslaExperienceTest.php` (6 suites; total 59 backend tests / 269 assertions passing) and `phase8_screens_test.dart` (total 9 Flutter widget tests passing).
- Created all 13 Phase 8 audit, compliance, specification, test, and pilot-readiness documents in `docs/`.
