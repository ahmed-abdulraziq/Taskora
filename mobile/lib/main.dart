import 'dart:async';

import 'package:go_router/go_router.dart';
import 'package:material_ui/material_ui.dart';

import 'api/client.dart';
import 'core/app.dart';
import 'core/look.dart';
import 'core/push.dart';
import 'router.dart';
import 'ui/palette.dart';

Future<void> main() async {
  WidgetsFlutterBinding.ensureInitialized();
  runApp(TaskoraApp(app: await App.open()));
}

class TaskoraApp extends StatefulWidget {
  const TaskoraApp({required this.app, super.key});

  final App app;

  @override
  State<TaskoraApp> createState() => _TaskoraAppState();
}

class _TaskoraAppState extends State<TaskoraApp> {
  late final GoRouter _router = makeRouter(widget.app.session);

  @override
  void initState() {
    super.initState();
    unawaited(_open());
  }

  /// A tapped notification waits until it is known who is signed in.
  Future<void> _open() async {
    final app = widget.app;
    app.push.onOpen = _openPushed;
    await app.session.open();
    await app.push.start();
  }

  /// Opens what was tapped, in the company it is about.
  void _openPushed(Json data) {
    final session = widget.app.session;
    final company = data['company'];

    if (company is String &&
        company != '' &&
        company != session.company?.slug) {
      // Someone can have left the company since.
      if (!session.companies.any((c) => c.slug == company)) {
        return;
      }

      session.switchCompany(company);
    }

    if (session.company != null) {
      _router.push(screenFor(data));
    }
  }

  @override
  void dispose() {
    _router.dispose();
    widget.app.close();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) => AppScope(
    app: widget.app,
    child: Builder(
      builder: (context) => MaterialApp.router(
        title: 'Taskora',
        debugShowCheckedModeBanner: false,
        locale: Locale(context.app.look.locale),
        supportedLocales: [for (final locale in Look.locales) Locale(locale)],
        localizationsDelegates: GlobalMaterialLocalizations.delegates,
        theme: Palette.light.theme,
        darkTheme: Palette.night.theme,
        themeMode: context.app.look.theme,
        routerConfig: _router,
      ),
    ),
  );
}
