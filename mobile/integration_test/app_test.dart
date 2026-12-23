import 'dart:io';
import 'dart:ui' as ui;

import 'package:flutter/rendering.dart';
import 'package:flutter_secure_storage/flutter_secure_storage.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:integration_test/integration_test.dart';
import 'package:lucide_icons_flutter/lucide_icons.dart';
import 'package:material_ui/material_ui.dart';
import 'package:taskora/core/app.dart';
import 'package:taskora/core/settings.dart';
import 'package:taskora/main.dart';

/// Where a Taskora with the demo data is. An Android emulator reaches the
/// machine it runs on at 10.0.2.2.
const server = String.fromEnvironment(
  'E2E_SERVER',
  defaultValue: 'http://10.0.2.2:8123',
);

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
    final phone = _Phone(tester, await _folder());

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
    await phone.sees(find.textContaining('تم إرسال الطلب'));
    await phone.shoot('15-leave');
    await phone.back();

    await phone.press('مرتبي');
    await phone.press('نوفمبر ٢٠٢٦');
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

/// On Android in the downloads, which stay when the test's app is removed.
Future<Directory> _folder() => Directory(
  Platform.isAndroid
      ? '/storage/emulated/0/Download/taskora-screens'
      : 'build/screens',
).create(recursive: true);

/// Presses and waits the way a person does: the server takes its time.
class _Phone {
  _Phone(this._tester, this._folder);

  final WidgetTester _tester;
  final Directory _folder;

  Future<void> _wait(Duration time) => _tester.pump(time);

  Future<void> sees(Finder finder) async {
    for (var i = 0; i < 150; i++) {
      await _wait(const Duration(milliseconds: 200));

      if (finder.evaluate().isNotEmpty) {
        return;
      }
    }

    await shoot('failed');
    final texts = find
        .byType(Text)
        .evaluate()
        .map((e) => (e.widget as Text).data)
        .nonNulls
        .join(' | ');
    fail('Never saw $finder.\nOn screen: $texts');
  }

  Future<void> tap(Finder finder) async {
    await sees(finder);
    await _tester.ensureVisible(finder.first);
    await _wait(const Duration(milliseconds: 300));
    await _tester.tap(finder.first);
    await _wait(const Duration(milliseconds: 500));
  }

  /// A button, a tab or a row, by its words, on the screen in front.
  Future<void> press(String text, {bool last = false}) async {
    final all = find.text(text);
    await sees(all);
    final front = all.hitTestable();
    await tap(
      front.evaluate().isEmpty
          ? all
          : last
          ? front.last
          : front,
    );
  }

  Future<void> pressTooltip(String text) =>
      tap(find.byTooltip(text).hitTestable());

  Future<void> type(Key key, String text) async {
    final field = find.descendant(
      of: find.byKey(key),
      matching: find.byType(TextField),
    );
    await sees(field);
    _enter(field, text);
    await _wait(const Duration(milliseconds: 300));
  }

  /// Not through the keyboard: a real one may have words of its own.
  void _enter(Finder field, String text) =>
      _tester.widget<TextField>(field).controller!.text = text;

  /// In the composer at the bottom.
  Future<void> write(String text) async {
    _enter(find.byType(TextField).hitTestable().last, text);
    await _wait(const Duration(milliseconds: 300));
    await tap(find.byIcon(LucideIcons.sendHorizontalDir).hitTestable());
  }

  Future<void> back() async {
    await _tester.tap(find.byType(BackButton).hitTestable());
    await _wait(const Duration(milliseconds: 600));
  }

  /// By pressing what is left of the screen above it.
  Future<void> closePanel() async {
    await _tester.tapAt(const Offset(200, 40));
    await _wait(const Duration(milliseconds: 600));
  }

  /// What is on screen once it has settled, as a picture in the folder.
  Future<void> shoot(String name) async {
    for (var i = 0; i < 10; i++) {
      await _wait(const Duration(milliseconds: 200));
    }

    final view = _tester.binding.renderViews.first;
    // ignore: invalid_use_of_protected_member
    final layer = view.layer! as OffsetLayer;
    final image = await layer.toImage(
      Offset.zero & view.size * view.flutterView.devicePixelRatio,
    );
    final png = await image.toByteData(format: ui.ImageByteFormat.png);
    await File('${_folder.path}/$name.png')
        .writeAsBytes(png!.buffer.asUint8List());
  }
}
