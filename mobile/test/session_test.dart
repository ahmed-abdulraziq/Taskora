import 'dart:convert';

import 'package:flutter_secure_storage/flutter_secure_storage.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:http/http.dart' as http;
import 'package:http/testing.dart';
import 'package:material_ui/material_ui.dart';
import 'package:shared_preferences/shared_preferences.dart';
import 'package:taskora/api/client.dart';
import 'package:taskora/core/app.dart';
import 'package:taskora/core/session.dart';
import 'package:taskora/main.dart';

const user = {'id': 4, 'name': 'منى', 'locale': 'ar', 'has_password': true};
const companies = [
  {'id': 1, 'name': 'Delta', 'slug': 'delta', 'timezone': 'Africa/Cairo'},
  {'id': 2, 'name': 'النيل', 'slug': 'nile', 'timezone': 'Africa/Cairo'},
];

/// What the server says to a path: a status and a body.
typedef Answers = Map<String, (int, Object) Function(http.Request request)>;

Future<App> open(Answers answers) => App.open(
  keep: false,
  api: ApiClient(
    MockClient((request) async {
      final path = request.url.path.replaceFirst('/api/v1/', '');
      final answer = answers[path];

      if (answer == null) {
        throw http.ClientException('No signal');
      }

      final (status, body) = answer(request);

      return http.Response.bytes(utf8.encode(jsonEncode(body)), status);
    }),
  ),
);

void main() {
  TestWidgetsFlutterBinding.ensureInitialized();

  final account = <String, (int, Object) Function(http.Request)>{
    'me': (_) => (200, {'data': user}),
    'companies': (_) => (200, {'data': companies}),
  };

  void phone({String? token, String? company}) {
    SharedPreferences.setMockInitialValues({
      'taskora.server': 'https://taskora.example.com',
      'taskora.locale': 'ar',
      'taskora.company': ?company,
    });
    FlutterSecureStorage.setMockInitialValues({'taskora.token': ?token});
  }

  testWidgets('signing in asks for the two-factor code only when it is on', (
    tester,
  ) async {
    phone();
    late App app;

    // Between frames, what isn't Flutter's own gets time to answer.
    Future<void> settle() async {
      for (var i = 0; i < 10; i++) {
        await tester.runAsync(
          () => Future<void>.delayed(const Duration(milliseconds: 20)),
        );
        await tester.pump(const Duration(milliseconds: 100));
      }
    }

    await tester.runAsync(() async {
      app = await open({
        ...account,
        'auth/token': (request) =>
            (jsonDecode(request.body) as Json)['code'] == '123456'
            ? (201, {'token': 'secret', 'user': user})
            : (
                422,
                {
                  'message': '',
                  'errors': {
                    'code': ['مطلوب'],
                  },
                },
              ),
      });
    });
    await tester.pumpWidget(TaskoraApp(app: app));
    await settle();

    await tester.enterText(
      find.byKey(const Key('email')),
      ' member@example.com ',
    );
    await tester.enterText(find.byKey(const Key('password')), 'password');
    await tester.pump();
    expect(find.text('كود التحقق'), findsNothing);
    await tester.tap(find.text('تسجيل الدخول').last);
    await settle();

    expect(find.text('كود التحقق'), findsOneWidget);
    await tester.enterText(find.byType(TextField).last, '123456');
    await tester.pump();
    await tester.tap(find.text('تسجيل الدخول').last);
    await settle();

    expect(app.session.status, Status.signedIn);
    expect(app.session.user?.name, 'منى');
    expect(app.session.company?.slug, 'delta');
    expect(await app.settings.token(), 'secret');

    // Requests on their way when the app closes give up by then.
    await tester.pumpWidget(const SizedBox());
    await tester.pump(const Duration(minutes: 1));
  });

  test('opening again goes back to the company last used', () async {
    phone(token: 'secret', company: 'nile');
    final app = await open(account);
    addTearDown(app.close);
    await app.session.open();

    expect(app.session.status, Status.signedIn);
    expect(app.session.company?.name, 'النيل');
  });

  test('no signal keeps the session, a refused token ends it', () async {
    phone(token: 'secret');
    final lost = await open({});
    addTearDown(lost.close);
    await lost.session.open();

    expect(lost.session.status, Status.offline);
    expect(await lost.settings.token(), 'secret');

    final refused = await open({
      for (final path in ['me', 'companies'])
        path: (_) => (401, {'message': 'Unauthenticated.'}),
    });
    addTearDown(refused.close);
    await refused.session.open();

    expect(refused.session.status, Status.signedOut);
    expect(await refused.settings.token(), isNull);
  });
}
