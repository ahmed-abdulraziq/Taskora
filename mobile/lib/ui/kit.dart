import 'package:lucide_icons_flutter/lucide_icons.dart';
import 'package:material_ui/material_ui.dart';

import '../api/types.dart';
import '../core/app.dart';
import '../core/cache.dart';
import '../core/format.dart';
import '../core/text.dart';
import 'palette.dart';
import 'screen.dart';

enum TextSize { title, heading, body, small, tiny }

/// The side the app's language starts on, whatever the text's own does.
TextAlign startOf(BuildContext context) =>
    Directionality.of(context) == TextDirection.rtl
    ? TextAlign.right
    : TextAlign.left;

/// Text in one of the app's sizes; headings are heavier by themselves.
class Say extends StatelessWidget {
  const Say(
    this.text, {
    this.size = TextSize.body,
    this.weight,
    this.color,
    this.center = false,
    this.lines,
    this.natural = false,
    this.selectable = false,
    super.key,
  });

  const Say.small(
    this.text, {
    this.weight,
    this.color,
    this.center = false,
    this.lines,
    this.natural = false,
    super.key,
  }) : size = TextSize.small,
       selectable = false;

  final String text;
  final TextSize size;
  final FontWeight? weight;

  /// The palette's text colour unless given.
  final Color? color;
  final bool center;
  final int? lines;

  /// Someone's own words: read in their own direction.
  final bool natural;
  final bool selectable;

  static TextStyle style(
    BuildContext context,
    TextSize size, {
    FontWeight? weight,
    Color? color,
  }) {
    final (points, height) = switch (size) {
      TextSize.title => (24.0, 1.5),
      TextSize.heading => (17.0, 1.5),
      TextSize.body => (15.0, 1.55),
      TextSize.small => (13.0, 1.5),
      TextSize.tiny => (11.0, 1.4),
    };

    return TextStyle(
      fontSize: points,
      height: height,
      fontWeight:
          weight ??
          (size == TextSize.title || size == TextSize.heading
              ? FontWeight.w600
              : FontWeight.w400),
      color: color ?? Palette.of(context).text,
    );
  }

  @override
  Widget build(BuildContext context) {
    final style = Say.style(context, size, weight: weight, color: color);
    final align = center ? TextAlign.center : startOf(context);
    final direction = natural ? directionOf(text) : null;

    return selectable
        ? SelectableText(
            text,
            style: style,
            textDirection: direction,
            textAlign: align,
          )
        : Text(
            text,
            style: style,
            textDirection: direction,
            textAlign: align,
            maxLines: lines,
            overflow: lines == null ? null : TextOverflow.ellipsis,
          );
  }
}

/// A scrolling page: pull down to refresh, a spinner the first time, and
/// the reason with a retry when there is nothing to show.
class PageBody extends StatelessWidget {
  const PageBody({
    required this.children,
    this.of = const [],
    this.footer,
    this.gap = 20,
    this.bottom = 32,
    super.key,
  });

  /// What it shows; built once all of it is there.
  final List<Query> of;
  final List<Widget> Function() children;
  final Widget? footer;
  final double gap;
  final double bottom;

  @override
  Widget build(BuildContext context) {
    final failed = of
        .where((q) => q.error != null && q.data == null)
        .firstOrNull;

    if (failed != null) {
      return Failed(error: failed.error!, retry: failed.fetch);
    }

    if (of.any((q) => q.pending)) {
      return const Loading();
    }

    final list = ListView(
      physics: const AlwaysScrollableScrollPhysics(),
      keyboardDismissBehavior: ScrollViewKeyboardDismissBehavior.onDrag,
      padding: EdgeInsets.fromLTRB(
        16,
        16,
        16,
        bottom + (footer == null ? MediaQuery.paddingOf(context).bottom : 0),
      ),
      children: spaced(children(), gap),
    );

    return Column(
      children: [
        Expanded(
          child: of.isEmpty
              ? list
              : RefreshIndicator.adaptive(
                  onRefresh: () => of.map((q) => q.fetch()).wait,
                  child: list,
                ),
        ),
        ?footer,
      ],
    );
  }
}

List<Widget> spaced(List<Widget> children, double gap) => [
  for (final (i, child) in children.indexed) ...[
    if (i > 0) SizedBox(height: gap),
    child,
  ],
];

class Loading extends StatelessWidget {
  const Loading({super.key});

  @override
  Widget build(BuildContext context) =>
      const Center(child: CircularProgressIndicator.adaptive());
}

class Failed extends StatelessWidget {
  const Failed({required this.error, required this.retry, super.key});

  final Object error;
  final VoidCallback retry;

  @override
  Widget build(BuildContext context) => Center(
    child: Padding(
      padding: const EdgeInsets.all(32),
      child: Column(
        mainAxisSize: MainAxisSize.min,
        spacing: 16,
        children: [
          Say(
            errorText(context, error),
            center: true,
            color: Palette.of(context).muted,
          ),
          AppButton.outline(label: context.t('mobile.retry'), onPressed: retry),
        ],
      ),
    ),
  );
}

class Empty extends StatelessWidget {
  const Empty({required this.icon, required this.text, super.key});

  final IconData icon;
  final String text;

  @override
  Widget build(BuildContext context) {
    final muted = Palette.of(context).muted;

    return Padding(
      padding: const EdgeInsets.symmetric(vertical: 32),
      child: Column(
        spacing: 10,
        children: [
          Icon(icon, size: 28, color: muted),
          Say.small(text, center: true, color: muted),
        ],
      ),
    );
  }
}

class Panel extends StatelessWidget {
  const Panel({
    required this.children,
    this.padding = const EdgeInsets.all(14),
    this.gap = 10,
    super.key,
  });

  final List<Widget> children;
  final EdgeInsetsGeometry padding;
  final double gap;

  @override
  Widget build(BuildContext context) {
    final colors = Palette.of(context);

    return Material(
      color: colors.card,
      clipBehavior: Clip.antiAlias,
      shape: RoundedRectangleBorder(
        borderRadius: BorderRadius.circular(14),
        side: BorderSide(color: colors.border),
      ),
      child: Padding(
        padding: padding,
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: gap,
          children: children,
        ),
      ),
    );
  }
}

/// A titled group.
class Section extends StatelessWidget {
  const Section({
    required this.title,
    required this.children,
    this.action,
    super.key,
  });

  final String title;
  final Widget? action;
  final List<Widget> children;

  @override
  Widget build(BuildContext context) => Column(
    crossAxisAlignment: CrossAxisAlignment.stretch,
    spacing: 8,
    children: [
      Row(
        children: [
          Expanded(
            child: Semantics(
              header: true,
              child: Say.small(
                title,
                weight: FontWeight.w600,
                color: Palette.of(context).muted,
              ),
            ),
          ),
          ?action,
        ],
      ),
      ...children,
    ],
  );
}

/// Rows in one card, with a line between them.
class Rows extends StatelessWidget {
  const Rows(this.children, {super.key});

  final List<Widget> children;

  @override
  Widget build(BuildContext context) => Panel(
    padding: EdgeInsets.zero,
    gap: 0,
    children: [
      for (final (i, child) in children.indexed) ...[
        if (i > 0) const Divider(),
        child,
      ],
    ],
  );
}

class RowTile extends StatelessWidget {
  const RowTile({
    required this.title,
    this.icon,
    this.lead,
    this.detail,
    this.below,
    this.end,
    this.chevron = false,
    this.danger = false,
    this.lines = 2,
    this.onTap,
    super.key,
  });

  final String title;
  final IconData? icon;
  final Widget? lead;
  final String? detail;

  /// Something richer than [detail] under the title.
  final Widget? below;
  final Widget? end;
  final bool chevron;
  final bool danger;
  final int lines;
  final VoidCallback? onTap;

  @override
  Widget build(BuildContext context) {
    final colors = Palette.of(context);

    return InkWell(
      onTap: onTap,
      child: ConstrainedBox(
        constraints: const BoxConstraints(minHeight: 52),
        child: Padding(
          padding: const EdgeInsets.symmetric(horizontal: 14, vertical: 10),
          child: Row(
            spacing: 12,
            children: [
              if (icon != null)
                Icon(
                  icon,
                  size: 20,
                  color: danger ? colors.danger : colors.muted,
                ),
              ?lead,
              Expanded(
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  spacing: 2,
                  children: [
                    Say(
                      title,
                      weight: FontWeight.w500,
                      color: danger ? colors.danger : null,
                      lines: lines,
                      natural: true,
                    ),
                    if (detail != null && detail != '')
                      Say.small(detail!, color: colors.muted, lines: 2),
                    ?below,
                  ],
                ),
              ),
              if (end != null)
                ConstrainedBox(
                  constraints: BoxConstraints(
                    maxWidth: MediaQuery.sizeOf(context).width * 0.5,
                  ),
                  child: end,
                ),
              if (chevron)
                Icon(
                  LucideIcons.chevronRightDir,
                  size: 18,
                  color: colors.muted,
                ),
            ],
          ),
        ),
      ),
    );
  }
}

enum _Kind { filled, outline, danger, ghost }

/// A button with a label, an icon and a spinner while it works.
class AppButton extends StatelessWidget {
  const AppButton({
    required this.label,
    required this.onPressed,
    this.icon,
    this.busy = false,
    this.enabled = true,
    super.key,
  }) : _kind = _Kind.filled;

  const AppButton.outline({
    required this.label,
    required this.onPressed,
    this.icon,
    this.busy = false,
    this.enabled = true,
    super.key,
  }) : _kind = _Kind.outline;

  const AppButton.danger({
    required this.label,
    required this.onPressed,
    this.icon,
    this.busy = false,
    this.enabled = true,
    super.key,
  }) : _kind = _Kind.danger;

  const AppButton.ghost({
    required this.label,
    required this.onPressed,
    this.icon,
    this.busy = false,
    this.enabled = true,
    super.key,
  }) : _kind = _Kind.ghost;

  final String label;
  final VoidCallback onPressed;
  final IconData? icon;
  final bool busy;
  final bool enabled;
  final _Kind _kind;

  @override
  Widget build(BuildContext context) {
    final colors = Palette.of(context);
    final press = enabled && !busy ? onPressed : null;
    final child = Row(
      mainAxisSize: MainAxisSize.min,
      mainAxisAlignment: MainAxisAlignment.center,
      spacing: 8,
      children: [
        if (busy)
          const SizedBox.square(
            dimension: 18,
            child: CircularProgressIndicator(strokeWidth: 2),
          )
        else if (icon != null)
          Icon(icon, size: 18),
        Flexible(child: Text(label, textAlign: TextAlign.center)),
      ],
    );

    return switch (_kind) {
      _Kind.filled => FilledButton(onPressed: press, child: child),
      _Kind.danger => FilledButton(
        onPressed: press,
        style: FilledButton.styleFrom(
          backgroundColor: colors.danger,
          foregroundColor: colors.background,
        ),
        child: child,
      ),
      _Kind.outline => OutlinedButton(onPressed: press, child: child),
      _Kind.ghost => TextButton(onPressed: press, child: child),
    };
  }
}

/// A round button that is only an icon, with its name for screen readers.
class AppIconButton extends StatelessWidget {
  const AppIconButton({
    required this.icon,
    required this.label,
    required this.onPressed,
    this.color,
    this.filled = false,
    this.dot = false,
    super.key,
  });

  final IconData icon;
  final String label;

  /// Null when it can't be pressed now.
  final VoidCallback? onPressed;
  final Color? color;
  final bool filled;

  /// Marks something new behind it, on the icon's corner.
  final bool dot;

  @override
  Widget build(BuildContext context) {
    final colors = Palette.of(context);
    final color = this.color ?? colors.text;

    return IconButton(
      icon: Badge(
        isLabelVisible: dot,
        smallSize: 9,
        backgroundColor: colors.danger,
        child: Icon(icon, size: 20),
      ),
      tooltip: label,
      onPressed: onPressed,
      color: color,
      style: filled
          ? IconButton.styleFrom(
              backgroundColor: color,
              foregroundColor: colors.onPrimary,
              disabledBackgroundColor: color.withValues(alpha: 0.4),
              disabledForegroundColor: colors.onPrimary,
            )
          : null,
    );
  }
}

/// A labelled text box.
class Field extends StatelessWidget {
  const Field({
    required this.controller,
    this.label,
    this.error,
    this.hint,
    this.placeholder,
    this.ltr = false,
    this.secret = false,
    this.multiline = false,
    this.autofocus = false,
    this.maxLength,
    this.keyboard,
    this.autofill,
    this.onSubmitted,
    super.key,
  });

  final TextEditingController controller;
  final String? label;
  final String? error;
  final String? hint;
  final String? placeholder;

  /// Emails, addresses and codes read left to right in Arabic too, and
  /// aren't words to correct.
  final bool ltr;
  final bool secret;
  final bool multiline;
  final bool autofocus;
  final int? maxLength;
  final TextInputType? keyboard;
  final String? autofill;
  final VoidCallback? onSubmitted;

  @override
  Widget build(BuildContext context) {
    final colors = Palette.of(context);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: 6,
      children: [
        if (label != null)
          ExcludeSemantics(child: Say.small(label!, weight: FontWeight.w500)),
        Semantics(
          label: label,
          child: TextField(
            controller: controller,
            autofocus: autofocus,
            obscureText: secret,
            minLines: multiline ? 3 : 1,
            maxLines: multiline ? 8 : 1,
            maxLength: maxLength,
            // The limit is a safety net, not something to count down to.
            buildCounter: (
              _, {
              required currentLength,
              required isFocused,
              maxLength,
            }) => null,
            textDirection: ltr ? TextDirection.ltr : null,
            textAlign: ltr ? TextAlign.left : TextAlign.start,
            autocorrect: !ltr,
            enableSuggestions: !ltr,
            textCapitalization: ltr
                ? TextCapitalization.none
                : TextCapitalization.sentences,
            keyboardType: keyboard,
            autofillHints: autofill == null ? null : [autofill!],
            onSubmitted: onSubmitted == null ? null : (_) => onSubmitted!(),
            style: Say.style(context, TextSize.body),
            decoration: InputDecoration(
              hintText: placeholder,
              hintTextDirection: ltr ? TextDirection.ltr : null,
              // Shown below, where long ones have room.
              error: error == null ? null : const SizedBox.shrink(),
            ),
          ),
        ),
        if (error ?? hint case final line?)
          Say.small(line, color: error == null ? colors.muted : colors.danger),
      ],
    );
  }
}

/// A labelled box that opens a choice.
class Select extends StatelessWidget {
  const Select({
    required this.label,
    required this.value,
    required this.onTap,
    this.lead,
    this.error,
    super.key,
  });

  final String label;
  final String value;
  final VoidCallback onTap;
  final Widget? lead;
  final String? error;

  @override
  Widget build(BuildContext context) {
    final colors = Palette.of(context);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: 6,
      children: [
        ExcludeSemantics(child: Say.small(label, weight: FontWeight.w500)),
        Semantics(
          button: true,
          label: label,
          child: Material(
            color: colors.card,
            shape: RoundedRectangleBorder(
              borderRadius: BorderRadius.circular(12),
              side: BorderSide(
                color: error == null ? colors.border : colors.danger,
              ),
            ),
            child: InkWell(
              onTap: onTap,
              borderRadius: BorderRadius.circular(12),
              child: Padding(
                padding: const EdgeInsets.symmetric(
                  horizontal: 14,
                  vertical: 12,
                ),
                child: Row(
                  spacing: 10,
                  children: [
                    ?lead,
                    Expanded(child: Say(value, lines: 1)),
                    Icon(
                      LucideIcons.chevronDown,
                      size: 18,
                      color: colors.muted,
                    ),
                  ],
                ),
              ),
            ),
          ),
        ),
        if (error != null) Say.small(error!, color: colors.danger),
      ],
    );
  }
}

/// A small coloured label: a status, a priority.
class Pill extends StatelessWidget {
  const Pill({required this.color, required this.label, super.key});

  /// One of the named colours.
  final String color;
  final String label;

  @override
  Widget build(BuildContext context) {
    final tone = Palette.of(context).named(color);

    return DecoratedBox(
      decoration: ShapeDecoration(
        color: tone.soft,
        shape: const StadiumBorder(),
      ),
      child: Padding(
        padding: const EdgeInsets.symmetric(horizontal: 8, vertical: 2),
        child: Say(
          label,
          size: TextSize.tiny,
          weight: FontWeight.w500,
          color: tone.text,
          lines: 1,
        ),
      ),
    );
  }
}

/// How many are waiting; nothing at all for none.
class Count extends StatelessWidget {
  const Count(this.n, {super.key});

  final int n;

  @override
  Widget build(BuildContext context) => n <= 0
      ? const SizedBox.shrink()
      : Badge(
          label: Text(n > 99 ? '99+' : '$n'),
          backgroundColor: Palette.of(context).primary,
          textColor: Palette.of(context).onPrimary,
        );
}

class Dot extends StatelessWidget {
  const Dot(this.color, {this.size = 10, super.key});

  final String color;
  final double size;

  @override
  Widget build(BuildContext context) => SizedBox.square(
    dimension: size,
    child: DecoratedBox(
      decoration: BoxDecoration(
        shape: BoxShape.circle,
        color: Palette.of(context).named(color).dot,
      ),
    ),
  );
}

/// A photo, or the name's first letters.
class Avatar extends StatelessWidget {
  const Avatar({
    required this.name,
    required this.url,
    this.size = 32,
    super.key,
  });

  Avatar.of(Person? person, {this.size = 32, super.key})
    : name = person?.name ?? '?',
      url = person?.avatarUrl;

  final String name;
  final String? url;
  final double size;

  @override
  Widget build(BuildContext context) {
    final colors = Palette.of(context);
    final letters = Center(
      child: Text(
        initials(name),
        textScaler: TextScaler.noScaling,
        style: TextStyle(
          fontSize: size * 0.36,
          height: 1.2,
          fontWeight: FontWeight.w600,
          color: colors.onAccent,
        ),
      ),
    );

    // The name is next to it already.
    return ExcludeSemantics(
      child: ClipOval(
        child: ColoredBox(
          color: colors.accent,
          child: SizedBox.square(
            dimension: size,
            child: url == null
                ? letters
                : Image.network(
                    url!,
                    fit: BoxFit.cover,
                    cacheWidth: (size * 3).round(),
                    errorBuilder: (_, _, _) => letters,
                  ),
          ),
        ),
      ),
    );
  }
}

class ProgressLine extends StatelessWidget {
  const ProgressLine({required this.percent, required this.color, super.key});

  final int percent;
  final String color;

  @override
  Widget build(BuildContext context) => LinearProgressIndicator(
    value: percent / 100,
    minHeight: 6,
    borderRadius: BorderRadius.circular(3),
    color: Palette.of(context).named(color).dot,
    backgroundColor: Palette.of(context).border,
  );
}

/// A few choices side by side, one of them on.
class Segments<T> extends StatelessWidget {
  const Segments({
    required this.value,
    required this.options,
    required this.onChanged,
    super.key,
  });

  final T value;
  final Map<T, String> options;
  final ValueChanged<T> onChanged;

  @override
  Widget build(BuildContext context) {
    final colors = Palette.of(context);

    return Material(
      color: colors.border,
      borderRadius: BorderRadius.circular(12),
      child: Padding(
        padding: const EdgeInsets.all(3),
        child: Row(
          children: [
            for (final MapEntry(key: option, value: label) in options.entries)
              Expanded(
                child: Semantics(
                  button: true,
                  selected: option == value,
                  child: Material(
                    color: option == value ? colors.card : Colors.transparent,
                    borderRadius: BorderRadius.circular(10),
                    child: InkWell(
                      borderRadius: BorderRadius.circular(10),
                      onTap: () => onChanged(option),
                      child: Padding(
                        padding: const EdgeInsets.symmetric(
                          horizontal: 6,
                          vertical: 8,
                        ),
                        child: Say.small(
                          label,
                          center: true,
                          lines: 1,
                          weight: option == value ? FontWeight.w600 : null,
                          color: option == value ? null : colors.muted,
                        ),
                      ),
                    ),
                  ),
                ),
              ),
          ],
        ),
      ),
    );
  }
}

/// Moves through weeks or months; there is no next one past today.
class PeriodStepper extends StatelessWidget {
  const PeriodStepper({
    required this.label,
    required this.back,
    required this.next,
    required this.onBack,
    required this.onNext,
    super.key,
  });

  final String label;
  final String back;
  final String next;
  final VoidCallback onBack;
  final VoidCallback? onNext;

  @override
  Widget build(BuildContext context) => Row(
    children: [
      AppIconButton(
        icon: LucideIcons.chevronLeftDir,
        label: back,
        onPressed: onBack,
      ),
      Expanded(child: Say(label, weight: FontWeight.w600, center: true)),
      AppIconButton(
        icon: LucideIcons.chevronRightDir,
        label: next,
        onPressed: onNext,
      ),
    ],
  );
}
