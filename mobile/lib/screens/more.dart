import 'package:go_router/go_router.dart';
import 'package:lucide_icons_flutter/lucide_icons.dart';
import 'package:material_ui/material_ui.dart';

import '../core/app.dart';
import '../features/erp.dart';
import '../ui/dialogs.dart';
import '../ui/kit.dart';
import '../ui/palette.dart';
import '../ui/screen.dart';
import 'tabs.dart';

class MoreScreen extends StatefulWidget {
  const MoreScreen({super.key});

  @override
  State<MoreScreen> createState() => _MoreScreenState();
}

class _MoreScreenState extends State<MoreScreen> with Serving {
  Future<void> _signOut() async {
    final t = context.t;
    final session = context.session;

    if (await confirm(context, t('mobile.confirmLogOut'), t('common.logOut'))) {
      await session.signOut();
    }
  }

  @override
  Widget build(BuildContext context) {
    final t = context.t;
    final colors = Palette.of(context);
    final session = context.session;
    final user = session.user;
    final erp = erpOf(watchErp());

    return Scaffold(
      appBar: TabBarTop(t('common.more')),
      body: PageBody(
        children: () => [
          Panel(
            children: [
              Row(
                spacing: 12,
                children: [
                  Avatar.of(user, size: 48),
                  Expanded(
                    child: Column(
                      crossAxisAlignment: CrossAxisAlignment.start,
                      children: [
                        Say(user?.name ?? '', size: TextSize.heading),
                        Say.small(user?.email ?? '', color: colors.muted),
                      ],
                    ),
                  ),
                ],
              ),
            ],
          ),
          Rows([
            RowTile(
              icon: LucideIcons.bell,
              title: t('collaboration.notifications.title'),
              chevron: true,
              onTap: () => context.push('/notifications'),
            ),
            RowTile(
              icon: LucideIcons.clock,
              title: t('time.title'),
              chevron: true,
              onTap: () => context.push('/time'),
            ),
          ]),
          if (erp != null)
            Section(
              title: t('nav.erpMe'),
              children: [
                Rows([
                  RowTile(
                    icon: LucideIcons.fingerprintPattern,
                    title: t('nav.erpAttendance'),
                    chevron: true,
                    onTap: () => context.push('/attendance'),
                  ),
                  RowTile(
                    icon: LucideIcons.calendarCheck,
                    title: t('nav.erpLeave'),
                    end: Count(erp.leaveToReview),
                    chevron: true,
                    onTap: () => context.push('/leave'),
                  ),
                  RowTile(
                    icon: LucideIcons.house,
                    title: t('erp.home.title'),
                    end: Count(erp.homeToReview),
                    chevron: true,
                    onTap: () => context.push('/home-work'),
                  ),
                  RowTile(
                    icon: LucideIcons.wallet,
                    title: t('nav.erpPayslips'),
                    chevron: true,
                    onTap: () => context.push('/payslips'),
                  ),
                ]),
              ],
            ),
          if (session.companies.length > 1)
            Section(
              title: t('nav.switchCompany'),
              children: [
                Rows([
                  for (final company in session.companies)
                    RowTile(
                      lead: Avatar(
                        name: company.name,
                        url: company.logoUrl,
                        size: 30,
                      ),
                      title: company.name,
                      detail: t('roles.${company.role}'),
                      end: company.id == session.company?.id
                          ? Icon(
                              LucideIcons.check,
                              size: 18,
                              color: colors.primary,
                            )
                          : null,
                      onTap: () => session.switchCompany(company.slug),
                    ),
                ]),
              ],
            ),
          Rows([
            RowTile(
              icon: LucideIcons.settings,
              title: t('common.settings'),
              chevron: true,
              onTap: () => context.push('/settings'),
            ),
            RowTile(
              icon: LucideIcons.logOut,
              danger: true,
              title: t('common.logOut'),
              onTap: _signOut,
            ),
          ]),
        ],
      ),
    );
  }
}
