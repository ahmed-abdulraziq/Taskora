import 'dart:async';

import 'package:flutter/widgets.dart';

/// Builds again every so often, for what depends on the time of day.
class Ticking extends StatefulWidget {
  const Ticking({required this.every, required this.builder, super.key});

  final Duration every;
  final Widget Function(BuildContext context, DateTime now) builder;

  @override
  State<Ticking> createState() => _TickingState();
}

class _TickingState extends State<Ticking> {
  late final Timer _timer;

  @override
  void initState() {
    super.initState();
    _timer = Timer.periodic(widget.every, (_) => setState(() {}));
  }

  @override
  void dispose() {
    _timer.cancel();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) => widget.builder(context, DateTime.now());
}
