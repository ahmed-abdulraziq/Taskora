import 'package:flutter_secure_storage/flutter_secure_storage.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:go_router/go_router.dart';
import 'package:integration_test/integration_test.dart';
import 'package:material_ui/material_ui.dart';
import 'package:taskora/api/client.dart';
import 'package:taskora/core/app.dart';
import 'package:taskora/core/settings.dart';
import 'package:taskora/main.dart';

import 'phone.dart';

/// Takes the pictures for the stores (see store/README.md), in Arabic from
/// the Arabic demo company and in English from the other one.
void main() {
  IntegrationTestWidgetsFlutterBinding.ensureInitialized();

  testWidgets('pictures for the stores', (tester) async {
    FlutterSecureStorage.setMockInitialValues({});
    tester.view
      ..physicalSize = const Size(1080, 2280)
      ..devicePixelRatio = 2.75;

    await (await Settings.open()).set(
      'server',
      const String.fromEnvironment('E2E_SERVER'),
    );
    final app = await App.open(keep: false);
    await app.session.leave();
    app.look.theme = ThemeMode.light;
    await tester.pumpWidget(TaskoraApp(app: app));
    final phone = Phone(tester, await screensFolder());

    await phone.sees(find.byKey(const Key('email')));
    await app.session.signIn({
      'email': 'member@taskora.test',
      'password': 'password',
    });

    final router = GoRouter.of(tester.element(find.byType(Scaffold).first));

    for (final (locale, company, room) in const [
      ('ar', 'nile-digital', 'عام'),
      ('en', 'delta-labs', 'general'),
    ]) {
      app.look.locale = locale;
      app.session.switchCompany(company);
      final mine = (await app.api.get('my-tasks'))['data'] as Json;
      final task = [
        for (final part in ['today', 'overdue', 'upcoming'])
          ...?mine[part] as List?,
      ].cast<Json>().first;
      await app.api.post('timer', {'task_id': task['id']});
      await tester.pump(const Duration(seconds: 3));

      for (final (i, path) in [
        '/today',
        '/task/${(task['project'] as Json)['key']}-${task['number']}',
        '/tasks',
        '/meetings',
        '/time',
        '/attendance',
      ].indexed) {
        router.go(path);
        await phone.shoot('$locale-${i + 1}');
      }

      router.go('/chats');
      await phone.press(room);
      await phone.shoot('$locale-7');
    }
  });
}
