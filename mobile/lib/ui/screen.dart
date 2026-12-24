import 'dart:async';

import 'package:material_ui/material_ui.dart';

import '../api/client.dart';
import '../core/app.dart';
import '../core/cache.dart';
import 'palette.dart';

/// What a screen does with the server: [watch] what it shows, and [act] on
/// what is pressed.
mixin Serving<T extends StatefulWidget> on State<T> {
  final _shown = <Query>{};
  final _asked = <Query, Poll>{};
  final _busy = <Object>{};
  bool _building = false;

  /// Why the last quiet [act] failed, for the form to show.
  ApiError? failure;

  /// The answer to a GET, kept up to date while the screen is open. Call it
  /// from build.
  Query watch(String path, {Poll poll = Poll.never}) =>
      _show(context.app.cache.query(path), poll);

  /// The same for a path that comes in pages.
  PagedQuery watchPages(
    String path,
    String? Function(Json page) next, {
    Poll poll = Poll.never,
  }) => _show(context.app.cache.pages(path, next), poll);

  Q _show<Q extends Query>(Q query, Poll poll) {
    // From another widget's build, this one's list would be lost.
    assert(context.debugDoingBuild, 'Call watch from build itself.');

    if (!_building) {
      _building = true;
      _asked.clear();
      // What this build no longer asks for is let go after it.
      WidgetsBinding.instance.addPostFrameCallback((_) {
        _building = false;

        if (mounted) {
          _shown.difference(_asked.keys.toSet()).forEach(_drop);
        }
      });
    }

    _asked[query] = poll;

    if (_shown.add(query)) {
      final cache = context.app.cache;
      query
        ..watchers += 1
        ..addListener(_changed);
      scheduleMicrotask(() => cache.ensure(query));
    }

    if (poll.index > query.poll.index) {
      query.poll = poll;
    }

    return query;
  }

  void _drop(Query query) {
    _shown.remove(query);
    query
      ..removeListener(_changed)
      ..watchers -= 1;

    if (query.watchers == 0) {
      query.poll = Poll.never;
    }
  }

  void _changed() {
    if (mounted) {
      setState(() {});
    }
  }

  bool busy([Object what = '']) => _busy.contains(what);

  bool get anyBusy => _busy.isNotEmpty;

  /// The complaint about a form's field.
  String? problem(String field) => failure?.field(field);

  /// What is wrong with a form apart from its fields.
  String? get trouble => switch (failure) {
    null => null,
    ApiError(status: 422, :final errors) when errors.isNotEmpty => null,
    final error => errorText(context, error),
  };

  /// A change on the server. Says what went wrong, or keeps it in
  /// [failure] when [quiet], and asks again for the paths it touches.
  /// True when it went through.
  Future<bool> act(
    Future<void> Function() run, {
    Object what = '',
    List<String> touches = const [],
    bool quiet = false,
  }) async {
    final cache = context.app.cache;
    setState(() {
      _busy.add(what);
      failure = null;
    });
    ApiError? error;

    try {
      await run();
    } on ApiError catch (reason) {
      error = reason;
    }

    cache.refresh(touches);

    if (mounted) {
      setState(() {
        _busy.remove(what);
        failure = quiet ? error : null;
      });

      if (error != null && !quiet) {
        toast(context, errorText(context, error), wrong: true);
      }
    }

    return error == null;
  }

  @override
  void dispose() {
    for (final query in [..._shown]) {
      _drop(query);
    }

    super.dispose();
  }
}

/// What to tell the person about a failed request.
String errorText(BuildContext context, Object error) {
  final t = context.t;

  if (error is! ApiError) {
    return t('common.somethingWentWrong');
  }

  return switch (error.status) {
    0 => t('mobile.errors.offline'),
    // Laravel's own refusal is always in English.
    403
        when const {
          '',
          'This action is unauthorized.',
        }.contains(error.message) =>
      t('mobile.errors.forbidden'),
    404 => t('mobile.errors.notFound'),
    429 => t('mobile.errors.tooMany'),
    >= 500 => t('common.somethingWentWrong'),
    _ => error.message == '' ? t('common.somethingWentWrong') : error.message,
  };
}

/// One line at the bottom that says what happened, then leaves.
void toast(BuildContext context, String text, {bool wrong = false}) {
  ScaffoldMessenger.of(context)
    ..hideCurrentSnackBar()
    ..showSnackBar(
      SnackBar(
        content: Text(text),
        backgroundColor: wrong ? Palette.of(context).danger : null,
      ),
    );
}
