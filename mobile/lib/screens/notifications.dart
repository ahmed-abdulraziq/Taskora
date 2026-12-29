import 'package:go_router/go_router.dart';
import 'package:lucide_icons_flutter/lucide_icons.dart';
import 'package:material_ui/material_ui.dart';

import '../api/types.dart';
import '../core/app.dart';
import '../core/push.dart';
import '../core/text.dart';
import '../ui/kit.dart';
import '../ui/palette.dart';
import '../ui/screen.dart';
import 'tabs.dart';

class NotificationsScreen extends StatefulWidget {
  const NotificationsScreen({super.key});

  @override
  State<NotificationsScreen> createState() => _NotificationsScreenState();
}

class _NotificationsScreenState extends State<NotificationsScreen>
    with Serving {
  void _open(Notice notice) {
    if (!notice.read) {
      act(
        () => context.app.api.post('notifications/${notice.id}/read'),
        touches: const ['notifications'],
        quiet: true,
      );
    }

    final screen = screenFor(notice.data);

    if (screen != '/notifications') {
      context.push(screen);
    }
  }

  @override
  Widget build(BuildContext context) {
    final t = context.t;
    final query = watchNotices();
    final notices = [
      for (final page in query.pages) ...listOf(page, Notice.new),
    ];

    return Scaffold(
      appBar: AppBar(
        title: Text(t('collaboration.notifications.title')),
        actions: [
          if ((query.pages.firstOrNull?['unread'] as int? ?? 0) > 0)
            AppIconButton(
              icon: LucideIcons.checkCheck,
              label: t('collaboration.notifications.markAllRead'),
              color: Palette.of(context).primary,
              onPressed: busy('all')
                  ? null
                  : () => act(
                      () => context.app.api.post('notifications/read'),
                      what: 'all',
                      touches: const ['notifications'],
                    ),
            ),
        ],
      ),
      body: PageBody(
        of: [query],
        children: () => [
          if (notices.isEmpty)
            Empty(
              icon: LucideIcons.bellOff,
              text: t('collaboration.notifications.empty'),
            )
          else
            Rows([for (final notice in notices) _row(context, notice)]),
          if (query.hasMore)
            AppButton.outline(
              label: t('collaboration.notifications.older'),
              busy: query.fetchingMore,
              onPressed: query.more,
            ),
        ],
      ),
    );
  }

  Widget _row(BuildContext context, Notice notice) {
    final colors = Palette.of(context);
    final format = context.format;
    final (:line, :detail) = noticeText(context.t, notice, format.dateOrTime);

    return RowTile(
      lines: 3,
      lead: CircleAvatar(
        radius: 4,
        backgroundColor: notice.read ? Colors.transparent : colors.primary,
      ),
      title: line,
      below: detail == ''
          ? null
          : Say.small(detail, color: colors.muted, lines: 2, natural: true),
      end: Say(
        format.recent(notice.createdAt),
        size: TextSize.tiny,
        color: colors.muted,
      ),
      onTap: () => _open(notice),
    );
  }
}
