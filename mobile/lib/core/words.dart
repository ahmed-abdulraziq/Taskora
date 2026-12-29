import 'dart:convert';

import 'package:flutter/services.dart';

/// The words of one language (assets/words, made by tool/words.mjs), asked
/// for by key and filled in the way the web app's i18next does it.
class Words {
  Words(Map<String, dynamic> words) : _words = {} {
    _flatten(words, '');
  }

  final Map<String, String> _words;

  static Future<Words> load(String locale) async => Words(
    jsonDecode(await rootBundle.loadString('assets/words/$locale.json'))
        as Map<String, dynamic>,
  );

  Iterable<String> get keys => _words.keys;

  void _flatten(Map<String, dynamic> words, String prefix) {
    words.forEach((key, value) {
      if (value is Map<String, dynamic>) {
        _flatten(value, '$prefix$key.');
      } else {
        _words['$prefix$key'] = '$value';
      }
    });
  }

  /// "Hi {{name}}" with its values. `count` picks the wording for one.
  String call(String key, [Map<String, Object?> values = const {}]) {
    final one = values['count'] == 1 ? _words['${key}_one'] : null;
    final text = one ?? _words[key];

    assert(text != null, 'No words for "$key". Run tool/words.mjs.');

    return (text ?? key).replaceAllMapped(
      RegExp(r'\{\{(\w+)\}\}'),
      (match) => '${values[match[1]] ?? ''}',
    );
  }
}
