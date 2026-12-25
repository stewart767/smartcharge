import 'dart:convert';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:http/http.dart' as http;
import 'package:http/testing.dart';
import 'package:shared_preferences/shared_preferences.dart';
import 'package:smartcharge_mobile/core/i18n/app_strings.dart';
import 'package:smartcharge_mobile/core/network/api_client.dart';
import 'package:smartcharge_mobile/features/agent/screens/agent_operations_screen.dart';
import 'package:smartcharge_mobile/features/customer/screens/customer_history_screen.dart';
import 'package:smartcharge_mobile/features/customer/screens/live_charging_screen.dart';
import 'package:smartcharge_mobile/features/shared/screens/notifications_screen.dart';

void main() {
  setUp(() {
    SharedPreferences.setMockInitialValues({});
  });

  testWidgets('CustomerHistoryScreen renders sessions and opens receipt modal', (tester) async {
    final mockClient = MockClient((request) async {
      if (request.url.path.endsWith('/customer/sessions')) {
        return http.Response(
          jsonEncode({
            'data': [
              {
                'uuid': 'sess-1',
                'reference': 'CHG-TEST001',
                'station_serial': 'SC-TZ-1001',
                'actual_energy_kwh': '5.0000',
                'quoted_amount_tzs': '3150.00',
                'status': 'completed',
              },
            ],
          }),
          200,
        );
      }
      if (request.url.path.endsWith('/customer/sessions/sess-1/receipt')) {
        return http.Response(
          jsonEncode({
            'receipt': {
              'reference': 'CHG-TEST001',
              'station_name': 'SC-TZ-1001',
              'service_tier': 'standard_direct',
              'actual_energy_kwh': '5.0000',
              'rate_tzs_per_kwh': '630.00',
              'quoted_amount_tzs': '3150.00',
              'payment_provider': 'mpesa',
              'payment_reference': 'SCPAY-001',
              'duration_minutes': 30,
            },
          }),
          200,
        );
      }
      return http.Response('{}', 404);
    });

    await tester.pumpWidget(
      MaterialApp(
        home: Scaffold(
          body: CustomerHistoryScreen(apiClient: ApiClient(client: mockClient)),
        ),
      ),
    );
    await tester.pumpAndSettle();

    expect(find.textContaining('CHG-TEST001'), findsOneWidget);

    await tester.tap(find.textContaining('CHG-TEST001'));
    await tester.pumpAndSettle();

    expect(find.text('YaoYao Smart Charge Receipt'), findsOneWidget);
    expect(find.text('SCPAY-001'), findsOneWidget);
  });

  testWidgets('NotificationsScreen renders unread notifications and count', (tester) async {
    final mockClient = MockClient((request) async {
      return http.Response(
        jsonEncode({
          'unread_count': 1,
          'data': [
            {
              'id': 42,
              'title': 'Payment Confirmed',
              'body': 'Your payment of TZS 3,150 was confirmed.',
              'read_at': null,
            },
          ],
        }),
        200,
      );
    });

    await tester.pumpWidget(
      MaterialApp(
        home: NotificationsScreen(
          apiClient: ApiClient(client: mockClient),
          rolePrefix: 'customer',
        ),
      ),
    );
    await tester.pumpAndSettle();

    expect(find.text('Notifications (1)'), findsOneWidget);
    expect(find.text('Payment Confirmed'), findsOneWidget);
  });

  testWidgets('AgentOperationsScreen renders devices, plans, and sessions', (tester) async {
    final mockClient = MockClient((request) async {
      if (request.url.path.endsWith('/agent/devices')) {
        return http.Response(
          jsonEncode({
            'data': [
              {
                'uuid': 'box-1',
                'serial_number': 'SC-TZ-9001',
                'hardware_model': 'SC-BOX-V1',
                'online_status': 'online',
                'charging_status': 'idle',
              },
            ],
          }),
          200,
        );
      }
      if (request.url.path.endsWith('/agent/sessions')) {
        return http.Response(jsonEncode({'data': []}), 200);
      }
      if (request.url.path.endsWith('/subscriptions/current')) {
        return http.Response(jsonEncode({'subscription': null}), 200);
      }
      if (request.url.path.endsWith('/subscriptions/plans')) {
        return http.Response(
          jsonEncode({
            'data': [
              {
                'uuid': 'plan-1',
                'name': 'Pilot Monthly',
                'monthly_fee_tzs': '30000.00',
              },
            ],
          }),
          200,
        );
      }
      return http.Response('{}', 404);
    });

    await tester.pumpWidget(
      MaterialApp(
        home: Scaffold(
          body: AgentOperationsScreen(apiClient: ApiClient(client: mockClient)),
        ),
      ),
    );
    await tester.pumpAndSettle();

    expect(find.text('SC-TZ-9001 (SC-BOX-V1)'), findsOneWidget);
    expect(find.text('Pilot Monthly'), findsOneWidget);
  });

  testWidgets('LiveChargingScreen displays live kWh progress and completed receipt CTA', (tester) async {
    final mockClient = MockClient((request) async {
      if (request.url.path.endsWith('/charging/sessions/sess-live-1')) {
        return http.Response(
          jsonEncode({
            'session_uuid': 'sess-live-1',
            'reference': 'CHG-LIVE99',
            'target_kwh': '5.0',
            'actual_energy_kwh': '5.0',
            'quoted_amount_tzs': '3150.00',
            'status': 'completed',
          }),
          200,
        );
      }
      return http.Response('{}', 404);
    });

    await AppLocale.setLocale('en');
    await tester.pumpWidget(
      MaterialApp(
        home: LiveChargingScreen(
          apiClient: ApiClient(client: mockClient),
          sessionUuid: 'sess-live-1',
          reference: 'CHG-LIVE99',
          provider: 'mpesa',
          phoneNumber: '+255712345678',
          initialAmountTzs: '3150.00',
          initialTargetKwh: '5.0',
          enablePolling: false,
        ),
      ),
    );
    await tester.pumpAndSettle();

    expect(find.text('CHG-LIVE99'), findsOneWidget);
    expect(find.text('5.00 kWh'), findsWidgets);
    expect(find.text('View Receipt'), findsOneWidget);
  });

  testWidgets('LanguageTogglePill switches between English and Kiswahili', (tester) async {
    await AppLocale.setLocale('en');
    await tester.pumpWidget(
      MaterialApp(
        home: Scaffold(
          body: ValueListenableBuilder<String>(
            valueListenable: AppLocale.current,
            builder: (context, _, __) => Column(
              children: [
                const LanguageTogglePill(),
                Text(AppStrings.t('find_and_charge')),
              ],
            ),
          ),
        ),
      ),
    );

    expect(find.text('Find & Charge'), findsOneWidget);

    await tester.tap(find.text('SW'));
    await tester.pumpAndSettle();

    expect(find.text('Tafuta na Chaji'), findsOneWidget);

    // Reset back to English
    await AppLocale.setLocale('en');
  });
}
