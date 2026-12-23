import 'package:material_ui/material_ui.dart';

/// The web app's colours (resources/css/app.css).
class Palette extends ThemeExtension<Palette> {
  const Palette._({
    required this.dark,
    required this.background,
    required this.surface,
    required this.card,
    required this.text,
    required this.muted,
    required this.border,
    required this.primary,
    required this.onPrimary,
    required this.accent,
    required this.onAccent,
    required this.danger,
    required this.success,
  });

  static const light = Palette._(
    dark: false,
    background: Color(0xffffffff),
    surface: Color(0xfff7f7fa),
    card: Color(0xffffffff),
    text: Color(0xff0a0a0a),
    muted: Color(0xff6b6b6b),
    border: Color(0xffe5e5e5),
    primary: Color(0xff4f39f6),
    onPrimary: Color(0xffffffff),
    accent: Color(0xffeef2ff),
    onAccent: Color(0xff372aac),
    danger: Color(0xffc10007),
    success: Color(0xff007a55),
  );

  static const night = Palette._(
    dark: true,
    background: Color(0xff0a0a0a),
    surface: Color(0xff0a0a0a),
    card: Color(0xff171717),
    text: Color(0xfffafafa),
    muted: Color(0xffa1a1a1),
    border: Color(0xff2e2e2e),
    primary: Color(0xff7c86ff),
    onPrimary: Color(0xff0a0a0a),
    accent: Color(0xff1e1a4d),
    onAccent: Color(0xffc6d2ff),
    danger: Color(0xffff6467),
    success: Color(0xff00d492),
  );

  /// Named colours people give projects, statuses and labels: on light, on
  /// dark, and as a dot.
  static const _named = {
    'gray': (0xff3f3f46, 0xffd4d4d8, 0xff9f9fa9),
    'red': (0xffc10007, 0xffffa2a2, 0xfffb2c36),
    'orange': (0xffca3500, 0xffffb86a, 0xffff6900),
    'amber': (0xff973c00, 0xffffd230, 0xfffe9a00),
    'green': (0xff007a55, 0xff5ee9b5, 0xff00bc7d),
    'teal': (0xff00786f, 0xff46ecd5, 0xff00bba7),
    'blue': (0xff1447e6, 0xff8ec5ff, 0xff2b7fff),
    'indigo': (0xff432dd7, 0xffa3b3ff, 0xff615fff),
    'purple': (0xff8200db, 0xffdab2ff, 0xffad46ff),
    'pink': (0xffc6005c, 0xfffda5d5, 0xfff6339a),
  };

  final bool dark;
  final Color background;
  final Color surface;
  final Color card;
  final Color text;
  final Color muted;
  final Color border;
  final Color primary;
  final Color onPrimary;
  final Color accent;
  final Color onAccent;
  final Color danger;
  final Color success;

  static Palette of(BuildContext context) =>
      Theme.of(context).extension<Palette>()!;

  /// A named colour as a dot, and as text on a soft background.
  ({Color dot, Color text, Color soft}) named(String name) {
    final (light, dark, dot) = _named[name] ?? _named['gray']!;

    return (
      dot: Color(dot),
      text: Color(this.dark ? dark : light),
      soft: Color(dot).withValues(alpha: 0.15),
    );
  }

  ThemeData get theme {
    final brightness = dark ? Brightness.dark : Brightness.light;
    const shape = RoundedRectangleBorder(
      borderRadius: BorderRadius.all(Radius.circular(12)),
    );
    const label = TextStyle(
      fontFamily: _font,
      fontSize: 15,
      fontWeight: FontWeight.w600,
    );
    const button = ButtonStyle(
      shape: WidgetStatePropertyAll(shape),
      minimumSize: WidgetStatePropertyAll(Size(48, 48)),
      textStyle: WidgetStatePropertyAll(label),
    );

    return ThemeData(
      brightness: brightness,
      fontFamily: _font,
      colorScheme: ColorScheme.fromSeed(
        seedColor: primary,
        brightness: brightness,
        primary: primary,
        onPrimary: onPrimary,
        surface: background,
        onSurface: text,
        error: danger,
        outline: border,
        secondaryContainer: accent,
        onSecondaryContainer: onAccent,
      ),
      scaffoldBackgroundColor: surface,
      extensions: [this],
      appBarTheme: AppBarTheme(
        backgroundColor: background,
        surfaceTintColor: Colors.transparent,
        titleTextStyle: label.copyWith(fontSize: 18, color: text),
      ),
      navigationBarTheme: NavigationBarThemeData(
        backgroundColor: background,
        surfaceTintColor: Colors.transparent,
        labelTextStyle: WidgetStatePropertyAll(
          label.copyWith(
            fontSize: 11,
            fontWeight: FontWeight.w500,
            color: text,
          ),
        ),
      ),
      dividerTheme: DividerThemeData(color: border, space: 1, thickness: 1),
      bottomSheetTheme: BottomSheetThemeData(
        backgroundColor: background,
        surfaceTintColor: Colors.transparent,
      ),
      dialogTheme: DialogThemeData(
        backgroundColor: card,
        surfaceTintColor: Colors.transparent,
        titleTextStyle: label.copyWith(fontSize: 17, color: text),
        contentTextStyle: TextStyle(
          fontFamily: _font,
          fontSize: 15,
          color: muted,
        ),
      ),
      snackBarTheme: SnackBarThemeData(
        behavior: SnackBarBehavior.floating,
        backgroundColor: text,
        contentTextStyle: TextStyle(
          fontFamily: _font,
          fontSize: 14,
          color: background,
        ),
        shape: shape,
      ),
      filledButtonTheme: const FilledButtonThemeData(style: button),
      outlinedButtonTheme: OutlinedButtonThemeData(
        style: button.copyWith(
          backgroundColor: WidgetStatePropertyAll(card),
          foregroundColor: WidgetStateProperty.resolveWith(
            (states) => states.contains(WidgetState.disabled) ? muted : text,
          ),
          side: WidgetStatePropertyAll(BorderSide(color: border)),
        ),
      ),
      textButtonTheme: const TextButtonThemeData(style: button),
      inputDecorationTheme: InputDecorationThemeData(
        filled: true,
        fillColor: card,
        hintStyle: TextStyle(color: muted),
        contentPadding: const EdgeInsets.symmetric(
          horizontal: 14,
          vertical: 12,
        ),
        enabledBorder: _edge(border),
        focusedBorder: _edge(primary),
        errorBorder: _edge(danger),
        focusedErrorBorder: _edge(danger),
      ),
    );
  }

  static const _font = 'IBM Plex Sans Arabic';

  static OutlineInputBorder _edge(Color color) => OutlineInputBorder(
    borderRadius: BorderRadius.circular(12),
    borderSide: BorderSide(color: color),
  );

  @override
  Palette copyWith() => this;

  @override
  Palette lerp(Palette? other, double t) =>
      t < 0.5 || other == null ? this : other;
}
