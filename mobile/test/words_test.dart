import 'dart:convert';
import 'dart:io';

import 'package:flutter_test/flutter_test.dart';
import 'package:taskora/core/words.dart';

/// What reads like a key but isn't one: kinds of events, and files.
const others = {
  'chat.updated',
  'chat.receipts',
  'chat.message',
  'github.activity',
};

Map<String, dynamic> read(String path) =>
    jsonDecode(File(path).readAsStringSync()) as Map<String, dynamic>;

/// Every word by its full key.
Map<String, String> flat(Map<String, dynamic> words, [String prefix = '']) => {
  for (final MapEntry(:key, :value) in words.entries)
    if (value is Map<String, dynamic>)
      ...flat(value, '$prefix$key.')
    else
      '$prefix$key': '$value',
};

List<String> slots(String text) =>
    [for (final match in RegExp(r'\{\{(\w+)\}\}').allMatches(text)) match[1]!]
      ..sort();

void main() {
  final ar = read('assets/words/ar.json');
  final en = read('assets/words/en.json');
  final known = flat(en).keys.toSet();

  test('the words are the web app’s own of today', () {
    for (final (locale, words) in [('ar', ar), ('en', en)]) {
      final web = read('../resources/js/i18n/locales/$locale.json');

      for (final MapEntry(key: section, :value) in words.entries) {
        final source = section == 'mobile'
            ? read('words/$locale.json')
            : web[section];

        expect(
          jsonEncode(value),
          jsonEncode(source),
          reason: '$section in $locale: run npm run mobile:words',
        );
      }
    }
  });

  test('every word is in both languages, with the same values in it', () {
    final (arabic, english) = (flat(ar), flat(en));

    expect(
      arabic.keys.where((key) => key.startsWith('mobile.')).toSet(),
      known.where((key) => key.startsWith('mobile.')).toSet(),
    );

    for (final key in known.where((key) => key.startsWith('mobile.'))) {
      expect(slots(arabic[key]!), slots(english[key]!), reason: key);
    }
  });

  test('every word a screen asks for exists', () {
    final missing = <String>[];
    final files = Directory('lib')
        .listSync(recursive: true)
        .whereType<File>()
        .where((file) => file.path.endsWith('.dart'));

    for (final file in files) {
      final code = file
          .readAsStringSync()
          .replaceAll(RegExp(r'^import .*\n', multiLine: true), '')
          .replaceAll("'app.taskora.mobile'", '');

      // 'time.title', whose first part is a section.
      for (final match in RegExp(r"'([a-zA-Z]+(?:\.\w+)+)'").allMatches(code)) {
        final key = match[1]!;

        if (en.containsKey(key.split('.').first) &&
            !known.contains(key) &&
            !others.contains(key)) {
          missing.add('${file.path}: $key');
        }
      }

      // Built from a value: 'tasks.priorities.$priority'.
      for (final match in RegExp(
        r"'([a-zA-Z]+(?:\.\w+)*\.)\$",
      ).allMatches(code)) {
        final prefix = match[1]!;

        if (en.containsKey(prefix.split('.').first) &&
            !known.any((key) => key.startsWith(prefix))) {
          missing.add('${file.path}: $prefix*');
        }
      }
    }

    expect(missing, isEmpty);
  });

  test('values and counts are filled in', () {
    final words = Words({
      'a': {'x': 'Hi {{name}}', 'n': '{{count}} days', 'n_one': 'One day'},
    });

    expect(words('a.x', {'name': 'Mona'}), 'Hi Mona');
    expect(words('a.n', {'count': 1}), 'One day');
    expect(words('a.n', {'count': 3}), '3 days');
  });
}
