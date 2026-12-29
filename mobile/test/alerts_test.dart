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

Json notice(String id, {bool read = false}) => {
  'id': id,
  'type': 'task.assigned',
  'data': {'by': 'سارة', 'project_key': 'WEB', 'number': 7, 'title': 'الشعار'},
  'read': read,
  'created_at': '2026-12-24T08:00:00Z',
};

Json chat(
  int id,
  String? text, {
  String type = 'direct',
  int minute = 0,
  int unread = 1,
  bool muted = false,
}) => {
  'id': id,
  'type': type,
  'name': type == 'room' ? 'general' : 'سارة',
  'muted': muted,
  'unread': unread,
  'last_message': {
    'from': 'سارة',
    'mine': false,
    'text': text,
    'has_files': text == null,
    'at': '2026-12-24T08:0$minute:00Z',
  },
};

void main() {
  TestWidgetsFlutterBinding.ensureInitialized();

  test('what is new is shown once, and not what was there', () async {
    SharedPreferences.setMockInitialValues({
      'taskora.server': 'https://taskora.example.com',
      'taskora.locale': 'ar',
    });
    FlutterSecureStorage.setMockInitialValues({'taskora.token': 'secret'});
    var notices = [notice('a')];
    var chats = [chat(3, 'من بدري'), chat(5, 'أهلًا', type: 'room')];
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
            'chat' => {'data': chats},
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
      app.cache.refresh(['notifications', 'chat']);
      await Future<void>.delayed(const Duration(milliseconds: 50));
    }

    await app.session.open();
    await Future<void>.delayed(const Duration(milliseconds: 50));
    expect(phone.shown, isEmpty);

    chats = [
      chat(3, 'صباح الخير', minute: 1, unread: 2),
      // Nobody is told of every word in a room, or in what they muted.
      chat(5, 'خبر للكل', type: 'room', minute: 1, unread: 2),
      chat(6, 'مكتوم', muted: true),
    ];
    await hear();
    await hear();
    expect(phone.shown, ['سارة: صباح الخير']);
    expect(screenFor(phone.last!), '/chat/3');
    expect(phone.last!['company'], 'delta');

    chats = [
      chat(3, null, minute: 2, unread: 3),
      chat(5, '@منى شوفي ده', type: 'room', minute: 2, unread: 3),
    ];
    await hear();
    expect(phone.shown.skip(1), [
      'سارة · general: @منى شوفي ده',
      'سارة: أرسل ملفات',
    ]);

    // Read already on the web.
    chats = [chat(3, 'تمام', minute: 3, unread: 0)];
    notices = [notice('c', read: true), notice('b'), ...notices];
    await hear();
    expect(phone.shown, hasLength(4));
    expect(phone.shown.last, contains('WEB-7'));
    expect(screenFor(phone.last!), '/task/WEB-7');

    await app.session.leave();
  });
}
