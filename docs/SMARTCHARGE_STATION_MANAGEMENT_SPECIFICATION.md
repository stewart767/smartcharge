# SmartCharge Tanzania — Station Management Specification
**Date:** 2026-12-02  
**Status:** `ALREADY IMPLEMENTED AND VERIFIED` (Software Layer) | `REQUIRES PHYSICAL CERTIFICATION` (Site & EWURA Site Approvals)

## 1. Data Model
- `agent_stations` extended with EWURA station registry fields: `station_owner`, `cpo_name`, `emsp_name`, `station_category`, `is_public`, `operational_status`, `compliance_status` (`draft`, `documents_required`, `submitted_for_review`, `under_inspection`, `approved`, `rejected`, `suspended`, `expired`), `safety_status`, `installation_date`, `operating_hours`, `max_power_kw`, `max_station_load_kw`, `electricity_supply_info`, `transformer_info`, `dno_name`, `fire_protection_info`, `accessibility_info`, `contact_phone`, `contact_email`, and service capability flags.
- `charging_ports` table tracks individual connectors (`Type2`, `CCS2`, `CHAdeMO`, `GB_T`, `Standard_AC`, `Swap_Bay`), charging levels (`AC_Level1`, `AC_Level2`, `DC_Fast`), rated power, max power limits, 8 EWURA/OCPP-aligned port statuses (`available`, `preparing`, `reserved`, `charging`, `finishing`, `offline`, `faulted`, `maintenance`), independent `safety_status`, unique `qr_code_token`, and `last_status_at`.
- `charging_port_status_logs` tracks immutable port state transitions and durations for EWURA uptime analytics.

## 2. Reliable Availability & Approval Enforcement
- `ChargingPort::isReliablyAvailable()` enforces all four conditions independently: port active & safe & `available`, station `canAcceptPublicCharging()`, and linked `AgentBox` online & safe.
- `AgentStation::canAcceptPublicCharging()` strictly blocks any unapproved public station from accepting customer charging transactions.
- `EwuraComplianceService::approveStation()` requires verified non-expired mandatory documents (`electrical_completion_cert`, `inspection_report`, `commissioning_result`, `insurance`), a passed physical inspection, verified qualified workforce, and (for battery-swap stations) a verified active recycling contract.
