import 'dart:io';
import 'dart:ui' as ui;

import 'package:flutter/rendering.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:lucide_icons_flutter/lucide_icons.dart';
import 'package:material_ui/material_ui.dart';

/// On Android in the downloads, which stay when the test's app is removed.
Future<Directory> screensFolder() => Directory(
  Platform.isAndroid
      ? '/storage/emulated/0/Download/taskora-screens'
      : 'build/screens',
).create(recursive: true);

/// Presses and waits the way a person does: the server takes its time.
class Phone {
  Phone(this._tester, this._folder);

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
    // The keyboard goes away, so what is under it can be pressed.
    FocusManager.instance.primaryFocus?.unfocus();
    await _wait(const Duration(milliseconds: 600));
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
