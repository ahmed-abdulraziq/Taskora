import 'package:go_router/go_router.dart';
import 'package:lucide_icons_flutter/lucide_icons.dart';
import 'package:material_ui/material_ui.dart';

import '../api/client.dart';
import '../api/types.dart';
import '../core/app.dart';
import '../core/cache.dart';
import '../features/timer.dart';
import '../ui/kit.dart';
import '../ui/palette.dart';
import '../ui/screen.dart';

String? _older(Json page) => switch (page['next']) {
  final String next => 'before=${Uri.encodeQueryComponent(next)}',
  _ => null,
};

extension WatchNotices<T extends StatefulWidget> on Serving<T> {
  PagedQuery watchNotices() =>
      watchPages('notifications', _older, poll: Poll.live);
}

/// The five tabs under every main screen.
class TabsScreen extends StatefulWidget {
  const TabsScreen({required this.shell, super.key});

  final StatefulNavigationShell shell;

  @override
  State<TabsScreen> createState() => _TabsScreenState();
}

class _TabsScreenState extends State<TabsScreen> with Serving {
  @override
  Widget build(BuildContext context) {
    final t = context.t;
    final push = context.app.push;
    final chats = listOf(watch('chat', poll: Poll.live).data, Chat.new);
    final unread = chats
        .where((chat) => !chat.muted)
        .fold(0, (sum, chat) => sum + chat.unread);

    // The running timer has a notification of its own.
    final timers = watch('timer', poll: Poll.always);
    final timer = watchTimer();

    if (timer != null) {
      push.showTimer(
        title: '${timer.task.ref} · ${timer.task.title}',
        since: timer.startedAt,
      );
    } else if (timers.data != null) {
      push.hideTimer();
    }

    return Scaffold(
      body: widget.shell,
      bottomNavigationBar: NavigationBar(
        height: 68,
        selectedIndex: widget.shell.currentIndex,
        onDestinationSelected: (i) => widget.shell.goBranch(
          i,
          // Pressing the open tab goes back to its start.
          initialLocation: i == widget.shell.currentIndex,
        ),
        destinations: [
          NavigationDestination(
            icon: const Icon(LucideIcons.house),
            label: t('mobile.tabs.today'),
          ),
          NavigationDestination(
            icon: const Icon(LucideIcons.listTodo),
            label: t('mobile.tabs.tasks'),
          ),
          NavigationDestination(
            icon: Badge.count(
              count: unread,
              isLabelVisible: unread > 0,
              child: const Icon(LucideIcons.messageCircle),
            ),
            label: t('nav.chat'),
          ),
          NavigationDestination(
            icon: const Icon(LucideIcons.calendarDays),
            label: t('nav.meetings'),
          ),
          NavigationDestination(
            icon: const Icon(LucideIcons.menu),
            label: t('common.more'),
          ),
        ],
      ),
    );
  }
}

/// A tab's title, with the bell.
class TabBarTop extends StatefulWidget implements PreferredSizeWidget {
  const TabBarTop(this.title, {super.key});

  final String title;

  @override
  Size get preferredSize => const Size.fromHeight(kToolbarHeight);

  @override
  State<TabBarTop> createState() => _TabBarTopState();
}

class _TabBarTopState extends State<TabBarTop> with Serving {
  @override
  Widget build(BuildContext context) {
    final t = context.t;
    final unread = watchNotices().pages.firstOrNull?['unread'] as int? ?? 0;

    return AppBar(
      centerTitle: false,
      title: Text(widget.title),
      actions: [
        Badge(
          isLabelVisible: unread > 0,
          smallSize: 9,
          alignment: AlignmentDirectional.topEnd,
          offset: const Offset(-8, 8),
          backgroundColor: Palette.of(context).danger,
          child: AppIconButton(
            icon: LucideIcons.bell,
            label: unread > 0
                ? t('collaboration.notifications.openUnread', {'count': unread})
                : t('collaboration.notifications.open'),
            onPressed: () => context.push('/notifications'),
          ),
        ),
        const SizedBox(width: 8),
      ],
    );
  }
}
