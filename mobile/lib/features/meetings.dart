import 'package:go_router/go_router.dart';
import 'package:lucide_icons_flutter/lucide_icons.dart';
import 'package:material_ui/material_ui.dart';
import 'package:url_launcher/url_launcher.dart';

import '../api/types.dart';
import '../core/app.dart';
import '../ui/kit.dart';
import '../ui/ticking.dart';

const answerColors = {
  'accepted': 'green',
  'tentative': 'amber',
  'declined': 'red',
  'pending': 'gray',
};

/// Joining makes sense from a little before the start until the end.
bool canJoin(Meeting meeting, DateTime now) =>
    meeting.joinUrl != null &&
    meeting.status == 'scheduled' &&
    !now.isBefore(meeting.startsAt.subtract(const Duration(minutes: 15))) &&
    !now.isAfter(meeting.endsAt);

/// "10:00 – 11:00", on the company's clock like on the web.
String meetingTime(
  BuildContext context,
  Meeting meeting, {
  bool withDay = false,
}) {
  final format = context.format;
  final zone = context.session.company?.timezone;
  final start = withDay
      ? format.when(meeting.startsAt, zone)
      : format.time(meeting.startsAt, zone);

  return '$start – ${format.time(meeting.endsAt, zone)}';
}

/// Opens Teams, Meet or the browser, whichever the phone gives the link.
class JoinButton extends StatelessWidget {
  const JoinButton(this.url, {super.key});

  final String url;

  @override
  Widget build(BuildContext context) => AppButton(
    icon: LucideIcons.video,
    label: context.t('meetings.join'),
    onPressed: () =>
        launchUrl(Uri.parse(url), mode: LaunchMode.externalApplication),
  );
}

class MeetingRows extends StatelessWidget {
  const MeetingRows(this.meetings, {super.key});

  final List<Meeting> meetings;

  @override
  Widget build(BuildContext context) =>
      Ticking(every: const Duration(seconds: 30), builder: _rows);

  Widget _rows(BuildContext context, DateTime now) {
    final t = context.t;

    return Rows([
      for (final meeting in meetings)
        RowTile(
          title: meeting.title,
          detail: meetingTime(context, meeting),
          onTap: () => context.push('/meeting/${meeting.id}'),
          end: switch (meeting.myResponse) {
            _ when meeting.status == 'cancelled' => Pill(
              color: 'red',
              label: t('meetings.cancelledBadge'),
            ),
            _ when canJoin(meeting, now) => JoinButton(meeting.joinUrl!),
            final answer? => Pill(
              color: answerColors[answer]!,
              label: t('meetings.responses.$answer'),
            ),
            null => null,
          },
        ),
    ]);
  }
}
