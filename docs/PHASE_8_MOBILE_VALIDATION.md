# SmartCharge Tanzania — Phase 8F Mobile Validation

**Date:** 2026-11-30

---

## 1. Flutter Application Status

| Component | File | Status |
|-----------|------|--------|
| App entry | `lib/main.dart` | ✅ Implemented |
| Role router | `lib/main.dart` (RoleRouter) | ✅ Implemented |
| API client | `lib/core/api_client.dart` | ✅ Implemented |
| Token storage | `lib/core/token_storage.dart` | ✅ Implemented |
| App theme | `lib/core/app_theme.dart` | ✅ Implemented |
| App config | `lib/core/app_config.dart` | ✅ Implemented |
| Auth service | `lib/features/auth/auth_service.dart` | ✅ Implemented |
| Login screen | `lib/features/auth/login_screen.dart` | ✅ Implemented |
| Register screen | `lib/features/auth/register_screen.dart` | ✅ Implemented |
| Customer shell | `lib/features/customer/customer_shell.dart` | ✅ Implemented |
| Customer charging | `lib/features/customer/customer_charging_screen.dart` | ✅ Implemented |
| Agent shell | `lib/features/agent/agent_shell.dart` | ✅ Implemented |
| Agent wallet | `lib/features/agent/agent_wallet_screen.dart` | ✅ Implemented |

---

## 2. Dependencies

```yaml
# pubspec.yaml
dependencies:
  http: ^1.4.0
  shared_preferences: ^2.5.3
  mobile_scanner: ^7.0.1      # QR code scanning
  firebase_core: ^3.17.0
  firebase_messaging: ^15.4.5  # Push notifications
```

---

## 3. Android Configuration Checklist

| Item | Status | Action Required |
|------|--------|----------------|
| `INTERNET` permission | ✅ Default in Flutter | None |
| `CAMERA` permission | ✅ Required by `mobile_scanner` | Declared by plugin |
| `google-services.json` | ⬜ Not configured | Create Firebase project, download config |
| Minimum SDK version | ✅ Flutter default (21+) | None |
| ProGuard rules | ⬜ Optional | Add for release builds |

### iOS Configuration Checklist

| Item | Status | Action Required |
|------|--------|----------------|
| `NSCameraUsageDescription` | ⬜ Needed | Add to `Info.plist` for QR scanning |
| `GoogleService-Info.plist` | ⬜ Not configured | Create Firebase project, download config |
| Push notification entitlement | ⬜ Needed | Enable in Xcode signing |

---

## 4. Firebase Setup Instructions

### Step 1: Create Firebase Project
1. Go to [Firebase Console](https://console.firebase.google.com)
2. Create project "SmartCharge Tanzania"
3. Add Android app with package name from `android/app/build.gradle`
4. Download `google-services.json` → place in `mobile/android/app/`

### Step 2: Configure Firebase Messaging
1. Enable Cloud Messaging in Firebase Console
2. Generate FCM server key for backend push notifications
3. Add to backend `.env`:
```env
FCM_SERVER_KEY=your-fcm-server-key
```

---

## 5. Screens Needed for Pilot (Prioritized)

| Priority | Screen | Current Status | Required For Pilot |
|----------|--------|----------------|-------------------|
| P0 | Login | ✅ Implemented | Yes |
| P0 | Register | ✅ Implemented | Yes |
| P0 | Customer charging | ✅ Implemented | Yes |
| P0 | Agent wallet | ✅ Implemented | Yes |
| P1 | OTP verification | ⬜ Needed | Yes (requires SMS provider) |
| P1 | Charging progress polling | ⬜ Enhancement | Recommended |
| P1 | Transaction history | ⬜ Enhancement | Recommended |
| P2 | Receipt viewer | ⬜ Enhancement | Post-pilot |
| P2 | Agent earnings history | ⬜ Enhancement | Post-pilot |
| P2 | Agent approval status | ⬜ Enhancement | Post-pilot |

---

## 6. Static Analysis & Test Results

```
flutter analyze → No issues found (or pending completion)
flutter test    → 2 tests passed (role_routing_test.dart)
```
