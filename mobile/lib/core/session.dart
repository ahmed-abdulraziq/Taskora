import 'dart:async';

import 'package:device_info_plus/device_info_plus.dart';
import 'package:flutter/foundation.dart';

import '../api/client.dart';
import '../api/types.dart';
import 'browser_sign_in.dart';
import 'cache.dart';
import 'look.dart';
import 'server.dart';
import 'settings.dart';

enum Status {
  loading,
  signedOut,
  signedIn,

  /// Signed in, but the server can't be reached to say who.
  offline,
}

/// Who is signed in, to which server, and in which of their companies.
class Session extends ChangeNotifier {
  Session(this._api, this._cache, this._settings, this._look) {
    _api
      ..server = _settings.get('server') ?? defaultServer
      ..locale = _look.locale
      ..onSignedOut = leave;
    _look.addListener(() => _api.locale = _look.locale);
  }

  static const _account = 'account';

  final ApiClient _api;
  final QueryCache _cache;
  final Settings _settings;
  final Look _look;

  Status _status = Status.loading;
  User? _user;
  List<Company> _companies = const [];
  AppInfo? _info;

  /// Told before the token goes, while it still works.
  Future<void> Function() beforeSignOut = () async {};

  Status get status => _status;
  String get server => _api.server;
  User? get user => _user;
  List<Company> get companies => _companies;
  Company? get company =>
      _companies.where((c) => c.slug == _api.company).firstOrNull;

  /// What the server offers, asked before sign-in too.
  AppInfo? get info => _info;

  Future<void> open() async {
    _api
      ..token = await _settings.token()
      ..device = await _settings.device(server);

    if (_api.token == null) {
      _become(Status.signedOut);
    } else {
      await _resume();
    }

    unawaited(askServer());
  }

  Future<void> askServer() async {
    if (server == '') {
      return;
    }

    try {
      _info = dataOf(await _api.get('app'), AppInfo.new);
      notifyListeners();
    } on ApiError {
      // Asked again with the next sign-in.
    }
  }

  /// Checks that there is a Taskora at an address before keeping it.
  Future<void> setServer(String next) async {
    _info = dataOf(await _api.get('app', server: next), AppInfo.new);
    _api
      ..server = next
      ..device = await _settings.device(next);
    await _settings.set('server', next);
    notifyListeners();
  }

  /// [proof]: email and password, with a `code` or `recovery_code` when
  /// two-factor sign-in is on.
  Future<void> signIn(Json proof) => _arrive('auth/token', proof);

  /// Google, Microsoft or a passkey, on the server's own page.
  Future<void> signInWithBrowser() async {
    final answer = await askBrowser(server);

    if (answer != null) {
      await _arrive('auth/browser', answer);
    }
  }

  Future<void> _arrive(String path, Json proof) async {
    final answer = await _api.post(path, {
      ...proof,
      'device_name': await _deviceName(),
    });
    _api
      ..token = answer['token'] as String
      ..company = null;
    await _settings.setToken(_api.token);
    _look.locale = User(answer['user'] as Json).locale;
    _enter(await _loadAccount(), null);
    unawaited(askServer());
  }

  Future<Json> _loadAccount() async {
    final (me, companies) = await (
      _api.get('me'),
      _api.get('companies'),
    ).wait.onError<ParallelWaitError<dynamic, dynamic>>(_first);

    return {'user': me['data'], 'companies': companies['data']};
  }

  /// The reason itself, not that something in a pair failed.
  static Never _first(ParallelWaitError<dynamic, dynamic> error, StackTrace _) {
    final (AsyncError? a, AsyncError? b) =
        error.errors as (AsyncError?, AsyncError?);

    throw (a ?? b)!.error;
  }

  void _enter(Json account, String? wanted) {
    _user = User(account['user'] as Json);
    _companies = listOf({'data': account['companies']}, Company.new);
    _api.company =
        (_companies.where((c) => c.slug == wanted).firstOrNull ??
                _companies.firstOrNull)
            ?.slug;
    _cache.keep(_account, account);
    _become(Status.signedIn);
  }

  Future<void> _resume() async {
    final wanted = _settings.get('company');

    try {
      _enter(await _loadAccount(), wanted);
    } on ApiError catch (error) {
      if (error.status == 401) {
        return; // onSignedOut already took care of it.
      }

      // No signal: open with what the phone kept, if anything.
      final last = _cache.kept(_account);

      if (last == null) {
        _become(Status.offline);
      } else {
        _enter(last as Json, wanted);
      }
    }
  }

  Future<void> reload() async {
    _become(Status.loading);
    await _resume();
  }

  /// Asks the company to let the person clock in on this phone.
  Future<void> registerDevice() async {
    final answer = await _api.post('erp/attendance/devices', {
      'name': await _model(),
    });
    final token = (answer['data'] as Json)['token'] as String;
    _api.device = token;
    await _settings.setDevice(server, token);
  }

  void switchCompany(String slug) {
    _api.company = slug;
    unawaited(_settings.set('company', slug));
    notifyListeners();
  }

  Future<void> signOut() async {
    // Signing out works with no signal too; the token then ends by itself,
    // or from Settings > Devices.
    try {
      await beforeSignOut();
      await _api.delete('auth/token');
    } on ApiError {
      // As above.
    }

    await leave();
  }

  /// Drops the session without telling the server (it already knows).
  Future<void> leave() async {
    _api
      ..token = null
      ..company = null;
    _user = null;
    _companies = const [];
    _become(Status.signedOut);
    await (
      _settings.setToken(null),
      _settings.set('company', null),
      _cache.clear(),
    ).wait;
  }

  void _become(Status next) {
    _status = next;
    notifyListeners();
  }

  /// How this phone shows in Settings > Devices.
  static Future<String> _deviceName() async => 'Taskora · ${await _model()}';

  static Future<String> _model() async {
    Object? model;

    try {
      final info = (await DeviceInfoPlugin().deviceInfo).data;
      model = info['modelName'] ?? info['model'] ?? info['prettyName'];
    } on Exception {
      // Only a name: not worth failing the sign-in for.
    }

    return '${model ?? defaultTargetPlatform.name}';
  }
}
