import 'dart:io';

import 'package:flutter_local_notifications/flutter_local_notifications.dart';
import 'package:flutter_secure_storage/flutter_secure_storage.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:integration_test/integration_test.dart';
import 'package:intl/intl.dart';
import 'package:material_ui/material_ui.dart';
import 'package:taskora/api/client.dart';
import 'package:taskora/core/app.dart';
import 'package:taskora/core/settings.dart';
import 'package:taskora/features/pictures.dart';
import 'package:taskora/main.dart';

import 'phone.dart';

/// Where a Taskora with the demo data is. An Android emulator reaches the
/// machine it runs on at 10.0.2.2.
const server = String.fromEnvironment(
  'E2E_SERVER',
  defaultValue: 'http://10.0.2.2:8123',
);

/// A message and a mention from someone else, straight to the server.
Future<void> writeAs(String email, {required int to}) async {
  final api = ApiClient()..server = server;
  final answer = await api.post('auth/token', {
    'email': email,
    'password': 'password',
    'device_name': 'Test',
  });
  api
    ..token = answer['token'] as String
    ..company = 'delta-labs';
  final chat = await api.post('chat/direct', {'user_id': to});
  await api.post('chat/${(chat['data'] as Json)['id']}/messages', {
    'body': 'Are you there?',
  });
  await api.post('projects/APP/comments', {
    'body': '@Mona Member please look',
    'mention_ids': [to],
  });
}

/// The app's main path against a real server (see README.md). The demo
/// member's account is in Arabic, so signing in turns the app around.
void main() {
  IntegrationTestWidgetsFlutterBinding.ensureInitialized();

  testWidgets('the main path', (tester) async {
    if (Platform.isLinux) {
      // A build machine has no keychain, and no phone's screen.
      FlutterSecureStorage.setMockInitialValues({});
      tester.view
        ..physicalSize = const Size(1080, 2280)
        ..devicePixelRatio = 2.75;
    }

    // As if just installed.
    await (await Settings.open()).set('server', null);
    final app = await App.open();
    await app.session.leave();
    app.look
      ..locale = 'en'
      ..theme = ThemeMode.light;
    await tester.pumpWidget(TaskoraApp(app: app));
    final phone = Phone(tester, await screensFolder());

    // Which server, then who.
    await phone.type(const Key('server'), server);
    await phone.press('Continue');
    await phone.type(const Key('email'), 'member@taskora.test');
    await phone.type(const Key('password'), 'wrong');
    await phone.press('Log in');
    await phone.sees(find.textContaining('credentials'));
    await phone.shoot('01-sign-in');
    await phone.type(const Key('password'), 'password');
    await phone.press('Log in');

    // Arabic from here on.
    await phone.sees(find.textContaining('أهلًا'));
    await phone.shoot('02-today');

    // Someone writes: the phone says so, with no pushes set up.
    await writeAs('manager@taskora.test', to: app.session.user!.id);

    if (Platform.isAndroid) {
      await phone.until(() async {
        final shown = await FlutterLocalNotificationsPlugin()
            .getActiveNotifications();

        return shown.any((n) => n.body == 'Are you there?');
      }, 'the notification of the message');
    }

    await phone.sees(find.byTooltip(RegExp('الإشعارات، .*1')));
    await phone.shoot('02-message');

    await phone.press('المهام');
    await phone.sees(find.textContaining('القادمة'));
    await phone.shoot('03-tasks');
    await phone.press('مهمة جديدة');
    await phone.type(const Key('title'), 'From the phone');
    await phone.shoot('04-new-task');
    await phone.press('إنشاء المهمة');
    await phone.sees(find.byTooltip('تشغيل المؤقت'));
    await phone.pressTooltip('تشغيل المؤقت');
    await phone.sees(find.byTooltip('إيقاف المؤقت'));
    await phone.press('الحالة');
    await phone.shoot('05-status');
    await phone.press('In progress', last: true);
    await phone.write('From the phone too');
    await phone.sees(find.text('From the phone too'));
    await phone.shoot('06-task');
    await phone.back();

    await phone.press('المشاريع');
    await phone.shoot('07-projects');

    await phone.press('المحادثات');
    await phone.sees(find.text('رسالة جديدة'));
    await phone.shoot('08-chats');
    await phone.press('general');
    await phone.sees(find.byTooltip('إرسال'));
    await phone.write('Hello from the phone');
    await phone.sees(find.text('Hello from the phone'));
    await phone.shoot('09-chat');

    // Pictures show in the chat; one opens over the screen, among them all.
    await phone.attach('اختيار ملفات', [
      await phone.draw('sea.png', Colors.teal),
      await phone.draw('sun.png', Colors.orange),
      await phone.note('plan.txt'),
    ]);
    await phone.sees(find.text('plan.txt'));
    await phone.attach('اختيار ملفات', [
      await phone.draw('rose.png', Colors.pink),
    ]);
    await phone.sees(
      find.byWidgetPredicate(
        (widget) => widget is PictureTile && widget.picture.name == 'rose.png',
      ),
    );
    await phone.sees(
      find.byWidgetPredicate(
        (widget) => widget is Image && widget.semanticLabel == 'rose.png',
      ),
    );
    await phone.shoot('09-chat-pictures');
    await phone.tap(find.byType(PictureTile).hitTestable().last);
    await phone.sees(find.byTooltip('مشاركة أو حفظ'));
    await phone.shoot('09-picture');
    expect(phone.pictureInFront, 'sun.png');
    await phone.swipe();
    expect(phone.pictureInFront, 'sea.png');
    await phone.shoot('09-picture-before');
    await phone.closePicture();
    await phone.back();

    await phone.press('الاجتماعات');
    await phone.shoot('10-meetings');

    await phone.press('المزيد');
    await phone.shoot('11-more');
    await phone.press('شركة النيل الرقمية');
    await phone.press('اليوم');
    await phone.sees(find.widgetWithText(AppBar, 'شركة النيل الرقمية'));
    await phone.press('المزيد');
    await phone.press('Delta Labs');
    await phone.press('الإشعارات');
    await phone.shoot('12-notifications');
    await phone.back();

    for (final (name, shot) in const [
      ('تتبع الوقت', '13-time'),
      ('الحضور', '14-attendance'),
    ]) {
      await phone.press(name);
      if (name == 'الحضور') {
        await phone.press('حضور');
        await phone.press('انصراف');
        await phone.sees(find.text('حضور'));
      }

      await phone.shoot(shot);
      await phone.back();
    }

    await phone.press('الإجازات');
    await phone.press('طلب إجازة');
    await phone.press('أول اليوم');
    await phone.shoot('15-new-leave');
    await phone.press('إرسال الطلب');
    // The server refuses a day off that is already one, such as a Friday.
    final sent = find.textContaining('تم إرسال الطلب');
    await phone.sees(
      find.textContaining(RegExp('تم إرسال الطلب|عطلات|بالفعل')),
    );

    if (sent.evaluate().isEmpty) {
      await phone.back();
    }

    await phone.shoot('15-leave');
    await phone.back();

    await phone.press('مرتبي');
    // The demo data's last paid month is the one before this.
    final today = DateTime.now();
    await phone.press(
      DateFormat.yMMMM('ar_EG').format(DateTime(today.year, today.month - 1)),
    );
    await phone.sees(find.text('PDF'));
    await phone.shoot('16-payslip');
    await phone.closePanel();
    await phone.back();

    await phone.press('الإعدادات');
    await phone.sees(find.text('English'));
    await phone.shoot('17-settings');
    await phone.press('English');
    await phone.press('Dark');
    await phone.sees(find.text('Devices'));
    await phone.shoot('18-english-dark');
    await phone.back();
    await phone.press('Today');
    await phone.shoot('19-today-english');

    await phone.press('More');
    await phone.press('Log out');
    await phone.press('Log out', last: true);
    await phone.sees(find.byKey(const Key('email')));
  });
}
