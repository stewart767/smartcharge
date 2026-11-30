# SmartCharge Tanzania — Phase 8B Agent Box Integration

**Date:** 2026-11-30

---

## 1. Existing Hardware Abstraction (Preserved)

| Component | File | Status |
|-----------|------|--------|
| `DeviceAdapterInterface` | `app/Infrastructure/IoT/Contracts/DeviceAdapterInterface.php` | ✅ Preserved |
| `StandardMqttV1Adapter` | `app/Infrastructure/IoT/Adapters/StandardMqttV1Adapter.php` | ✅ Preserved |
| `IoTAdapterManager` | `app/Infrastructure/IoT/IoTAdapterManager.php` | ✅ Preserved |
| `MqttTopicRegistry` | `app/Infrastructure/IoT/MQTT/MqttTopicRegistry.php` | ✅ Preserved |
| `NormalizedTelemetry` | `app/Infrastructure/IoT/DTOs/NormalizedTelemetry.php` | ✅ Enhanced |
| `AuthenticateDevice` | `app/Http/Middleware/AuthenticateDevice.php` | ✅ Preserved |

---

## 2. Phase 8 Enhancements

### 2.1 Command State Machine

**Before (5 states):** Pending → Dispatched → Acknowledged → Failed/Expired

**After (9 states):**
```
Pending → Dispatched → Acknowledged → Executing → Completed
                 ↓           ↓             ↓
              Timeout      Failed        Timeout
                 ↓
             Cancelled
```

New enum values in `CommandStatus`:
- `Executing` — device has started processing the command
- `Completed` — command fully executed on device
- `Timeout` — no response within configurable timeout window
- `Cancelled` — command manually cancelled before execution

Methods added:
- `isTerminal(): bool` — returns true for Completed, Failed, Timeout, Cancelled, Expired
- `canTransitionTo(self $next): bool` — validates state machine transitions

### 2.2 Command Timeout Detection

New artisan command: `php artisan iot:timeout-commands`

Options:
- `--timeout=120` — seconds after dispatch before marking as timeout (default: 120s, configurable via `IOT_COMMAND_TIMEOUT_SECONDS`)
- `--dry-run` — report without updating

Marks commands in `Dispatched`, `Acknowledged`, or `Executing` state as `Timeout` if `dispatched_at` exceeds the timeout window.

**Recommended scheduler entry:**
```php
// routes/console.php or app/Console/Kernel.php
Schedule::command('iot:timeout-commands')->everyMinute();
Schedule::command('devices:detect-offline')->everyFiveMinutes();
```

### 2.3 Enhanced Telemetry Validation

`NormalizedTelemetry::validate()` now checks:
- **Stale readings:** Rejects telemetry with `recorded_at` older than `iot.telemetry.max_stale_seconds` (default: 600s)
- **Voltage range:** Rejects values exceeding `iot.telemetry.voltage_max` (default: 500V)
- **Current range:** Rejects values exceeding `iot.telemetry.current_max` (default: 100A)
- **Temperature range:** Rejects outside `[iot.telemetry.temperature_min, iot.telemetry.temperature_max]` (default: [-20°C, 85°C])

### 2.4 Enhanced Command Acknowledgment

`AcknowledgeDeviceCommandAction` now supports:
- `new_state` parameter: `acknowledged`, `executing`, or `completed`
- State machine validation: prevents invalid transitions
- Terminal state guard: rejects updates on completed/failed/timeout commands
- Timestamps for each state: `executing_at`, `completed_at`, `timed_out_at`, `cancelled_at`

### 2.5 IoT Controller Updates

`IoTController::acknowledgeCommand` now accepts:
- `new_state` field: `in:acknowledged,executing,completed`
- Terminal state guard: returns 200 with explanation instead of error

---

## 3. Configuration Reference

```env
# .env configuration for Agent Box integration
IOT_HEARTBEAT_TIMEOUT_SECONDS=180
IOT_COMMAND_TIMEOUT_SECONDS=120
IOT_TELEMETRY_MAX_STALE_SECONDS=600
IOT_TELEMETRY_VOLTAGE_MAX=500
IOT_TELEMETRY_CURRENT_MAX=100
IOT_TELEMETRY_TEMPERATURE_MAX=85
IOT_TELEMETRY_TEMPERATURE_MIN=-20
MQTT_BROKER_HOST=127.0.0.1
MQTT_BROKER_PORT=1883
MQTT_BROKER_TLS=false
MQTT_TOPIC_PREFIX=smartcharge/devices
```

---

## 4. MQTT Topic Structure

```
smartcharge/devices/{device_uuid}/telemetry   ← Device publishes telemetry
smartcharge/devices/{device_uuid}/status      ← Device publishes heartbeat
smartcharge/devices/{device_uuid}/commands    ← Server publishes commands to device
smartcharge/devices/{device_uuid}/responses   ← Device publishes command acknowledgments
smartcharge/devices/{device_uuid}/alerts      ← Device publishes alerts/events
```

---

## 5. Physical Integration Checklist

| Step | Requirement | Status |
|------|-------------|--------|
| 1 | Obtain Agent Box firmware MQTT topic specification | ⬜ Pending hardware team |
| 2 | Validate `StandardMqttV1Adapter` payload format matches firmware | ⬜ Pending hardware team |
| 3 | Configure MQTT TLS certificates | ⬜ Pending CA setup |
| 4 | Configure MQTT password authentication | ⬜ Pending `mosquitto_passwd` generation |
| 5 | Test device registration flow on physical hardware | ⬜ Pending device access |
| 6 | Test heartbeat/telemetry reception from physical device | ⬜ Pending device access |
| 7 | Test charging start/stop commands on physical device | ⬜ Pending device access |
| 8 | Validate energy meter reading accuracy | ⬜ Pending calibration |
