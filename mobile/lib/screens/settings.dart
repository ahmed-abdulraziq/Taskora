import 'package:go_router/go_router.dart';
import 'package:lucide_icons_flutter/lucide_icons.dart';
import 'package:material_ui/material_ui.dart';
import 'package:package_info_plus/package_info_plus.dart';

import '../api/types.dart';
import '../core/app.dart';
import '../features/files.dart';
import '../ui/dialogs.dart';
import '../ui/kit.dart';
import '../ui/palette.dart';
import '../ui/screen.dart';

class SettingsScreen extends StatefulWidget {
  const SettingsScreen({super.key});

  @override
  State<SettingsScreen> createState() => _SettingsScreenState();
}

class _SettingsScreenState extends State<SettingsScreen> with Serving {
  final _version = PackageInfo.fromPlatform();

  void _setLocale(String locale) {
    context.app.look.locale = locale;
    // Emails and pushes follow the language, so the server hears of it.
    act(() => context.app.api.patch('me/locale', {'locale': locale}));
  }

  @override
  Widget build(BuildContext context) {
    final t = context.t;
    final look = context.app.look;
    final info = context.session.info;
    final query = watch('me/devices');

    return Scaffold(
      appBar: AppBar(title: Text(t('common.settings'))),
      body: PageBody(
        of: [query],
        children: () => [
          Section(
            title: t('language.label'),
            children: [
              Segments(
                value: look.locale,
                options: const {'ar': 'العربية', 'en': 'English'},
                onChanged: _setLocale,
              ),
            ],
          ),
          Section(
            title: t('settings.appearance'),
            children: [
              Segments(
                value: look.theme,
                options: {
                  ThemeMode.system: t('settings.system'),
                  ThemeMode.light: t('settings.light'),
                  ThemeMode.dark: t('settings.dark'),
                },
                onChanged: (theme) => look.theme = theme,
              ),
            ],
          ),
          Section(
            title: t('devices.title'),
            children: [
              Rows([
                for (final device in listOf(query.data, Device.new))
                  _device(context, device),
              ]),
            ],
          ),
          Rows([
            if (info != null) ...[
              RowTile(
                title: t('mobile.privacy'),
                chevron: true,
                onTap: () => openPage(info.link('privacy')),
              ),
              RowTile(
                title: t('mobile.terms'),
                chevron: true,
                onTap: () => openPage(info.link('terms')),
              ),
            ],
            RowTile(
              icon: LucideIcons.trash2,
              danger: true,
              title: t('deleteAccount.title'),
              onTap: () => context.push('/delete-account'),
            ),
          ]),
          FutureBuilder(
            future: _version,
            builder: (context, version) => Say(
              '${t('app.name')} ${version.data?.version ?? ''} · '
              '${context.session.server}',
              size: TextSize.tiny,
              center: true,
              color: Palette.of(context).muted,
            ),
          ),
        ],
      ),
    );
  }

  Widget _device(BuildContext context, Device device) {
    final t = context.t;

    return RowTile(
      icon: LucideIcons.smartphone,
      title: device.name,
      detail: switch (device.lastUsedAt) {
        _ when device.current => t('mobile.thisDevice'),
        final time? => t('devices.lastUsed', {
          'date': context.format.dateTime(time),
        }),
        null => t('devices.neverUsed'),
      },
      end: device.current
          ? null
          : AppButton.ghost(
              label: t('devices.signOut'),
              busy: busy(device.id),
              onPressed: () => act(
                () => context.app.api.delete('me/devices/${device.id}'),
                what: device.id,
                touches: const ['me/devices'],
              ),
            ),
    );
  }
}

/// Apple wants an account made for an app to be closable in it (T-707).
class DeleteAccountScreen extends StatefulWidget {
  const DeleteAccountScreen({super.key});

  @override
  State<DeleteAccountScreen> createState() => _DeleteAccountScreenState();
}

class _DeleteAccountScreenState extends State<DeleteAccountScreen>
    with Serving {
  final _proof = TextEditingController();

  @override
  void dispose() {
    _proof.dispose();
    super.dispose();
  }

  Future<void> _delete(String field) async {
    final t = context.t;
    final session = context.session;
    final sure = await confirm(
      context,
      t('deleteAccount.confirmTitle'),
      t('deleteAccount.title'),
    );

    if (sure && mounted) {
      final deleted = await act(
        () => context.app.api.delete('me', {field: _proof.text}),
        quiet: true,
      );

      if (deleted) {
        await session.leave();
      }
    }
  }

  @override
  Widget build(BuildContext context) {
    final t = context.t;
    // Someone who only signs in with Google or Microsoft types their email.
    final secret = context.session.user?.hasPassword ?? true;
    final field = secret ? 'password' : 'email';

    return Scaffold(
      appBar: AppBar(title: Text(t('deleteAccount.title'))),
      body: ListenableBuilder(
        listenable: _proof,
        builder: (context, _) => PageBody(
          children: () => [
            Panel(
              children: [
                Say(t('deleteAccount.confirmTitle'), weight: FontWeight.w600),
                Say.small(
                  t('deleteAccount.confirmBody'),
                  color: Palette.of(context).muted,
                ),
              ],
            ),
            Field(
              label: t(secret ? 'common.password' : 'common.email'),
              controller: _proof,
              secret: secret,
              ltr: true,
              error: failure?.errors.values.firstOrNull?.firstOrNull ?? trouble,
            ),
            AppButton.danger(
              label: t('deleteAccount.title'),
              busy: busy(),
              enabled: _proof.text != '',
              onPressed: () => _delete(field),
            ),
          ],
        ),
      ),
    );
  }
}
