import 'package:flutter_secure_storage/flutter_secure_storage.dart';
import 'package:shared_preferences/shared_preferences.dart';

/// Small choices kept on the phone, and the token in its keychain.
class Settings {
  Settings(this._prefs);

  static const _keychain = FlutterSecureStorage();
  static const _token = 'taskora.token';

  final SharedPreferences _prefs;

  static Future<Settings> open() async =>
      Settings(await SharedPreferences.getInstance());

  String? get(String name) => _prefs.getString('taskora.$name');

  Future<void> set(String name, String? value) => value == null
      ? _prefs.remove('taskora.$name')
      : _prefs.setString('taskora.$name', value);

  /// Null too when the keychain can't be read (a phone restored from a
  /// backup): signing in again puts that right.
  Future<String?> token() async {
    try {
      return await _keychain.read(key: _token);
    } on Exception {
      return null;
    }
  }

  /// What this phone clocks in with at a server. It stays after signing
  /// out: the phone is still the same one.
  Future<String?> device(String server) async {
    try {
      return await _keychain.read(key: 'taskora.device.$server');
    } on Exception {
      return null;
    }
  }

  Future<void> setDevice(String server, String token) =>
      _keychain.write(key: 'taskora.device.$server', value: token);

  Future<void> setToken(String? token) => token == null
      ? _keychain.delete(key: _token)
      : _keychain.write(key: _token, value: token);
}
