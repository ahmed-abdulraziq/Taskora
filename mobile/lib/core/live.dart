import 'dart:async';
import 'dart:convert';
import 'dart:math';

import 'package:flutter/foundation.dart';
import 'package:web_socket_channel/web_socket_channel.dart';

import '../api/client.dart';
import 'cache.dart';
import 'server.dart';
import 'session.dart';

typedef Listener = void Function(String event);

/// The live updates connection (T-703), when the server runs Reverb: the
/// same channels and events as the web app, in Pusher's protocol. Events
/// carry only ids; the screens ask the API again.
class Live {
  Live(this._api, this._cache, this._session) {
    _session.addListener(_follow);
  }

  final ApiClient _api;
  final QueryCache _cache;
  final Session _session;
  final _listeners = <String, List<Listener>>{};
  WebSocketChannel? _socket;
  Timer? _again;
  Uri? _address;
  String? _socketId;
  String? _own;
  int _failures = 0;

  /// Connects while someone is signed in, and hears about them: the bell,
  /// the chat list and unread counts.
  void _follow() {
    final live = _session.info?.live;
    final user = _session.user;
    final company = _session.company;
    final own = user == null || company == null
        ? null
        : 'company.${company.id}.user.${user.id}';

    if (own != _own) {
      if (_own != null) {
        unlisten(_own!, _onOwn);
      }

      _own = own;

      if (own != null) {
        listen(own, _onOwn);
      }
    }

    // A server that calls itself localhost is at the address we reach it by.
    final address = live == null || user == null
        ? null
        : Uri(
            scheme: live.secure ? 'wss' : 'ws',
            host: live.host == 'localhost'
                ? hostOf(_session.server)
                : live.host,
            port: live.port,
            path: '/app/${live.key}',
            queryParameters: {
              'protocol': '7',
              'client': 'taskora-app',
              'version': '1',
            },
          );

    if (address != _address) {
      _address = address;
      _failures = 0;
      _hangUp();
      _connect();
    }
  }

  /// A new message can be a new notification too.
  void _onOwn(String event) =>
      _cache.refresh([if (event == 'chat.updated') 'chat', 'notifications']);

  void listen(String channel, Listener listener) {
    final all = _listeners[channel] ??= [];
    all.add(listener);

    if (all.length == 1) {
      unawaited(_subscribe(channel));
    }
  }

  /// A project and its task are open at once: the last to leave closes it.
  void unlisten(String channel, Listener listener) {
    final all = _listeners[channel]?..remove(listener);

    if (all != null && all.isEmpty) {
      _listeners.remove(channel);
      _say('pusher:unsubscribe', {'channel': 'private-$channel'});
    }
  }

  Future<void> _connect() async {
    final address = _address;

    if (address == null) {
      return;
    }

    final socket = _socket = WebSocketChannel.connect(address);
    void lost([Object? _]) {
      if (identical(socket, _socket)) {
        _hangUp();
        _retry();
      }
    }

    socket.stream.listen(
      (text) => _hear(jsonDecode(text as String) as Json),
      onError: lost,
      onDone: lost,
      cancelOnError: true,
    );

    try {
      await socket.ready;
    } on Object {
      lost();
    }
  }

  void _retry() {
    final seconds = min(60, 2 << min(_failures++, 5));
    _again = Timer(Duration(seconds: seconds), _connect);
  }

  void _hangUp() {
    _again?.cancel();
    _cache.live = false;
    _socketId = null;
    final socket = _socket;
    _socket = null;
    unawaited(socket?.sink.close().catchError((_) => null));
  }

  void _hear(Json message) {
    final event = message['event'] as String;

    switch (event) {
      case 'pusher:connection_established':
        final data = jsonDecode(message['data'] as String) as Json;
        final missed = _failures > 0;
        _socketId = data['socket_id'] as String;
        _failures = 0;
        _cache.live = true;
        _listeners.keys.forEach(_subscribe);

        if (missed) {
          // What happened while the line was down.
          _cache.refresh(const ['chat', 'notifications', 'tasks', 'my-tasks']);
        }
      case 'pusher:ping':
        _say('pusher:pong', const {});
      case _ when !event.startsWith('pusher'):
        final channel = '${message['channel']}'.replaceFirst('private-', '');

        for (final listener in [...?_listeners[channel]]) {
          listener(event);
        }
    }
  }

  Future<void> _subscribe(String channel) async {
    final id = _socketId;

    if (id == null) {
      return;
    }

    try {
      final answer = await _api.post('broadcasting/auth', {
        'socket_id': id,
        'channel_name': 'private-$channel',
      });

      if (id == _socketId && _listeners.containsKey(channel)) {
        _say('pusher:subscribe', {
          'channel': 'private-$channel',
          'auth': answer['auth'],
        });
      }
    } on ApiError catch (error) {
      debugPrint('No live updates on $channel: $error');
    }
  }

  void _say(String event, Json data) {
    if (_socketId != null) {
      _socket?.sink.add(jsonEncode({'event': event, 'data': data}));
    }
  }
}
