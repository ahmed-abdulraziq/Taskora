import 'package:flutter_test/flutter_test.dart';
import 'package:geolocator/geolocator.dart';
import 'package:go_router/go_router.dart';
import 'package:integration_test/integration_test.dart';
import 'package:material_ui/material_ui.dart';
import 'package:taskora/api/client.dart';
import 'package:taskora/core/app.dart';
import 'package:taskora/core/settings.dart';
import 'package:taskora/main.dart';

import 'phone.dart';

/// Clocking in by the phone's own GPS. tool/try-android.sh puts the phone
/// at [here], and reaches the server the way a phone on a cable does.
const server = String.fromEnvironment(
  'E2E_SERVER',
  defaultValue: 'http://127.0.0.1:8000',
);
const here = (latitude: 30.0444, longitude: 31.2357);

void main() {
  IntegrationTestWidgetsFlutterBinding.ensureInitialized();

  testWidgets('clocks in only at the place', (tester) async {
    await (await Settings.open()).set('server', server);
    final app = await App.open();
    await app.session.leave();
    await tester.pumpWidget(TaskoraApp(app: app));
    final phone = Phone(tester, await screensFolder());
    await phone.sees(find.byKey(const Key('email')));

    Future<void> signIn(String who) async {
      await app.session.signIn({
        'email': '$who@taskora.test',
        'password': 'password',
      });
      app.session.switchCompany('delta-labs');
      // The main path leaves the member in English, and the server answers
      // in the language it has for them.
      app.look.locale = 'ar';
      await app.api.patch('me/locale', {'locale': 'ar'});
    }

    // A phone's first position takes its time.
    final at = await Geolocator.getCurrentPosition(
      locationSettings: const LocationSettings(
        accuracy: LocationAccuracy.high,
        timeLimit: Duration(minutes: 2),
      ),
    );
    debugPrint('The phone is at $at');
    expect(at.latitude, closeTo(here.latitude, 0.001));
    expect(at.longitude, closeTo(here.longitude, 0.001));

    // The owner's side: the company is a kilometre or so away.
    await signIn('owner');
    final setup = (await app.api.get('erp/attendance/setup'))['data'] as Json;
    final place = (setup['places'] as List).cast<Json>().single;
    Future<void> move(double latitude) =>
        app.api.put('erp/attendance/places/${place['id']}', {
          'name': place['name'],
          'latitude': latitude,
          'longitude': here.longitude,
          'radius': 150,
        });
    await move(here.latitude + 0.01);
    await app.api.put('erp/attendance/setup', {
      'enabled': true,
      'late_grace_minutes': 15,
      'check': 'location',
    });
    await app.session.leave();

    await signIn('member');
    await phone.sees(find.byType(Scaffold));
    GoRouter.of(tester.element(find.byType(Scaffold).first)).go('/attendance');
    await phone.press('حضور');
    await phone.sees(find.textContaining('سجّل حضورك من مكان العمل'));
    await phone.shoot('20-too-far');
    await app.session.leave();

    await signIn('owner');
    await move(here.latitude);
    await app.session.leave();

    await signIn('member');
    await phone.sees(find.byType(Scaffold));
    GoRouter.of(tester.element(find.byType(Scaffold).first)).go('/attendance');
    await phone.press('حضور');
    await phone.sees(find.text('انصراف'));
    await phone.shoot('21-at-the-place');
  });
}
