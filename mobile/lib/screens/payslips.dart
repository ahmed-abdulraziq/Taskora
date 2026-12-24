import 'package:lucide_icons_flutter/lucide_icons.dart';
import 'package:material_ui/material_ui.dart';

import '../api/types.dart';
import '../core/app.dart';
import '../features/files.dart';
import '../ui/dialogs.dart';
import '../ui/kit.dart';
import '../ui/palette.dart';
import '../ui/screen.dart';

const _statusColors = {'draft': 'gray', 'approved': 'amber', 'paid': 'green'};

class PayslipsScreen extends StatefulWidget {
  const PayslipsScreen({super.key});

  @override
  State<PayslipsScreen> createState() => _PayslipsScreenState();
}

class _PayslipsScreenState extends State<PayslipsScreen> with Serving {
  @override
  Widget build(BuildContext context) {
    final t = context.t;
    final format = context.format;
    final query = watchPages(
      'erp/payslips',
      (page) => page['next_page_url'] == null
          ? null
          : 'page=${(page['current_page'] as int) + 1}',
    );
    final slips = [
      for (final page in query.pages) ...listOf(page, Payslip.new),
    ];

    return Scaffold(
      appBar: AppBar(title: Text(t('nav.erpPayslips'))),
      body: PageBody(
        of: [query],
        children: () => [
          if (slips.isEmpty)
            Empty(icon: LucideIcons.wallet, text: t('erp.payslips.emptyText'))
          else
            Rows([
              for (final slip in slips)
                RowTile(
                  title: format.month(slip.month),
                  detail: format.money(slip.net, slip.currency),
                  chevron: true,
                  end: Pill(
                    color: _statusColors[slip.status]!,
                    label: t('erp.payslips.states.${slip.status}'),
                  ),
                  onTap: () => showPanel<void>(
                    context,
                    format.month(slip.month),
                    (_) => _Slip(slip),
                  ),
                ),
            ]),
          if (query.hasMore)
            AppButton.outline(
              label: t('mobile.more'),
              busy: query.fetchingMore,
              onPressed: query.more,
            ),
        ],
      ),
    );
  }
}

class _Slip extends StatefulWidget {
  const _Slip(this.slip);

  final Payslip slip;

  @override
  State<_Slip> createState() => _SlipState();
}

class _SlipState extends State<_Slip> with Serving {
  @override
  Widget build(BuildContext context) {
    final t = context.t;
    final slip = widget.slip;

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: 12,
      children: [
        Panel(
          gap: 0,
          children: [
            Say.small(t('erp.payslips.net'), color: Palette.of(context).muted),
            Say(_money(slip.net), size: TextSize.title),
          ],
        ),
        _side(
          'earning',
          title: t('erp.payslips.earnings'),
          totalLabel: t('erp.payslips.gross'),
          total: slip.gross,
        ),
        _side(
          'deduction',
          title: t('erp.payslips.deductions'),
          totalLabel: t('erp.payslips.deductionsTotal'),
          total: slip.deductions,
        ),
        AppButton.outline(
          icon: LucideIcons.fileDown,
          label: t('erp.document.pdf'),
          busy: busy(),
          onPressed: () => act(
            () => openPdf(
              context.app.api,
              'erp/payslips/${slip.id}/pdf',
              'payslip-${slip.month}.pdf',
            ),
          ),
        ),
      ],
    );
  }

  String _money(String amount) =>
      context.format.money(amount, widget.slip.currency);

  Widget _side(
    String side, {
    required String title,
    required String totalLabel,
    required String total,
  }) {
    final t = context.t;
    final lines = [
      for (final line in widget.slip.lines)
        if (line.side == side) line,
    ];

    return Panel(
      children: [
        Say(title, weight: FontWeight.w600),
        for (final line in lines)
          _line(
            line.label ?? t('erp.payroll.lines.${line.kind}'),
            _money(line.amount),
          ),
        if (lines.isEmpty)
          Say.small(
            t('erp.payslips.noDeductions'),
            color: Palette.of(context).muted,
          ),
        _line(totalLabel, _money(total), strong: true),
      ],
    );
  }

  Widget _line(String label, String amount, {bool strong = false}) {
    final weight = strong ? FontWeight.w600 : null;

    return Row(
      spacing: 12,
      children: [
        Expanded(child: Say.small(label, weight: weight)),
        Say.small(amount, weight: weight),
      ],
    );
  }
}
