import 'dart:async';
import 'dart:io';

import 'package:material_ui/material_ui.dart';
import 'package:path_provider/path_provider.dart';
import 'package:timezone/data/latest_all.dart' as zones;

import '../api/client.dart';
import 'alerts.dart';
import 'cache.dart';
import 'format.dart';
import 'live.dart';
import 'look.dart';
import 'pictures.dart';
import 'push.dart';
import 'session.dart';
import 'settings.dart';
import 'words.dart';

/// Everything the screens share, made once when the app opens.
class App {
  App._(this.settings, this.api, this.cache, this.look, this.pictures)
    : session = Session(api, cache, settings, look) {
    live = Live(api, cache, session);
    push = Push(api, session, () => look.words);
    alerts = Alerts(cache, session, look, push);
    session.addListener(() {
      if (session.status == Status.signedOut) {
        unawaited(pictures.clear());
      }
    });
  }

  final Settings settings;
  final ApiClient api;
  final QueryCache cache;
  final Look look;
  final Pictures pictures;
  final Session session;
  late final Live live;
  late final Push push;
  late final Alerts alerts;

  /// [keep] holds on to the server's answers for when there is no signal.
  static Future<App> open({ApiClient? api, bool keep = true}) async {
    // All of them: the shorter lists leave out UTC, Kuwait and Bahrain.
    zones.initializeTimeZones();
    final settings = await Settings.open();
    final client = api ?? ApiClient();
    final cache = QueryCache(
      client,
      folder: keep ? await getApplicationSupportDirectory() : null,
    );
    final pictures = Pictures(
      client,
      keep ? await getApplicationCacheDirectory() : Directory.systemTemp,
    );
    final (look, _) = await (Look.open(settings), cache.open()).wait;

    return App._(settings, client, cache, look, pictures)..cache.start();
  }

  void close() => cache.stop();
}

/// Hands [App] to the screens, which rebuild when the person, the company,
/// the language or the theme changes.
class AppScope extends InheritedNotifier<Listenable> {
  AppScope({required this.app, required super.child, super.key})
    : super(notifier: Listenable.merge([app.session, app.look]));

  final App app;
}

extension AppContext on BuildContext {
  App get app => dependOnInheritedWidgetOfExactType<AppScope>()!.app;

  Session get session => app.session;

  Words get t => app.look.words;

  Format get format => Format(app.look.locale, t);
}
