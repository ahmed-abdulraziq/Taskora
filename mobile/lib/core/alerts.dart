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

/// Follows the chats and the bell while the app runs, and has the phone
/// show what is new in them: messages, mentions, tasks and meetings. Only a
/// push can do so once the phone has closed the app.
class Alerts {
  Alerts(this._cache, this._session, this._look, this._push) {
    _session.addListener(_follow);
  }

  final QueryCache _cache;
  final Session _session;
  final Look _look;
  final Push _push;
  String? _for;
  DateTime _since = DateTime.now();
  PagedQuery? _bell;
  Query? _chats;

  /// What was there already. Null until the server has said so.
  Set<String>? _notices;
  Map<int, ({DateTime at, int unread})>? _messages;

  void _follow() {
    final user = _session.user?.id;
    final company = _session.company?.slug;
    final next = user == null || company == null ? null : '$user|$company';

    if (next == _for) {
      return;
    }

    _for = next;
    _drop(_bell, _hearBell);
    _drop(_chats, _hearChats);
    _bell = null;
    _chats = null;
    _notices = null;
    _messages = null;

    if (next != null) {
      _since = DateTime.now();
      _take(_bell = _cache.pages('notifications', olderNotices), _hearBell);
      _take(_chats = _cache.query('chat'), _hearChats);
    }
  }

  void _take(Query query, void Function() hear) {
    query
      ..behind = true
      ..watchers += 1
      ..addListener(hear);
    _cache.ensure(query);
  }

  void _drop(Query? query, void Function() hear) => query
    ?..behind = false
    ..watchers -= 1
    ..removeListener(hear);

  /// An answer kept from last time says nothing of what came since.
  bool _answered(Query query) =>
      !query.fetching &&
      query.error == null &&
      (query.at?.isAfter(_since) ?? false);

  void _hearBell() {
    final bell = _bell!;

    if (!_answered(bell)) {
      return;
    }

    final notices = listOf(bell.pages.first, Notice.new);
    final known = _notices;
    _notices = {...?known, for (final notice in notices) notice.id};

    if (known == null) {
      unawaited(_push.prepare());

      return;
    }

    for (final notice in notices.reversed) {
      if (!notice.read && !known.contains(notice.id)) {
        _showNotice(notice);
      }
    }
  }

  /// Messages aren't in the bell: the chats count their own.
  void _hearChats() {
    final query = _chats!;

    if (!_answered(query)) {
      return;
    }

    final known = _messages;
    final next = _messages = {};

    for (final chat in listOf(query.data, Chat.new).reversed) {
      final last = chat.lastMessage;

      if (last == null) {
        continue;
      }

      next[chat.id] = (at: last.at, unread: chat.unread);
      final before = known?[chat.id];

      if (known != null &&
          chat.unread > 0 &&
          !last.mine &&
          (before == null ||
              last.at.isAfter(before.at) ||
              chat.unread > before.unread) &&
          _concerns(chat, last)) {
        _showMessage(chat, last);
      }
    }
  }

  /// As the server decides whom to push to (SendMessage): everyone in a
  /// direct or group chat who didn't mute it, and whoever is mentioned.
  bool _concerns(Chat chat, LastMessage last) {
    final text = last.text ?? '';

    return (chat.type != 'room' && !chat.muted) ||
        text.contains('@${_session.user!.name}') ||
        mentionsRoom(text);
  }

  void _showMessage(Chat chat, LastMessage last) => _show(
    'chat-${chat.id}',
    [last.from, if (chat.type == 'room') chat.name].nonNulls.join(' · '),
    last.text ?? _look.words('chat.sentFiles'),
    {'type': 'chat.message', 'conversation_id': chat.id},
  );

  void _showNotice(Notice notice) {
    final words = _look.words;
    final (:line, :detail) = noticeText(
      words,
      notice,
      Format(_look.locale, words).dateOrTime,
    );

    _show(
      notice.id,
      _session.company!.name,
      detail == '' ? line : '$line\n$detail',
      {...notice.data, 'type': notice.type},
    );
  }

  void _show(String id, String title, String body, Json data) => unawaited(
    _push.alert(
      id: id,
      title: title,
      body: body,
      data: {...data, 'company': _session.company!.slug},
    ),
  );
}
