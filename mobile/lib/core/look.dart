import 'package:material_ui/material_ui.dart';

import 'settings.dart';
import 'words.dart';

/// The language and the theme: the person's choice, or the phone's.
class Look extends ChangeNotifier {
  Look._(this._settings, this._all, this._locale)
    : _theme =
          ThemeMode.values.asNameMap()[_settings.get('theme')] ??
          ThemeMode.system;

  static const locales = ['ar', 'en'];

  final Settings _settings;
  final Map<String, Words> _all;
  String _locale;
  ThemeMode _theme;

  static Future<Look> open(Settings settings) async {
    final phone = WidgetsBinding.instance.platformDispatcher.locale;
    final saved = settings.get('locale');

    return Look._(
      settings,
      {for (final locale in locales) locale: await Words.load(locale)},
      locales.contains(saved)
          ? saved!
          : (phone.languageCode == 'en' ? 'en' : 'ar'),
    );
  }

  String get locale => _locale;
  Words get words => _all[_locale]!;
  ThemeMode get theme => _theme;

  set locale(String next) {
    if (locales.contains(next) && next != _locale) {
      _locale = next;
      _settings.set('locale', next);
      notifyListeners();
    }
  }

  set theme(ThemeMode next) {
    _theme = next;
    _settings.set('theme', next.name);
    notifyListeners();
  }
}
