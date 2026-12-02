# SmartCharge Tanzania — Battery Swapping Compliance Specification
**Date:** 2026-12-02  
**Status:** `ALREADY IMPLEMENTED AND VERIFIED` (Backend Safety, Quarantine & Recycling Workflows) | `REQUIRES HARDWARE SUPPORT` (Physical BMS Bridge) | `REQUIRES PHYSICAL CERTIFICATION` (Fire Safety & Recycling Contracts)

## 1. Battery Registry & Traceability
- Extended `batteries` with `manufacturer`, `chemistry` (`LFP`, `NMC`, `LTO`), `rated_voltage_v`, `max_charge_current_a`, `max_discharge_current_a`, `temperature_c`, `cycle_count`, `installation_date`, `warranty_expiry_date`, `bms_identity`, `safety_state` (`available`, `charging`, `reserved`, `in_use`, `under_inspection`, `fault_detected`, `quarantined`, `retired`, `awaiting_recycling`), and `quarantine_reason`.
- Extended `battery_swaps` with station link and issued/returned SoC, SoH, and condition notes.

## 2. Automated Safety Quarantine & Lockout
- `BatterySafetyService::ingestBmsTelemetry()` logs cell/pack voltage, current, temperature, SoC, SoH, cycles, and fault codes into `battery_telemetry_logs`.
- Temperatures >= 60.0°C trigger automatic `quarantined` state, create a `critical` `BatteryIncident`, and lock out the linked `AgentBox` (`safety_status = 'locked_out'`).
- `Battery::isSafeForSwap()` and `BatterySwapService::initiateSwap()` automatically block any quarantined, faulted, low-health (<70% SoH), or over-temperature (>=55°C) battery from being issued.
- Equipment and batteries cannot resume operation without explicit authorized admin clearance via `BatterySafetyService::clearIncident()`.

## 3. Fire Safety & End-of-Life Recycling
- `fire_safety_inspections` records fire detection, suppression, ventilation, separation distances, emergency procedures, and staff training.
- `recycling_companies`, `recycling_contracts`, and `battery_disposals` track NEMC-licensed recyclers, transport manifests, and disposal certificates.
- `EwuraComplianceService` blocks approval of any battery-swapping station lacking a verified active recycling contract.
