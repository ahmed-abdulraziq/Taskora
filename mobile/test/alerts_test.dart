import 'package:flutter_secure_storage/flutter_secure_storage.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:shared_preferences/shared_preferences.dart';
import 'package:taskora/api/client.dart';
import 'package:taskora/core/alerts.dart';
import 'package:taskora/core/app.dart';
import 'package:taskora/core/push.dart';
import 'package:http/testing.dart';
import 'package:http/http.dart' as http;

import 'dart:convert';

class _Phone extends Push {
  _Phone(App app) : super(app.api, app.session, () => app.look.words);

  final shown = <String>[];
  Json? last;

  @override
  Future<void> prepare() async {}

  @override
  Future<void> alert({
    required String id,
    required String title,
    required String body,
    required Json data,
  }) async {
    shown.add('$title: $body');
    last = data;
  }
}

Json message(String id, String preview, {bool read = false}) => {
  'id': id,
  'type': 'chat.message',
  'data': {'conversation_id': 3, 'from': 'سارة', 'preview': preview},
  'read': read,
  'created_at': '2026-12-24T08:00:00Z',
};

void main() {
  TestWidgetsFlutterBinding.ensureInitialized();

  test('what is new in the bell is shown once, not what was there', () async {
    SharedPreferences.setMockInitialValues({
      'taskora.server': 'https://taskora.example.com',
      'taskora.locale': 'ar',
    });
    FlutterSecureStorage.setMockInitialValues({'taskora.token': 'secret'});
    var notices = [message('a', 'من بدري')];
    final app = await App.open(
      keep: false,
      api: ApiClient(
        MockClient((request) async {
          final body = switch (request.url.path.split('/').last) {
            'me' => {
              'data': {'id': 4, 'name': 'منى', 'locale': 'ar'},
            },
            'companies' => {
              'data': [
                {'id': 1, 'name': 'Delta', 'slug': 'delta'},
              ],
            },
            'notifications' => {
              'data': notices,
              'next': null,
              'unread': notices.length,
            },
            _ => throw http.ClientException('No signal'),
          };

          return http.Response.bytes(utf8.encode(jsonEncode(body)), 200);
        }),
      ),
    );
    addTearDown(app.close);
    final phone = _Phone(app);
    Alerts(app.cache, app.session, app.look, phone);

    Future<void> hear() async {
      app.cache.refresh(['notifications']);
      await Future<void>.delayed(const Duration(milliseconds: 50));
    }

    await app.session.open();
    await Future<void>.delayed(const Duration(milliseconds: 50));
    expect(phone.shown, isEmpty);

    notices = [message('c', ''), message('b', 'صباح الخير'), ...notices];
    await hear();
    await hear();
    expect(phone.shown, ['سارة: صباح الخير', 'سارة: أرسل ملفات']);
    expect(screenFor(phone.last!), '/chat/3');
    expect(phone.last!['company'], 'delta');

    // Read already, on the web or in the open chat.
    notices = [message('d', 'تمام', read: true), ...notices];
    await hear();
    expect(phone.shown, hasLength(2));

    await app.session.leave();
  });
}
