import 'package:lucide_icons_flutter/lucide_icons.dart';
import 'package:material_ui/material_ui.dart';

import '../api/types.dart';
import '../core/app.dart';
import '../ui/kit.dart';
import '../ui/palette.dart';

enum ReachStatus { sent, delivered, seen }

/// How far a message got: who it reached, and who saw it.
typedef Reach = ({
  ReachStatus status,
  int total,
  List<int> delivered,
  List<int> seen,
});

/// The same rule as on the web (lib/chat-receipts.ts): a message is
/// delivered, and seen, once that goes for everyone it was sent to. People
/// who joined after it was sent don't count.
Reach reachOf(Message message, List<Receipt> receipts) {
  final people = [
    for (final receipt in receipts)
      if (!(receipt.joinedAt?.isAfter(message.createdAt) ?? false)) receipt,
  ];
  final delivered = [
    for (final receipt in people)
      if (receipt.deliveredId >= message.id) receipt.userId,
  ];
  final seen = [
    for (final receipt in people)
      if (receipt.readId >= message.id) receipt.userId,
  ];
  bool all(List<int> list) => people.isNotEmpty && list.length == people.length;

  return (
    status: all(seen)
        ? ReachStatus.seen
        : all(delivered)
        ? ReachStatus.delivered
        : ReachStatus.sent,
    total: people.length,
    delivered: delivered,
    seen: seen,
  );
}

/// One tick when sent, two when everyone got it, and two bright ones when
/// everyone saw it. For the coloured bubble of one's own messages.
class ReachMark extends StatelessWidget {
  const ReachMark(this.status, {super.key});

  final ReachStatus status;

  @override
  Widget build(BuildContext context) {
    final colors = Palette.of(context);
    final seen = status == ReachStatus.seen;

    return Icon(
      status == ReachStatus.sent ? LucideIcons.check : LucideIcons.checkCheck,
      size: 15,
      semanticLabel: context.t(switch (status) {
        ReachStatus.sent => 'chat.receipts.sent',
        ReachStatus.delivered => 'chat.receipts.delivered',
        ReachStatus.seen => 'chat.receipts.seen',
      }),
      // The bubble is dark on light screens, and light on dark ones.
      color: !seen
          ? colors.onPrimary.withValues(alpha: 0.75)
          : colors.dark
          ? const Color(0xffffffff)
          : const Color(0xff53eafd),
    );
  }
}

/// Who saw a message, and who only got it.
class ReachPeople extends StatelessWidget {
  const ReachPeople(this.reach, {required this.people, super.key});

  final Reach reach;
  final List<Person> people;

  @override
  Widget build(BuildContext context) {
    final t = context.t;
    final waiting = [
      for (final id in reach.delivered)
        if (!reach.seen.contains(id)) id,
    ];

    Widget line(String title, List<int> ids) => Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        Say.small(title, weight: FontWeight.w600),
        if (ids.isNotEmpty)
          Say.small(
            [
              for (final person in people)
                if (ids.contains(person.id)) person.name,
            ].join(' · '),
            lines: 4,
            color: Palette.of(context).muted,
          ),
      ],
    );

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: 8,
      children: [
        line(
          t('chat.receipts.seenBy', {
            'seen': reach.seen.length,
            'total': reach.total,
          }),
          reach.seen,
        ),
        if (waiting.isNotEmpty)
          line(
            t('chat.receipts.deliveredTo', {
              'delivered': reach.delivered.length,
              'total': reach.total,
            }),
            waiting,
          ),
      ],
    );
  }
}
