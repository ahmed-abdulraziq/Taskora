import 'dart:io';
import 'dart:ui' as ui;

import 'package:file_picker/file_picker.dart';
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

  /// For what doesn't show in the app itself.
  Future<void> until(Future<bool> Function() check, String what) async {
    for (var i = 0; i < 60; i++) {
      await _wait(const Duration(seconds: 1));

      if (await check()) {
        return;
      }
    }

    await shoot('failed');
    fail('Never saw $what.');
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

  /// Sends files, as if they were chosen in the phone's own picker.
  Future<void> attach(String from, List<File> files) async {
    FilePickerPlatform.instance = _Picker(files);
    await tap(find.byIcon(LucideIcons.paperclip).hitTestable());
    await press(from);
    await tap(find.byIcon(LucideIcons.sendHorizontalDir).hitTestable());
  }

  Future<File> note(String name) async =>
      File('${(await _made()).path}/$name').writeAsString('A note.');

  Future<File> draw(String name, Color color) async {
    final recorder = ui.PictureRecorder();
    Canvas(recorder)
      ..drawColor(color, BlendMode.src)
      ..drawCircle(const Offset(300, 400), 160, Paint()..color = Colors.white);
    final image = await recorder.endRecording().toImage(600, 800);
    final png = await image.toByteData(format: ui.ImageByteFormat.png);

    return File('${(await _made()).path}/$name')
        .writeAsBytes(png!.buffer.asUint8List());
  }

  static Future<Directory> _made() =>
      Directory('${Directory.systemTemp.path}/taskora-made').create();

  /// The name of the picture that is open.
  String? get pictureInFront => find
      .byType(Image)
      .hitTestable()
      .evaluate()
      .map((e) => (e.widget as Image).semanticLabel)
      .nonNulls
      .firstOrNull;

  /// To the picture before this one, in Arabic: towards the past.
  Future<void> swipe() async {
    await _tester.fling(
      find.byType(PageView).hitTestable(),
      const Offset(-300, 0),
      1200,
    );
    await _wait(const Duration(milliseconds: 100));
    await _wait(const Duration(seconds: 1));
  }

  Future<void> closePicture() async {
    await _tester.tap(find.byType(CloseButton).hitTestable());
    await _wait(const Duration(milliseconds: 600));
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

/// The phone's own picker belongs to the system, out of a test's reach.
class _Picker extends FilePickerPlatform {
  _Picker(this._files);

  final List<File> _files;

  @override
  Future<List<PlatformFile>> pickFiles({
    String? dialogTitle,
    String? initialDirectory,
    FileType type = FileType.any,
    List<String>? allowedExtensions,
    Function(FilePickerStatus)? onFileLoading,
    int compressionQuality = 0,
    AndroidOptions androidOptions = const AndroidOptions(),
    DarwinOptions darwinOptions = const DarwinOptions(),
    WindowsOptions windowsOptions = const WindowsOptions(),
    LinuxOptions linuxOptions = const LinuxOptions(),
    WebOptions webOptions = const WebOptions(),
  }) async => [for (final file in _files) _Picked(file)];
}

base class _Picked extends PlatformFile {
  _Picked(this._file);

  final File _file;

  @override
  String get name => _file.uri.pathSegments.last;

  @override
  Uri get uri => _file.absolute.uri;

  @override
  dynamic noSuchMethod(Invocation invocation) => super.noSuchMethod(invocation);
}
