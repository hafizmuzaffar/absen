import 'package:absensi_flutter/main.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:shared_preferences/shared_preferences.dart';

void main() {
  testWidgets('Renders LoginScreen without hardcoded credentials and validates empty input', (WidgetTester tester) async {
    SharedPreferences.setMockInitialValues({});

    await tester.pumpWidget(const MyApp());
    await tester.pumpAndSettle();

    expect(find.text('School Attendance'), findsOneWidget);
    expect(find.text('Login'), findsOneWidget);
    expect(find.text('teacher@school.com'), findsNothing);
    expect(find.text('password'), findsNothing);

    await tester.tap(find.text('Login'));
    await tester.pump();

    expect(find.text('Email and password are required'), findsOneWidget);
  });
}
