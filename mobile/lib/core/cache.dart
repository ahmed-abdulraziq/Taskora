import 'dart:async';
import 'dart:convert';
import 'dart:io';

import 'package:flutter/widgets.dart';

import '../api/client.dart';

/// How often an open screen asks again while there are no live updates.
enum Poll {
  never,

  /// Every [QueryCache.poll], and not at all while live updates run.
  live,

  /// The same, and still once a minute while they do: for what the server
  /// announces no changes to.
  always,
}

/// One answer of the server, kept for every screen that shows it.
class Query extends ChangeNotifier {
  Query(this._load, {Object? kept, this.at}) : data = kept;

  final Future<Object?> Function() _load;

  Object? data;
  Object? error;
  bool fetching = false;
  DateTime? at;

  /// Something changed since, so [at] says nothing.
  bool stale = false;

  /// Asked for with the app behind others too, once a minute, for as long
  /// as the phone lets it run.
  bool behind = false;

  /// How many screens show it.
  int watchers = 0;

  /// The most any screen showing it asked for.
  Poll poll = Poll.never;
  int _run = 0;
  bool _disposed = false;

  /// Nothing to show yet, and nothing wrong yet.
  bool get pending => data == null && error == null;

  /// The latest call wins: an answer from before a change never lands on
  /// top of the one from after it.
  Future<void> fetch() async {
    final run = ++_run;
    fetching = true;
    _tell();

    try {
      final answer = await _tryTwice();

      if (run == _run) {
        data = answer;
        error = null;
        at = DateTime.now();
        stale = false;
      }
    } on Object catch (reason) {
      if (run == _run) {
        error = reason;
      }
    }

    if (run == _run) {
      fetching = false;
      _tell();
    }
  }

  /// The first answer is worth a second try; later ones come around again.
  Future<Object?> _tryTwice() async {
    try {
      return await _load();
    } on ApiError catch (error) {
      if (data != null || (error.status > 0 && error.status < 500)) {
        rethrow;
      }

      await Future<void>.delayed(const Duration(seconds: 1));

      return _load();
    }
  }

  void _tell() {
    if (!_disposed) {
      notifyListeners();
    }
  }

  @override
  void dispose() {
    _disposed = true;
    super.dispose();
  }
}

/// An answer that comes in pages; `data` is the list of those loaded.
class PagedQuery extends Query {
  factory PagedQuery(
    Future<Json> Function(String? page) load,
    String? Function(Json page) next, {
    Object? kept,
    DateTime? at,
  }) {
    late final PagedQuery query;

    // A refresh loads as many pages as were open.
    Future<Object?> loadAll() async {
      final pages = [await load(null)];

      while (pages.length < query._count && next(pages.last) != null) {
        pages.add(await load(next(pages.last)));
      }

      return pages;
    }

    return query = PagedQuery._(loadAll, load, next, kept: kept, at: at);
  }

  PagedQuery._(super._load, this._page, this._next, {super.kept, super.at});

  final Future<Json> Function(String? page) _page;
  final String? Function(Json page) _next;
  int _count = 1;
  bool fetchingMore = false;

  List<Json> get pages => (data as List?)?.cast<Json>() ?? const [];
  bool get hasMore => pages.isNotEmpty && _next(pages.last) != null;

  Future<void> more() async {
    if (!hasMore || fetchingMore) {
      return;
    }

    fetchingMore = true;
    _tell();
    final run = _run;

    try {
      final page = await _page(_next(pages.last));

      // A refresh in between has its own idea of what comes next.
      if (run == _run) {
        data = [...pages, page];
        _count = pages.length;
      }
    } on ApiError {
      // What is there stays; asking again is one press away.
    }

    fetchingMore = false;
    _tell();
  }
}

/// The server's answers, shared by the screens and kept on the phone to
/// open the app with when there is no signal (T-703). Answers are kept per
/// company: switching never shows another one's.
class QueryCache with WidgetsBindingObserver {
  QueryCache(this._api, {Directory? folder})
    : _file = folder == null ? null : File('${folder.path}/answers.json');

  static const poll = Duration(seconds: 20);
  static const _fresh = Duration(seconds: 15);
  static const _keep = Duration(days: 7);

  /// Raise when kept answers no longer fit what the screens expect.
  static const _version = 1;

  final ApiClient _api;
  final File? _file;
  final _queries = <String, Query>{};
  final _kept = <String, Json>{};
  Timer? _poller;
  Timer? _saver;
  int _ticks = 0;

  /// Whether live updates are running, so there is no need to ask again.
  bool live = false;

  Future<void> open() async {
    try {
      final json = jsonDecode(await _file!.readAsString()) as Json;
      final since = DateTime.now().subtract(_keep).toIso8601String();

      if (json['version'] == _version) {
        for (final MapEntry(:key, :value)
            in (json['answers'] as Json).entries) {
          if (((value as Json)['at'] as String).compareTo(since) > 0) {
            _kept[key] = value;
          }
        }
      }
    } on Object {
      // None yet, or a file cut short: the server has it all.
    }
  }

  /// Asks again now and then, and when the app comes back to the front.
  void start() {
    WidgetsBinding.instance.addObserver(this);
    _poller = Timer.periodic(poll, (_) => _tick());
  }

  void stop() {
    WidgetsBinding.instance.removeObserver(this);
    _poller?.cancel();
    _saver?.cancel();
  }

  @override
  void didChangeAppLifecycleState(AppLifecycleState state) {
    if (state == AppLifecycleState.resumed) {
      for (final query in _queries.values) {
        if (query.watchers > 0 && _isStale(query)) {
          unawaited(query.fetch());
        }
      }
    } else if (state == AppLifecycleState.paused) {
      unawaited(_save());
    }
  }

  void _tick() {
    final state = WidgetsBinding.instance.lifecycleState;

    final front = state == null || state == AppLifecycleState.resumed;
    _ticks++;

    for (final query in _queries.values) {
      final due = switch (query.poll) {
        _ when !front => query.behind && !live && _ticks % 3 == 0,
        Poll.never => false,
        Poll.live => !live,
        Poll.always => !live || _ticks % 3 == 0,
      };

      if (query.watchers > 0 && due && !query.fetching) {
        unawaited(query.fetch());
      }
    }
  }

  static String _key(String? company, String path) => '${company ?? ''}|$path';

  Query query(String path) {
    final key = _key(_api.company, path);
    final kept = _kept[key];

    return _queries[key] ??= _watch(
      Query(() => _api.get(path), kept: kept?['data'], at: _at(kept)),
    );
  }

  PagedQuery pages(String path, String? Function(Json page) next) {
    final key = '${_key(_api.company, path)}#pages';
    final kept = _kept[key];

    return (_queries[key] ??= _watch(
          PagedQuery(
            (page) => _api.get(
              page == null
                  ? path
                  : '$path${path.contains('?') ? '&' : '?'}$page',
            ),
            next,
            kept: kept?['data'],
            at: _at(kept),
          ),
        ))
        as PagedQuery;
  }

  static DateTime? _at(Json? kept) =>
      kept == null ? null : DateTime.parse(kept['at'] as String);

  Query _watch(Query query) => query
    ..addListener(() {
      if (!query.fetching && query.error == null) {
        _saver ??= Timer(const Duration(seconds: 2), _save);
      }
    });

  /// Asks for what a screen starts to show, unless it was asked just now.
  void ensure(Query query) {
    if (!query.fetching && _isStale(query)) {
      unawaited(query.fetch());
    }
  }

  bool _isStale(Query query) =>
      query.stale ||
      query.at == null ||
      query.error != null ||
      DateTime.now().difference(query.at!) > _fresh;

  /// Asks again for everything under these paths: "tasks" covers
  /// "tasks/WEB-1" and "tasks?status=1", not "tasks-of-others".
  void refresh(List<String> paths) {
    for (final MapEntry(:key, value: query) in _queries.entries) {
      final touched = paths.any((path) {
        final start = _key(_api.company, path);

        return key.startsWith(start) &&
            (key.length == start.length || '/?#'.contains(key[start.length]));
      });

      if (touched) {
        query.stale = true;

        if (query.watchers > 0) {
          unawaited(query.fetch());
        }
      }
    }
  }

  /// The person who comes next starts with nothing.
  Future<void> clear() async {
    _saver?.cancel();
    _saver = null;
    _queries.clear();
    _kept.clear();

    if (_file != null && _file.existsSync()) {
      await _file.delete();
    }
  }

  Object? kept(String name) => _kept['|$name']?['data'];

  /// Something kept here that isn't a path's answer.
  void keep(String name, Object data) {
    _kept['|$name'] = {'at': DateTime.now().toIso8601String(), 'data': data};
    _saver ??= Timer(const Duration(seconds: 2), _save);
  }

  Future<void> _save() async {
    _saver?.cancel();
    _saver = null;

    if (_file == null) {
      return;
    }

    for (final MapEntry(:key, value: query) in _queries.entries) {
      if (query.at != null && query.data != null) {
        final data = query.data;
        _kept[key] = {
          'at': query.at!.toIso8601String(),
          'data': query is PagedQuery ? [query.pages.first] : data,
        };
      }
    }

    try {
      await _file.writeAsString(
        jsonEncode({'version': _version, 'answers': _kept}),
      );
    } on FileSystemException {
      // A full phone still works, with a signal.
    }
  }
}
