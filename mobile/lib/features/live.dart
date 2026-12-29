import 'package:flutter/widgets.dart' hide Listener;

import '../core/app.dart';
import '../core/live.dart';

/// Calls back for each event on a private channel, while on screen.
class LiveChannel extends StatefulWidget {
  const LiveChannel({
    required this.channel,
    required this.onEvent,
    required this.child,
    super.key,
  });

  /// Null while it isn't known yet.
  final String? channel;
  final Listener onEvent;
  final Widget child;

  @override
  State<LiveChannel> createState() => _LiveChannelState();
}

class _LiveChannelState extends State<LiveChannel> {
  late Live _live;
  String? _channel;

  void _hear(String event) {
    if (mounted) {
      widget.onEvent(event);
    }
  }

  void _follow(String? channel) {
    if (channel != _channel) {
      if (_channel != null) {
        _live.unlisten(_channel!, _hear);
      }

      _channel = channel;

      if (channel != null) {
        _live.listen(channel, _hear);
      }
    }
  }

  @override
  void didChangeDependencies() {
    super.didChangeDependencies();
    _live = context.app.live;
    _follow(widget.channel);
  }

  @override
  void didUpdateWidget(LiveChannel old) {
    super.didUpdateWidget(old);
    _follow(widget.channel);
  }

  @override
  void dispose() {
    _follow(null);
    super.dispose();
  }

  @override
  Widget build(BuildContext context) => widget.child;
}

/// Asks again for a project's tasks and comments when anyone changes them.
class ProjectUpdates extends StatelessWidget {
  const ProjectUpdates({
    required this.projectId,
    required this.child,
    super.key,
  });

  final int? projectId;
  final Widget child;

  @override
  Widget build(BuildContext context) {
    final cache = context.app.cache;
    final company = context.session.company;

    return LiveChannel(
      channel: projectId == null || company == null
          ? null
          : 'company.${company.id}.project.$projectId',
      onEvent: (_) => cache.refresh(const ['tasks', 'projects', 'my-tasks']),
      child: child,
    );
  }
}
