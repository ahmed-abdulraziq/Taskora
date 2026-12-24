import 'package:go_router/go_router.dart';
import 'package:material_ui/material_ui.dart' show Scaffold;

import 'core/session.dart';
import 'screens/attendance.dart';
import 'screens/chat.dart';
import 'screens/chats.dart';
import 'screens/home_work.dart';
import 'screens/leave.dart';
import 'screens/meetings.dart';
import 'screens/more.dart';
import 'screens/new_task.dart';
import 'screens/notifications.dart';
import 'screens/outside.dart';
import 'screens/payslips.dart';
import 'screens/project.dart';
import 'screens/settings.dart';
import 'screens/sign_in.dart';
import 'screens/tabs.dart';
import 'screens/task.dart';
import 'screens/tasks.dart';
import 'screens/time.dart';
import 'screens/today.dart';
import 'ui/kit.dart';

/// The screens for someone who can't be in the app yet, by why.
const _outside = {'/loading', '/sign-in', '/offline', '/no-company'};

GoRouter makeRouter(Session session) => GoRouter(
  initialLocation: '/loading',
  refreshListenable: session,
  redirect: (_, state) {
    final due = switch (session.status) {
      Status.loading => '/loading',
      Status.signedOut => '/sign-in',
      Status.offline => '/offline',
      Status.signedIn when session.company == null => '/no-company',
      Status.signedIn => null,
    };

    // In the app, those screens lead to its first one.
    return due ?? (_outside.contains(state.matchedLocation) ? '/today' : null);
  },
  routes: [
    GoRoute(
      path: '/loading',
      builder: (_, _) => const Scaffold(body: Loading()),
    ),
    GoRoute(path: '/sign-in', builder: (_, _) => const SignInScreen()),
    GoRoute(path: '/offline', builder: (_, _) => const OfflineScreen()),
    GoRoute(path: '/no-company', builder: (_, _) => const NoCompanyScreen()),
    StatefulShellRoute.indexedStack(
      builder: (_, _, shell) => TabsScreen(shell: shell),
      branches: [
        for (final (path, screen) in const [
          ('/today', TodayScreen()),
          ('/tasks', TasksScreen()),
          ('/chats', ChatsScreen()),
          ('/meetings', MeetingsScreen()),
          ('/more', MoreScreen()),
        ])
          StatefulShellBranch(
            routes: [GoRoute(path: path, builder: (_, _) => screen)],
          ),
      ],
    ),
    GoRoute(
      path: '/new-task',
      builder: (_, state) => NewTaskScreen(
        projectKey: state.uri.queryParameters['project'],
        parentId: state.uri.queryParameters['parent'],
      ),
    ),
    GoRoute(
      path: '/task/:ref',
      builder: (_, state) => TaskScreen(taskRef: state.pathParameters['ref']!),
    ),
    GoRoute(
      path: '/project/:key',
      builder: (_, state) =>
          ProjectScreen(projectKey: state.pathParameters['key']!),
    ),
    GoRoute(path: '/new-chat', builder: (_, _) => const NewChatScreen()),
    GoRoute(
      path: '/chat/:id',
      builder: (_, state) => ChatScreen(
        chatId: state.pathParameters['id']!,
        thread: state.uri.queryParameters['thread'],
      ),
    ),
    GoRoute(
      path: '/meeting/:id',
      builder: (_, state) =>
          MeetingScreen(meetingId: state.pathParameters['id']!),
    ),
    GoRoute(
      path: '/notifications',
      builder: (_, _) => const NotificationsScreen(),
    ),
    GoRoute(path: '/time', builder: (_, _) => const TimeScreen()),
    GoRoute(path: '/attendance', builder: (_, _) => const AttendanceScreen()),
    GoRoute(path: '/leave', builder: (_, _) => const LeaveScreen()),
    GoRoute(path: '/leave/new', builder: (_, _) => const NewLeaveScreen()),
    GoRoute(path: '/home-work', builder: (_, _) => const HomeWorkScreen()),
    GoRoute(
      path: '/home-work/new',
      builder: (_, _) => const NewHomeWorkScreen(),
    ),
    GoRoute(path: '/payslips', builder: (_, _) => const PayslipsScreen()),
    GoRoute(path: '/settings', builder: (_, _) => const SettingsScreen()),
    GoRoute(
      path: '/delete-account',
      builder: (_, _) => const DeleteAccountScreen(),
    ),
  ],
);
