import 'dart:async';

import '../api/client.dart';
import '../api/types.dart';
import 'cache.dart';
import 'format.dart';
import 'look.dart';
import 'push.dart';
import 'session.dart';
import 'text.dart';

/// What asks for the notifications before a page's.
String? olderNotices(Json page) => switch (page['next']) {
  final String next => 'before=${Uri.encodeQueryComponent(next)}',
  _ => null,
};

/// Follows the bell while the app runs, and has the phone show what is new
/// in it: messages, mentions, tasks and meetings. Only a push can do so
/// once the phone has closed the app.
class Alerts {
  Alerts(this._cache, this._session, this._look, this._push) {
    _session.addListener(_follow);
  }

  final QueryCache _cache;
  final Session _session;
  final Look _look;
  final Push _push;
  String? _for;
  PagedQuery? _bell;
  DateTime? _since;

  /// Null until the server has said what was there to begin with.
  Set<String>? _known;

  void _follow() {
    final user = _session.user?.id;
    final company = _session.company?.slug;
    final next = user == null || company == null ? null : '$user|$company';

    if (next == _for) {
      return;
    }

    _for = next;
    _known = null;
    _bell
      ?..removeListener(_hear)
      ..watchers -= 1;
    _bell = null;

    if (next != null) {
      _since = DateTime.now();
      final bell = _bell = _cache.pages('notifications', olderNotices)
        ..behind = true
        ..watchers += 1
        ..addListener(_hear);
      _cache.ensure(bell);
    }
  }

  void _hear() {
    final bell = _bell!;

    // An answer kept from last time says nothing of what came since.
    if (bell.fetching ||
        bell.error != null ||
        !(bell.at?.isAfter(_since!) ?? false)) {
      return;
    }

    final notices = listOf(bell.pages.first, Notice.new);
    final known = _known;
    _known = {...?known, for (final notice in notices) notice.id};

    if (known == null) {
      unawaited(_push.prepare());

      return;
    }

    for (final notice in notices.reversed) {
      if (!notice.read && !known.contains(notice.id)) {
        _show(notice);
      }
    }
  }

  void _show(Notice notice) {
    final words = _look.words;
    final data = notice.data;
    final (:line, :detail) = noticeText(
      words,
      notice,
      Format(_look.locale, words).dateOrTime,
    );
    final (title, body) = notice.type == 'chat.message'
        ? (
            [data['from'], data['room']].nonNulls.join(' · '),
            '${data['preview'] ?? ''}' == ''
                ? words('chat.sentFiles')
                : '${data['preview']}',
          )
        : (_session.company!.name, detail == '' ? line : '$line\n$detail');

    unawaited(
      _push.alert(
        id: notice.id,
        title: title,
        body: body,
        data: {...data, 'type': notice.type, 'company': _session.company!.slug},
      ),
    );
  }
}
