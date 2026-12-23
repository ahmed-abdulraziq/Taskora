import 'package:material_ui/material_ui.dart';

import '../core/app.dart';
import '../features/files.dart';
import '../ui/kit.dart';
import '../ui/palette.dart';

/// Signed in, but the server can't be reached and nothing is kept.
class OfflineScreen extends StatelessWidget {
  const OfflineScreen({super.key});

  @override
  Widget build(BuildContext context) {
    final t = context.t;
    final session = context.session;

    return _Outside(
      text: t('mobile.errors.offline'),
      children: [
        AppButton(label: t('mobile.retry'), onPressed: session.reload),
        AppButton.ghost(label: t('common.logOut'), onPressed: session.leave),
      ],
    );
  }
}

/// Someone who signed up but isn't in a company yet; that is on the web.
class NoCompanyScreen extends StatelessWidget {
  const NoCompanyScreen({super.key});

  @override
  Widget build(BuildContext context) {
    final t = context.t;
    final session = context.session;

    return _Outside(
      title: t('nav.noCompany'),
      text: t('mobile.noCompany'),
      children: [
        AppButton(
          label: t('mobile.openWeb'),
          onPressed: () => openPage('${session.server}/dashboard'),
        ),
        AppButton.outline(label: t('mobile.retry'), onPressed: session.reload),
        AppButton.ghost(label: t('common.logOut'), onPressed: session.signOut),
      ],
    );
  }
}

class _Outside extends StatelessWidget {
  const _Outside({required this.text, required this.children, this.title});

  final String? title;
  final String text;
  final List<Widget> children;

  @override
  Widget build(BuildContext context) => Scaffold(
    body: SafeArea(
      child: Center(
        child: SingleChildScrollView(
          padding: const EdgeInsets.all(32),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: 16,
            children: [
              if (title != null)
                Say(title!, size: TextSize.heading, center: true),
              Say(text, center: true, color: Palette.of(context).muted),
              ...children,
            ],
          ),
        ),
      ),
    ),
  );
}
