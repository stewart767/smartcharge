# SmartCharge Tanzania — Agent Box Hardware & Firmware Requirements
**Date:** 2026-12-02  
**Status:** `REQUIRES HARDWARE SUPPORT` (Physical Firmware Implementation) | `ALREADY IMPLEMENTED AND VERIFIED` (Backend Smart Charging & Offline Sync Interfaces)

## 1. Software Interfaces Implemented
- **Smart Charging & Load Management (`SmartChargingService`):** Supports `set_power_limit`, `increase_rate`, `decrease_rate`, `demand_response`, `emergency_shutdown`, `maintenance_mode`, `resume_normal`, station max load enforcement, and full `power_control_commands` audit logging.
- **Honest Capability Gate:** Never simulates successful power regulation when `agent_boxes.supports_power_control === false`; records `rejected_unsupported` and returns a validation error.
- **Controlled Offline Recovery (`POST /api/v1/iot/offline-sync`):** Validates `supports_offline_mode`, device safety, station EWURA approval, HMAC-SHA256 event signatures, configurable max offline energy exposure (`25.0 kWh` default), and rejects duplicate `local_event_id` replays.

## 2. Firmware & Hardware Changes Required Before Field Pilot
| Capability | Requirement | Status |
|---|---|---|
| **Revenue-Grade Metering (±1%)** | Certified AC/DC meter meeting EWURA ±1% accuracy with calibration cert | `REQUIRES HARDWARE SUPPORT` & `REQUIRES PHYSICAL CERTIFICATION` |
| **Remote Power Modulation (ITU-T Y.4230)** | Firmware PWM/pilot current modulation & acknowledgement for `set_power_limit` / `demand_response` | `REQUIRES HARDWARE SUPPORT` |
| **Hardware Emergency Relay** | Physical contactor cutoff on `emergency_shutdown` command | `REQUIRES HARDWARE SUPPORT` |
| **Offline Local Storage & RTC Signing** | Non-volatile ring buffer, battery-backed RTC, and HMAC-SHA256 signing using device key | `REQUIRES HARDWARE SUPPORT` |
| **MQTT TLS / mTLS** | Provision client/broker TLS certificates on Mosquitto port 8883 | `REQUIRES HARDWARE SUPPORT` |
| **BMS Telemetry Bridge** | CAN/RS485 BMS interface for cell voltage, pack temperature, SoC/SoH, and fault codes | `REQUIRES HARDWARE SUPPORT` |
