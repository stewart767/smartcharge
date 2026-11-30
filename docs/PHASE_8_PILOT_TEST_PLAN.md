# SmartCharge Tanzania — Phase 8 Pilot Test Plan

**Date:** 2026-11-30

---

## 1. Pre-Pilot Requirements

### Hardware
- [ ] 2× Agent Box devices with firmware flashed
- [ ] Power meter calibration verified
- [ ] MQTT TLS client certificates loaded
- [ ] QR codes printed and affixed

### Software
- [ ] Backend deployed to staging server
- [ ] Database migrated and seeded
- [ ] Redis running
- [ ] Mosquitto broker running with TLS
- [ ] Supervisor queue workers running
- [ ] Scheduler cron active
- [ ] Admin user created (`ops@smartcharge.co.tz`)
- [ ] At least one `standard_direct` tariff active

### Mobile
- [ ] Flutter APK built and sideloaded on test phones
- [ ] Firebase configured (or FCM disabled for pilot)

### Payments
- [ ] At least one payment sandbox configured (M-Pesa recommended)
- [ ] Webhook URL reachable from provider sandbox

---

## 2. Test Script — Day 1: Infrastructure Validation

| # | Test | Steps | Expected Result | Pass |
|---|------|-------|-----------------|------|
| T1 | Server health | `curl https://smartcharge.co.tz` | Returns 200 or login redirect | ☐ |
| T2 | Admin login | Log in at `/admin/login` | Dashboard renders with stats | ☐ |
| T3 | MQTT connectivity | Publish test message to broker | Message received | ☐ |
| T4 | Redis connectivity | `php artisan tinker` → `Cache::put('test','ok',60)` | Returns true | ☐ |
| T5 | Queue processing | Dispatch test job | Job processed by supervisor | ☐ |

---

## 3. Test Script — Day 2: Agent Onboarding

| # | Test | Steps | Expected Result | Pass |
|---|------|-------|-----------------|------|
| T6 | Agent registration | Register via mobile app | Account created, status = `pending` | ☐ |
| T7 | Admin approval | Approve agent in admin dashboard | Agent status = `approved` | ☐ |
| T8 | Device provisioning | Register Agent Box via admin | Device key + secret returned | ☐ |
| T9 | Device assignment | Assign Agent Box to agent | `agent_id` set on device | ☐ |
| T10 | Device heartbeat | Power on Agent Box | Online status updates, heartbeat received | ☐ |
| T11 | Device telemetry | Agent Box sends voltage/current | Telemetry stored, dashboard shows live data | ☐ |

---

## 4. Test Script — Day 3: Charging Session Flow

| # | Test | Steps | Expected Result | Pass |
|---|------|-------|-----------------|------|
| T12 | QR scan | Customer scans Agent Box QR | Device identified, tier selection shown | ☐ |
| T13 | Tier selection | Customer selects `standard_direct` | Quote displayed with TZS amount | ☐ |
| T14 | Payment initiation | Customer confirms, selects M-Pesa | STK push sent to phone | ☐ |
| T15 | Payment confirmation | Customer confirms on M-Pesa | Webhook received, payment = `succeeded` | ☐ |
| T16 | Charging authorized | Backend authorizes session | `start_charging` command dispatched to device | ☐ |
| T17 | Device starts | Agent Box starts charging | Telemetry shows charging status | ☐ |
| T18 | Session completion | Charging reaches target kWh | `stop_charging` command sent, session = `completed` | ☐ |
| T19 | Revenue split | Check admin finance dashboard | 42% company / 58% agent split visible | ☐ |
| T20 | Agent wallet | Agent checks wallet in app | Available balance increased | ☐ |

---

## 5. Test Script — Day 4: Error Scenarios

| # | Test | Steps | Expected Result | Pass |
|---|------|-------|-----------------|------|
| T21 | Unapproved agent | Try charging with pending agent | Blocked with error message | ☐ |
| T22 | Payment timeout | Initiate payment, don't confirm | Payment expires after 15 min | ☐ |
| T23 | Device offline | Power off Agent Box | Detected as offline within 3 min | ☐ |
| T24 | Command timeout | Send command, disconnect device | Command marked `timeout` | ☐ |
| T25 | Duplicate webhook | Replay webhook from server logs | No duplicate ledger entries | ☐ |
| T26 | Stale telemetry | Send telemetry with old timestamp | Rejected with error | ☐ |

---

## 6. Test Script — Day 5: Battery Swap (If Applicable)

| # | Test | Steps | Expected Result | Pass |
|---|------|-------|-----------------|------|
| T27 | Register battery | Add battery to system | Battery registered with status | ☐ |
| T28 | Battery swap | Customer requests swap | Escrow hold created, swap processed | ☐ |
| T29 | Battery recharge | Agent recharges returned battery | Telemetry recorded | ☐ |
| T30 | Escrow reconciliation | System reconciles swap | Net profit released to agent wallet | ☐ |

---

## 7. Go / No-Go Criteria

| Criterion | Minimum Requirement |
|-----------|-------------------|
| Core charging flow | T12–T20 all pass |
| Payment processing | At least one provider completes full cycle |
| Financial integrity | All ledger entries balanced (debit sum = credit sum) |
| Device reliability | Heartbeat maintained for 4+ hours continuously |
| Security | No unauthorized access in T21, T25 scenarios |
| Data persistence | Session data survives server restart |

---

## 8. Pilot Scope

- **Location:** Dar es Salaam (1-2 stations)
- **Duration:** 2 weeks
- **Devices:** 2 Agent Boxes
- **Agents:** 2 approved agents
- **Customers:** 10-20 test customers
- **Payment provider:** M-Pesa sandbox (transition to production after validation)
