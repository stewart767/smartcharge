import 'package:flutter_test/flutter_test.dart';
import 'package:smartcharge_mobile/features/auth/models/auth_user.dart';
import 'package:smartcharge_mobile/main.dart';

void main() {
  testWidgets('routes customer role strictly to CustomerShell', (tester) async {
    const customer = AuthUser(
      uuid: 'cust-1',
      name: 'Asha Rider',
      phone: '+255712345678',
      role: UserRole.customer,
      phoneVerified: true,
    );

    await tester.pumpWidget(SmartChargeApp(initialUser: customer));
    await tester.pump();

    expect(find.text('YaoYao Smart Charge Customer'), findsOneWidget);
    expect(find.text('YaoYao Smart Charge Agent'), findsNothing);
  });

  testWidgets('routes agent role to AgentShell', (tester) async {
    const agent = AuthUser(
      uuid: 'agt-1',
      name: 'Baraka Agent',
      phone: '+255755112233',
      role: UserRole.agent,
      phoneVerified: true,
    );

    await tester.pumpWidget(SmartChargeApp(initialUser: agent));
    await tester.pump();

    expect(find.text('YaoYao Smart Charge Agent'), findsOneWidget);
    expect(find.text('YaoYao Smart Charge Customer'), findsNothing);
  });
}
