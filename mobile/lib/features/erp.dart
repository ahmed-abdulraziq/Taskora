import 'package:go_router/go_router.dart';
import 'package:lucide_icons_flutter/lucide_icons.dart';
import 'package:material_ui/material_ui.dart';

import '../api/types.dart';
import '../core/app.dart';
import '../core/cache.dart';
import '../core/format.dart';
import '../ui/kit.dart';
import '../ui/palette.dart';
import '../ui/screen.dart';

/// What clocking in or a leave changes.
const erpTouches = ['erp'];

extension WatchErp<T extends StatefulWidget> on Serving<T> {
  /// What the ERP has for this person: attendance, leave and pay. A company
  /// without the ERP answers 404, and guests 403: the app then hides it.
  Query watchErp() => watch('erp/me');
}

MyErp? erpOf(Query query) => dataOf(query.data, MyErp.new);

/// Clocks in or out; the time is the server's.
class ClockCard extends StatefulWidget {
  const ClockCard(this.erp, {super.key});

  final MyErp erp;

  @override
  State<ClockCard> createState() => _ClockCardState();
}

class _ClockCardState extends State<ClockCard> with Serving {
  @override
  Widget build(BuildContext context) {
    final t = context.t;
    final open = widget.erp.clockedIn;
    final today = widget.erp.today;
    final note = switch (today) {
      null => null,
      _ when today.status == 'leave' => t('erp.attendance.onLeaveToday'),
      _ when today.status == 'off' => t('erp.attendance.offToday'),
      _ when today.seconds > 0 => t('erp.attendance.doneToday', {
        'time': formatDuration(today.seconds),
      }),
      _ => null,
    };
    final way = open == null ? 'in' : 'out';
    void clock() => act(
      () => context.app.api.post('erp/attendance/$way'),
      touches: erpTouches,
    );

    return Panel(
      children: [
        Row(
          spacing: 12,
          children: [
            Expanded(
              child: InkWell(
                onTap: () => context.push('/attendance'),
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Say(
                      open != null
                          ? t('erp.attendance.inSince', {
                              'time': context.format.time(
                                open.inAt,
                                context.session.company?.timezone,
                              ),
                            })
                          : (today?.entries.isNotEmpty ?? false)
                          ? t('erp.attendance.outNow')
                          : t('erp.attendance.notYet'),
                      weight: FontWeight.w600,
                    ),
                    if (note != null)
                      Say.small(note, color: Palette.of(context).muted),
                  ],
                ),
              ),
            ),
            if (open == null)
              AppButton(
                icon: LucideIcons.logIn,
                label: t('erp.attendance.in'),
                busy: busy(),
                onPressed: clock,
              )
            else
              AppButton.outline(
                icon: LucideIcons.logOut,
                label: t('erp.attendance.out'),
                busy: busy(),
                onPressed: clock,
              ),
          ],
        ),
      ],
    );
  }
}
