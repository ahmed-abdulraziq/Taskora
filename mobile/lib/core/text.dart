import 'dart:ui' show TextDirection;

import 'package:intl/intl.dart' show Bidi;

import '../api/client.dart';
import '../api/types.dart';
import 'words.dart';

/// The direction of what someone wrote, by its first letter: an English
/// line keeps its full stop at its end in the Arabic app too.
TextDirection directionOf(String text) =>
    Bidi.startsWithRtl(text) ? TextDirection.rtl : TextDirection.ltr;

/// Typed as "@room" to notify everyone in a room or group.
const roomMention = 'room';

/// The "@na" being typed just before the caret, if any.
({int start, String query})? mentionQuery(String text, int caret) {
  final match = RegExp(
    r'(^|\s)@([^\s@]{0,30})$',
    unicode: true,
  ).firstMatch(text.substring(0, caret));

  if (match == null) {
    return null;
  }

  final query = match[2]!;

  return (start: caret - query.length - 1, query: query);
}

/// People whose name matches, best matches first.
List<Person> matchPeople(List<Person> people, String query, [int limit = 6]) {
  final q = query.toLowerCase();
  final starts = people.where((p) => p.name.toLowerCase().startsWith(q));
  final contains = people.where(
    (p) =>
        !p.name.toLowerCase().startsWith(q) && p.name.toLowerCase().contains(q),
  );

  return [...starts, ...contains].take(limit).toList();
}

/// The people still mentioned by name ("@Mona Ali") in the text.
List<int> mentionedIds(String text, List<Person> people) => [
  for (final person in people)
    if (text.contains('@${person.name}')) person.id,
];

/// Whether the text mentions the whole room.
bool mentionsRoom(String text) => RegExp(
  '(^|\\s)@$roomMention(?![\\p{L}\\p{N}_])',
  unicode: true,
).hasMatch(text);

/// Splits a message so mentions of the given names stand out.
List<({String text, bool mention})> splitMentions(
  String text,
  List<String> names,
) {
  final tokens = [...names.where((n) => n.isNotEmpty), roomMention]
    ..sort((a, b) => b.length - a.length);
  final pattern = RegExp(
    tokens.map((name) => '@${RegExp.escape(name)}').join('|'),
  );
  final parts = <({String text, bool mention})>[];

  text.splitMapJoin(
    pattern,
    onMatch: (match) {
      parts.add((text: match[0]!, mention: true));

      return '';
    },
    onNonMatch: (rest) {
      if (rest.isNotEmpty) {
        parts.add((text: rest, mention: false));
      }

      return '';
    },
  );

  return parts;
}

/// What a notification says, in the reader's language (T-403): the line and
/// the detail under it, as in the web app's lib/notifications.ts.
({String line, String detail}) noticeText(
  Words t,
  Notice notice,
  String Function(String) formatDate,
) {
  final Json data = notice.data;
  String str(String name) => '${data[name] ?? ''}';
  String date(String name) => data[name] == null ? '' : formatDate(str(name));
  String join(List<String> parts) =>
      parts.where((part) => part != '').join(' · ');

  final by = str('by') == ''
      ? t('collaboration.notifications.someone')
      : str('by');
  final ref = data['number'] == null
      ? str('project_key')
      : '${str('project_key')}-${str('number')}';

  return switch (notice.type) {
    // Many at once, from an imported file.
    'task.assigned' when (num.tryParse(str('count')) ?? 0) > 1 => (
      line: t('collaboration.notifications.lines.assignedMany', {
        'by': by,
        'n': str('count'),
        'ref': ref,
      }),
      detail: str('title'),
    ),
    'task.assigned' => (
      line: t('collaboration.notifications.lines.assigned', {
        'by': by,
        'ref': ref,
      }),
      detail: str('title'),
    ),
    'comment.mentioned' => (
      line: t('collaboration.notifications.lines.mentioned', {
        'by': by,
        'ref': ref,
      }),
      detail: str('excerpt') == '' ? str('title') : str('excerpt'),
    ),
    'task.due_soon' => (
      line: t('collaboration.notifications.lines.dueSoon', {
        'ref': ref,
        'date': date('due_on'),
      }),
      detail: str('title'),
    ),
    'meeting.invited' => (
      line: t('collaboration.notifications.lines.meeting'),
      detail: join([str('title'), date('starts_at')]),
    ),
    'github.activity' => (
      line: t('github.events.${str('event')}', {
        // Names and branches read left to right inside an Arabic line.
        'by': str('by') == '' ? by : '\u2066$by\u2069',
        'ref': '\u2066${str('ref')}\u2069',
        'count': data['count'] ?? 0,
      }),
      detail: join([str('repository'), str('title')]),
    ),
    // A kind from a newer server.
    _ => (line: str('title'), detail: ''),
  };
}
