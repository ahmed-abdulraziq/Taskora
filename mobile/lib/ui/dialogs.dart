import 'package:lucide_icons_flutter/lucide_icons.dart';
import 'package:material_ui/material_ui.dart';

import '../core/app.dart';
import '../core/format.dart';
import 'kit.dart';
import 'palette.dart';

/// Asks before something that can't be taken back.
Future<bool> confirm(
  BuildContext context,
  String question,
  String yes, [
  String? detail,
]) async =>
    await showDialog<bool>(
      context: context,
      builder: (context) => AlertDialog(
        title: Text(question),
        content: detail == null ? null : Text(detail),
        actions: [
          AppButton.ghost(
            label: context.t('common.cancel'),
            onPressed: () => Navigator.pop(context, false),
          ),
          AppButton.danger(
            label: yes,
            onPressed: () => Navigator.pop(context, true),
          ),
        ],
      ),
    ) ??
    false;

/// A panel from the bottom of the screen.
Future<T?> showPanel<T>(
  BuildContext context,
  String title,
  WidgetBuilder builder,
) => showModalBottomSheet<T>(
  context: context,
  isScrollControlled: true,
  useSafeArea: true,
  showDragHandle: true,
  builder: (context) => Padding(
    // Above the keyboard.
    padding: EdgeInsets.only(bottom: MediaQuery.viewInsetsOf(context).bottom),
    child: SingleChildScrollView(
      padding: EdgeInsets.fromLTRB(
        16,
        0,
        16,
        16 + MediaQuery.paddingOf(context).bottom,
      ),
      child: Column(
        mainAxisSize: MainAxisSize.min,
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: 12,
        children: [
          Say(title, size: TextSize.heading),
          builder(context),
        ],
      ),
    ),
  ),
);

class Option<T> {
  const Option(this.value, this.label, {this.lead});

  final T value;
  final String label;
  final Widget? lead;
}

/// Picks one from a list.
Future<T?> pick<T>(
  BuildContext context,
  String title,
  List<Option<T>> options, {
  T? chosen,
}) => showPanel<T>(
  context,
  title,
  (context) => Rows([
    for (final option in options)
      _OptionRow(
        option,
        chosen: option.value == chosen,
        onTap: () => Navigator.pop(context, option.value),
      ),
  ]),
);

/// Picks several; what is on when it closes.
Future<List<T>> pickMany<T>(
  BuildContext context,
  String title,
  List<Option<T>> options,
  List<T> chosen,
) async {
  var now = chosen;
  await showPanel<void>(
    context,
    title,
    (context) => StatefulBuilder(
      builder: (context, setState) => Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: 12,
        children: [
          Rows([
            for (final option in options)
              _OptionRow(
                option,
                chosen: now.contains(option.value),
                onTap: () => setState(
                  () => now = now.contains(option.value)
                      ? [...now.where((value) => value != option.value)]
                      : [...now, option.value],
                ),
              ),
          ]),
          AppButton(
            label: context.t('common.close'),
            onPressed: () => Navigator.pop(context),
          ),
        ],
      ),
    ),
  );

  return now;
}

class _OptionRow extends StatelessWidget {
  const _OptionRow(this.option, {required this.chosen, required this.onTap});

  final Option<Object?> option;
  final bool chosen;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) => Semantics(
    selected: chosen,
    child: RowTile(
      lead: option.lead,
      title: option.label,
      end: chosen
          ? Icon(
              LucideIcons.check,
              size: 18,
              color: Palette.of(context).primary,
            )
          : null,
      onTap: onTap,
    ),
  );
}

/// A calendar day (Y-m-d).
Future<String?> pickDay(
  BuildContext context,
  String? day, {
  String? min,
}) async {
  final start = dayToDate(day ?? min ?? todayIn(null));
  final first = min == null ? DateTime(2020) : dayToDate(min);
  final date = await showDatePicker(
    context: context,
    initialDate: start.isBefore(first) ? first : start,
    firstDate: first,
    lastDate: DateTime(start.year + 5, 12, 31),
  );

  return date == null ? null : dayOf(date);
}

/// A field for a day, which can be left empty when [onCleared] is there.
class DateField extends StatelessWidget {
  const DateField({
    required this.label,
    required this.value,
    required this.onChanged,
    this.onCleared,
    this.min,
    this.error,
    super.key,
  });

  final String label;
  final String? value;
  final ValueChanged<String> onChanged;
  final VoidCallback? onCleared;
  final String? min;
  final String? error;

  @override
  Widget build(BuildContext context) => Column(
    crossAxisAlignment: CrossAxisAlignment.stretch,
    children: [
      Select(
        label: label,
        value: value == null
            ? context.t('mobile.noDate')
            : context.format.longDay(value!),
        error: error,
        onTap: () async {
          final day = await pickDay(context, value, min: min);

          if (day != null) {
            onChanged(day);
          }
        },
      ),
      if (value != null && onCleared != null)
        AppButton.ghost(
          label: context.t('mobile.clearDate'),
          onPressed: onCleared!,
        ),
    ],
  );
}
