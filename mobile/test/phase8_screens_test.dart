import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:smartcharge_mobile/core/network/api_client.dart';
import 'package:smartcharge_mobile/features/customer/screens/explore_stations_screen.dart';
import 'package:smartcharge_mobile/features/shared/screens/report_incident_screen.dart';

class _Phase8FakeApiClient extends ApiClient {
  _Phase8FakeApiClient();

  @override
  Future<Map<String, dynamic>> get(String path) async {
    if (path.startsWith('/stations')) {
      return {
        'data': [
          {
            'uuid': 'stn-001',
            'name': 'Masaki Super Hub',
            'address': 'Haile Selassie Rd',
            'region': 'Dar es Salaam',
            'operator_name': 'SmartCharge Tanzania',
            'operational_status': 'operational',
            'safety_status': 'safe',
            'availability': {
              'available_ports': 2,
              'total_ports': 4,
              'indicator': 'available',
            },
          },
        ],
      };
    }
    return {};
  }

  @override
  Future<Map<String, dynamic>> post(String path, Map<String, dynamic> body) async {
    return {'reference': 'INC-TEST001', 'status': 'submitted'};
  }
}

void main() {
  testWidgets('ExploreStationsScreen displays available stations and filter chips', (tester) async {
    final api = _Phase8FakeApiClient();

    await tester.pumpWidget(
      MaterialApp(
        home: Scaffold(body: ExploreStationsScreen(apiClient: api)),
      ),
    );
    await tester.pumpAndSettle();

    expect(find.text('Masaki Super Hub'), findsOneWidget);
    expect(find.text('Available'), findsOneWidget);
    expect(find.text('Battery Swap'), findsOneWidget);
    expect(find.text('DC Fast'), findsOneWidget);
  });

  testWidgets('ReportIncidentScreen renders categories and submits incident', (tester) async {
    final api = _Phase8FakeApiClient();

    await tester.pumpWidget(
      MaterialApp(
        home: ReportIncidentScreen(
          apiClient: api,
          stationUuid: 'stn-001',
          stationName: 'Masaki Super Hub',
        ),
      ),
    );
    await tester.pumpAndSettle();

    expect(find.text('Station: Masaki Super Hub'), findsOneWidget);
    await tester.enterText(find.byType(TextField), 'Connector latch damaged on bay 1.');
    await tester.tap(find.text('Submit Incident Report'));
    await tester.pumpAndSettle();
  });
}
