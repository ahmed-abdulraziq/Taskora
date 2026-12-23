import 'package:flutter/services.dart';
import 'package:lucide_icons_flutter/lucide_icons.dart';
import 'package:material_ui/material_ui.dart';

import '../api/client.dart';
import '../core/app.dart';
import '../core/server.dart';
import '../features/files.dart';
import '../ui/kit.dart';
import '../ui/palette.dart';
import '../ui/screen.dart';

enum _Step { server, password, code, recovery }

class SignInScreen extends StatefulWidget {
  const SignInScreen({super.key});

  @override
  State<SignInScreen> createState() => _SignInScreenState();
}

class _SignInScreenState extends State<SignInScreen> with Serving {
  final _email = TextEditingController();
  final _password = TextEditingController();
  final _code = TextEditingController();
  late final _typed = Listenable.merge([_email, _password, _code]);
  _Step? _step;

  @override
  void dispose() {
    _email.dispose();
    _password.dispose();
    _code.dispose();
    super.dispose();
  }

  void _go(_Step step) => setState(() {
    _step = step;
    _code.clear();
    failure = null;
  });

  Future<void> _submit(_Step step) async {
    final code = _code.text.trim();
    final signedIn = await act(
      () => context.session.signIn({
        'email': _email.text.trim(),
        'password': _password.text,
        if (step == _Step.code) 'code': code,
        if (step == _Step.recovery) 'recovery_code': code,
      }),
      quiet: true,
    );

    if (signedIn) {
      TextInput.finishAutofillContext();
    } else if (mounted && step == _Step.password && problem('code') != null) {
      // Two-factor sign-in is on: the password was right.
      _go(_Step.code);
    }
  }

  Future<void> _browse() => act(
    () async {
      try {
        await context.session.signInWithBrowser();
      } on PlatformException {
        // No browser to open, for one.
        throw ApiError.unreachable;
      }
    },
    what: 'browser',
    quiet: true,
  );

  @override
  Widget build(BuildContext context) {
    final t = context.t;
    final look = context.app.look;
    final server = context.session.server;
    final step = server == '' ? _Step.server : _step ?? _Step.password;

    return Scaffold(
      body: SafeArea(
        child: Column(
          children: [
            Expanded(
              child: Center(
                child: SingleChildScrollView(
                  padding: const EdgeInsets.all(24),
                  child: ConstrainedBox(
                    constraints: const BoxConstraints(maxWidth: 440),
                    child: Column(
                      crossAxisAlignment: CrossAxisAlignment.stretch,
                      spacing: 24,
                      children: [
                        const _Brand(),
                        if (step == _Step.server)
                          _ServerForm(onDone: () => _go(_Step.password))
                        else
                          ListenableBuilder(
                            listenable: _typed,
                            builder: (context, _) => _form(context, step),
                          ),
                      ],
                    ),
                  ),
                ),
              ),
            ),
            Row(
              mainAxisAlignment: MainAxisAlignment.center,
              children: [
                AppButton.ghost(
                  icon: LucideIcons.languages,
                  label: t('language.switchTo'),
                  onPressed: () =>
                      look.locale = look.locale == 'ar' ? 'en' : 'ar',
                ),
                if (step != _Step.server)
                  AppButton.ghost(
                    icon: LucideIcons.server,
                    label: t('mobile.server.short'),
                    onPressed: () => _go(_Step.server),
                  ),
              ],
            ),
          ],
        ),
      ),
    );
  }

  Widget _form(BuildContext context, _Step step) {
    final t = context.t;
    final colors = Palette.of(context);
    final complaint =
        problem('email') ?? problem('code') ?? problem('recovery_code');
    final asking = step == _Step.password;

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: 14,
      children: [
        if (asking)
          AutofillGroup(
            child: Column(
              spacing: 14,
              children: [
                Field(
                  key: const Key('email'),
                  label: t('common.email'),
                  controller: _email,
                  placeholder: t('common.emailPlaceholder'),
                  keyboard: TextInputType.emailAddress,
                  autofill: AutofillHints.email,
                  error: complaint,
                  ltr: true,
                ),
                Field(
                  key: const Key('password'),
                  label: t('common.password'),
                  controller: _password,
                  autofill: AutofillHints.password,
                  secret: true,
                  ltr: true,
                  onSubmitted: () => _submit(step),
                ),
              ],
            ),
          )
        else ...[
          Say.small(
            t(
              step == _Step.code
                  ? 'auth.twoFactor.codeDescription'
                  : 'auth.twoFactor.recoveryDescription',
            ),
            color: colors.muted,
          ),
          Field(
            key: ValueKey(step),
            label: t(
              step == _Step.code
                  ? 'auth.twoFactor.codeTitle'
                  : 'auth.twoFactor.recoveryTitle',
            ),
            controller: _code,
            autofocus: true,
            keyboard: step == _Step.code ? TextInputType.number : null,
            autofill: step == _Step.code ? AutofillHints.oneTimeCode : null,
            error: complaint,
            ltr: true,
            onSubmitted: () => _submit(step),
          ),
          AppButton.ghost(
            label: t(
              step == _Step.code
                  ? 'auth.twoFactor.useRecovery'
                  : 'auth.twoFactor.useCode',
            ),
            onPressed: () =>
                _go(step == _Step.code ? _Step.recovery : _Step.code),
          ),
        ],
        if (complaint == null && failure != null)
          Say.small(errorText(context, failure!), color: colors.danger),
        AppButton(
          label: t('common.logIn'),
          busy: busy(),
          enabled:
              _email.text.trim() != '' &&
              _password.text != '' &&
              (asking || _code.text.trim() != ''),
          onPressed: () => _submit(step),
        ),
        if (!asking)
          AppButton.ghost(
            label: t('common.back'),
            onPressed: () => _go(_Step.password),
          )
        else
          ..._other(context),
      ],
    );
  }

  /// What the server's own pages are for.
  List<Widget> _other(BuildContext context) {
    final t = context.t;
    final info = context.session.info;

    if (info == null) {
      return const [];
    }

    return [
      if (info.browserSignIn case final providers?)
        AppButton.outline(
          icon: LucideIcons.globe,
          label: t(switch (providers) {
            [_, _, ...] => 'mobile.signIn.both',
            ['google'] => 'mobile.signIn.google',
            ['microsoft'] => 'mobile.signIn.microsoft',
            // Passkeys work there too.
            _ => 'mobile.signIn.browser',
          }),
          busy: busy('browser'),
          enabled: !busy(),
          onPressed: _browse,
        ),
      Row(
        mainAxisAlignment: MainAxisAlignment.spaceBetween,
        children: [
          Flexible(
            child: AppButton.ghost(
              label: t('auth.login.forgot'),
              onPressed: () => openPage(info.link('forgot_password')),
            ),
          ),
          Flexible(
            child: AppButton.ghost(
              label: t('common.signUp'),
              onPressed: () => openPage(info.link('register')),
            ),
          ),
        ],
      ),
    ];
  }
}

class _Brand extends StatelessWidget {
  const _Brand();

  @override
  Widget build(BuildContext context) => Column(
    spacing: 12,
    children: [
      ClipRRect(
        borderRadius: BorderRadius.circular(18),
        child: Image.asset(
          'assets/icon.png',
          width: 64,
          height: 64,
          cacheWidth: 256,
          excludeFromSemantics: true,
        ),
      ),
      Say(context.t('app.name'), size: TextSize.title),
      Say.small(
        context.t('app.tagline'),
        center: true,
        color: Palette.of(context).muted,
      ),
    ],
  );
}

/// Which Taskora to sign in to, checked before it is kept.
class _ServerForm extends StatefulWidget {
  const _ServerForm({required this.onDone});

  final VoidCallback onDone;

  @override
  State<_ServerForm> createState() => _ServerFormState();
}

class _ServerFormState extends State<_ServerForm> with Serving {
  TextEditingController? _address;

  @override
  void dispose() {
    _address?.dispose();
    super.dispose();
  }

  Future<void> _save() async {
    final found = await act(
      () => context.session.setServer(normalizeServer(_address!.text)),
      quiet: true,
    );

    if (found) {
      widget.onDone();
    }
  }

  @override
  Widget build(BuildContext context) {
    final t = context.t;
    final server = context.session.server;
    final address = _address ??= TextEditingController(text: server);

    return ListenableBuilder(
      listenable: address,
      builder: (context, _) => Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: 14,
        children: [
          Field(
            key: const Key('server'),
            label: t('mobile.server.title'),
            hint: t('mobile.server.hint'),
            error: failure == null ? null : t('mobile.server.failed'),
            controller: address,
            placeholder: 'taskora.example.com',
            keyboard: TextInputType.url,
            onSubmitted: _save,
            ltr: true,
          ),
          AppButton(
            label: t('common.continue'),
            busy: busy(),
            enabled: normalizeServer(address.text) != '',
            onPressed: _save,
          ),
          if (server != '')
            AppButton.ghost(
              label: t('common.cancel'),
              onPressed: widget.onDone,
            ),
        ],
      ),
    );
  }
}
