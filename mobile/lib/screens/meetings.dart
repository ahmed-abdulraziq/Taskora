import 'package:go_router/go_router.dart';
import 'package:lucide_icons_flutter/lucide_icons.dart';
import 'package:material_ui/material_ui.dart';

import '../api/types.dart';
import '../core/app.dart';
import '../core/format.dart';
import '../features/meetings.dart';
import '../features/people.dart';
import '../ui/kit.dart';
import '../ui/palette.dart';
import '../ui/screen.dart';
import '../ui/ticking.dart';
import 'tabs.dart';

class MeetingsScreen extends StatefulWidget {
  const MeetingsScreen({super.key});

  @override
  State<MeetingsScreen> createState() => _MeetingsScreenState();
}

class _MeetingsScreenState extends State<MeetingsScreen> with Serving {
  String _view = 'upcoming';

  @override
  Widget build(BuildContext context) {
    final t = context.t;
    final zone = context.session.company?.timezone;
    final query = watch(_view == 'past' ? 'meetings?view=past' : 'meetings');
    final days = <String, List<Meeting>>{};

    for (final meeting in listOf(query.data, Meeting.new)) {
      (days[todayIn(zone, meeting.startsAt)] ??= []).add(meeting);
    }

    return Scaffold(
      appBar: TabBarTop(t('nav.meetings')),
      body: Column(
        children: [
          Padding(
            padding: const EdgeInsets.fromLTRB(16, 12, 16, 0),
            child: Segments(
              value: _view,
              options: {
                'upcoming': t('meetings.tabs.upcoming'),
                'past': t('meetings.tabs.past'),
              },
              onChanged: (view) => setState(() => _view = view),
            ),
          ),
          Expanded(
            child: PageBody(
              of: [query],
              children: () => [
                if (days.isEmpty)
                  Empty(
                    icon: LucideIcons.calendarDays,
                    text: t('meetings.empty.$_view'),
                  ),
                for (final MapEntry(key: day, value: meetings) in days.entries)
                  Section(
                    title: context.format.longDay(day),
                    children: [MeetingRows(meetings)],
                  ),
              ],
            ),
          ),
        ],
      ),
    );
  }
}

class MeetingScreen extends StatefulWidget {
  const MeetingScreen({required this.meetingId, super.key});

  final String meetingId;

  @override
  State<MeetingScreen> createState() => _MeetingScreenState();
}

class _MeetingScreenState extends State<MeetingScreen> with Serving {
  @override
  Widget build(BuildContext context) {
    final query = watch('meetings/${widget.meetingId}');
    final meeting = dataOf(query.data, Meeting.new);

    return Scaffold(
      appBar: AppBar(title: Text(context.t('nav.meetings'))),
      body: Ticking(
        every: const Duration(seconds: 30),
        builder: (context, now) => PageBody(
          of: [query],
          children: () => _about(context, meeting!, now),
        ),
      ),
    );
  }

  List<Widget> _about(BuildContext context, Meeting meeting, DateTime now) {
    final t = context.t;
    final muted = Palette.of(context).muted;
    final open = meeting.status == 'scheduled' && now.isBefore(meeting.endsAt);

    return [
      Panel(
        children: [
          Say(meeting.title, size: TextSize.heading),
          Say(meetingTime(context, meeting, withDay: true)),
          Say.small(
            meeting.location ?? t('meetings.providers.${meeting.provider}'),
            color: muted,
          ),
          if (meeting.project case final project?)
            DotLabel(
              color: project.color,
              label: project.name,
              textColor: muted,
            ),
          if (meeting.status == 'cancelled')
            Align(
              alignment: AlignmentDirectional.centerStart,
              child: Pill(color: 'red', label: t('meetings.cancelledBadge')),
            ),
          if (meeting.description case final text? when text != '')
            Say(text, natural: true, selectable: true),
          if (open && meeting.joinUrl != null) JoinButton(meeting.joinUrl!),
        ],
      ),
      if (open && meeting.myResponse != null)
        Section(
          title: t('meetings.willYouAttend'),
          children: [
            Row(
              spacing: 8,
              children: [
                for (final answer in const [
                  'accepted',
                  'tentative',
                  'declined',
                ])
                  Expanded(child: _answer(context, meeting, answer)),
              ],
            ),
          ],
        ),
      if (meeting.agenda.isNotEmpty)
        Section(
          title: t('meetings.fields.agenda'),
          children: [
            Rows([
              for (final item in meeting.agenda)
                RowTile(
                  title: item.title,
                  end: item.durationMinutes == null
                      ? null
                      : Say.small(
                          t('meetings.minutesCount', {
                            'count': item.durationMinutes,
                          }),
                          color: muted,
                        ),
                ),
            ]),
          ],
        ),
      for (final (title, text) in [
        ('meetings.minutes', meeting.minutes),
        ('meetings.decisions', meeting.decisions),
      ])
        if (text != null && text != '')
          Section(
            title: t(title),
            children: [
              Panel(children: [Say(text, natural: true, selectable: true)]),
            ],
          ),
      if (meeting.actionItems.isNotEmpty)
        Section(
          title: t('meetings.actionItems'),
          children: [
            Rows([
              for (final item in meeting.actionItems)
                RowTile(
                  title: item.title,
                  detail: [
                    ?item.assignee?.name,
                    if (item.dueOn != null) context.format.day(item.dueOn!),
                  ].join(' · '),
                  chevron: item.taskRef != null,
                  onTap: item.taskRef == null
                      ? null
                      : () => context.push('/task/${item.taskRef}'),
                ),
            ]),
          ],
        ),
      Section(
        title:
            '${t('meetings.fields.attendees')} · '
            '${t('meetings.acceptedOf', {'accepted': meeting.acceptedCount, 'count': meeting.attendeeCount})}',
        children: [
          Rows([
            for (final attendee in meeting.attendees)
              RowTile(
                lead: Avatar(
                  name: attendee.person?.name ?? attendee.email ?? '?',
                  url: attendee.person?.avatarUrl,
                  size: 30,
                ),
                title:
                    attendee.person?.name ??
                    attendee.email ??
                    t('chat.formerMember'),
                detail: attendee.isOrganizer ? t('meetings.organizer') : null,
                end: Pill(
                  color: answerColors[attendee.response]!,
                  label: t('meetings.responses.${attendee.response}'),
                ),
              ),
          ]),
        ],
      ),
    ];
  }

  Widget _answer(BuildContext context, Meeting meeting, String answer) {
    final label = context.t('meetings.answers.$answer');
    void press() => act(
      () => context.app.api.post('meetings/${meeting.id}/respond', {
        'response': answer,
      }),
      what: answer,
      touches: const ['meetings'],
    );

    return meeting.myResponse == answer
        ? AppButton(label: label, enabled: !anyBusy, onPressed: press)
        : AppButton.outline(label: label, enabled: !anyBusy, onPressed: press);
  }
}
