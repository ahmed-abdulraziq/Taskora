import 'dart:convert';

import 'package:flutter/services.dart';
import 'package:flutter_secure_storage/flutter_secure_storage.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:http/http.dart' as http;
import 'package:http/testing.dart';
import 'package:material_ui/material_ui.dart';
import 'package:shared_preferences/shared_preferences.dart';
import 'package:taskora/api/client.dart';
import 'package:taskora/api/types.dart';
import 'package:taskora/core/app.dart';
import 'package:taskora/features/erp.dart';
import 'package:taskora/ui/palette.dart';

/// Clocking in at a company that checks where people are.
void main() {
  TestWidgetsFlutterBinding.ensureInitialized();

  const gps = MethodChannel('flutter.baseflow.com/geolocator');
  final messenger =
      TestDefaultBinaryMessengerBinding.instance.defaultBinaryMessenger;
  late List<http.Request> sent;
  late App app;

  MyErp erp({String? device, bool home = false}) => MyErp({
    'attendance': {
      'enabled': true,
      'open': null,
      'today': null,
      'check': {
        'mode': 'both',
        'asks_location': true,
        'uses_device': true,
        'device': device,
        'home': home,
      },
    },
  });

  /// [permission]: Geolocator's own numbers, 1 is refused for good and 2
  /// is while in use.
  Future<void> show(
    WidgetTester tester,
    MyErp erp, {
    int permission = 2,
  }) async {
    SharedPreferences.setMockInitialValues({
      'taskora.server': 'https://taskora.example.com',
      'taskora.locale': 'ar',
    });
    FlutterSecureStorage.setMockInitialValues({});
    sent = [];
    messenger.setMockMethodCallHandler(
      gps,
      (call) async => switch (call.method) {
        'isLocationServiceEnabled' => true,
        'checkPermission' => permission,
        'getCurrentPosition' => {
          'latitude': 30.0444,
          'longitude': 31.2357,
          'accuracy': 12.0,
          'timestamp': 1800000000000,
          'is_mocked': false,
        },
        _ => null,
      },
    );
    addTearDown(() => messenger.setMockMethodCallHandler(gps, null));
    await tester.runAsync(() async {
      app = await App.open(
        keep: false,
        api: ApiClient(
          MockClient((request) async {
            sent.add(request);

            return http.Response(
              jsonEncode({
                'data': {'token': 'the-phone'},
              }),
              201,
            );
          }),
        )..token = 'secret',
      );
    });
    addTearDown(app.close);
    await tester.pumpWidget(
      AppScope(
        app: app,
        child: MaterialApp(
          theme: Palette.light.theme,
          home: Scaffold(body: ClockCard(erp)),
        ),
      ),
    );
  }

  Future<void> press(WidgetTester tester, String label) async {
    await tester.tap(find.text(label));

    for (var i = 0; i < 5; i++) {
      await tester.runAsync(
        () => Future<void>.delayed(const Duration(milliseconds: 20)),
      );
      await tester.pump(const Duration(milliseconds: 100));
    }
  }

  testWidgets('sends where the phone is', (tester) async {
    await show(tester, erp(device: 'approved'));
    await press(tester, 'حضور');

    expect(sent.single.url.path, '/api/v1/erp/attendance/in');
    expect((jsonDecode(sent.single.body) as Json)['location'], {
      'latitude': 30.0444,
      'longitude': 31.2357,
      'accuracy': 12.0,
      'mocked': false,
    });
  });

  testWidgets('says so when it may not know where it is', (tester) async {
    await show(tester, erp(device: 'approved'), permission: 1);
    await press(tester, 'حضور');

    expect(sent, isEmpty);
    expect(find.textContaining('من إعدادات الهاتف'), findsOneWidget);
  });

  testWidgets('asks for no location on a day from home', (tester) async {
    await show(tester, erp(home: true));
    expect(find.text('أنا في الشركة'), findsOneWidget);
    await press(tester, 'حضور من المنزل');

    expect(jsonDecode(sent.single.body), isEmpty);
  });

  testWidgets('registers the phone, then sends its token', (tester) async {
    await show(tester, erp());
    await press(tester, 'طلب تسجيل هذا الجهاز');

    expect(sent.single.url.path, '/api/v1/erp/attendance/devices');
    expect(
      await app.settings.device('https://taskora.example.com'),
      'the-phone',
    );
    await press(tester, 'حضور');
    expect(sent.last.headers['X-Attendance-Device'], 'the-phone');
  });
}
