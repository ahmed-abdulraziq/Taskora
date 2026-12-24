import 'package:flutter/foundation.dart';
import 'package:intl/intl.dart';
import 'package:timezone/timezone.dart' as tz;

import 'words.dart';

/// Today as Y-m-d on the clock of a time zone (the phone's by default).
String todayIn(String? zone, [DateTime? now]) =>
    dayOf(inZone(now ?? DateTime.now(), zone));

/// A moment on the clock of a time zone.
DateTime inZone(DateTime time, String? zone) {
  if (zone != null) {
    try {
      return tz.TZDateTime.from(time, tz.getLocation(zone));
    } on tz.LocationNotFoundException {
      debugPrint('No time zone $zone.');
    }
  }

  return time.toLocal();
}

String dayOf(DateTime date) => date.toIso8601String().substring(0, 10);

/// A calendar day (Y-m-d) as a date at noon, safe from time zone shifts.
DateTime dayToDate(String day) {
  final [year, month, date] = day.split('-').map(int.parse).toList();

  return DateTime(year, month, date, 12);
}

/// "2026-12" moved by so many months.
String shiftMonth(String month, int by) {
  final [year, m] = month.split('-').map(int.parse).toList();

  return dayOf(DateTime(year, m + by, 1, 12)).substring(0, 7);
}

/// Which wording a number of days takes; Arabic has one for 3 to 10.
String daysKey(num days) => switch (days) {
  0.5 => 'half',
  1 => 'one',
  2 => 'two',
  >= 3 && <= 10 when days == days.roundToDouble() => 'few',
  _ => 'many',
};

/// "Mona Member" as "MM", "منى علي" as "مع".
String initials(String name) {
  final words = name.trim().split(RegExp(r'\s+'));
  String first(String word) =>
      word.isEmpty ? '' : String.fromCharCode(word.runes.first);

  return (first(words.first) + (words.length > 1 ? first(words.last) : ''))
      .toUpperCase();
}

/// "5h 20m", "45m", "0m", like the web app's.
String formatDuration(int seconds) {
  final minutes = (seconds < 0 ? 0 : seconds) ~/ 60;
  final (h, m) = (minutes ~/ 60, minutes % 60);

  return h == 0
      ? '${m}m'
      : m == 0
      ? '${h}h'
      : '${h}h ${m}m';
}

/// A running clock: "01:24:05".
String formatClock(int seconds) {
  String two(int n) => '$n'.padLeft(2, '0');

  return '${two(seconds ~/ 3600)}:${two(seconds ~/ 60 % 60)}:${two(seconds % 60)}';
}

/// Reads what someone typed as minutes: "1:30", "1.5", "90m", "2h" or
/// "1h 30m", in Arabic too. Null when it can't be read.
int? parseDuration(String input) {
  final text = input
      .trim()
      .toLowerCase()
      .replaceAllMapped(
        RegExp('[٠-٩]'),
        (match) => '${match[0]!.codeUnitAt(0) - 0x0660}',
      )
      .replaceAll(RegExp('[٫,]'), '.')
      .replaceAll(RegExp('ساعة|ساعات|س'), 'h')
      .replaceAll(RegExp('دقيقة|دقائق|د'), 'm');

  if (text.isEmpty) {
    return 0;
  }

  final clock = RegExp(r'^(\d{1,2}):([0-5]?\d)$').firstMatch(text);

  if (clock != null) {
    return int.parse(clock[1]!) * 60 + int.parse(clock[2]!);
  }

  final units = RegExp(r'^(?:(\d+(?:\.\d+)?)\s*h)?\s*(?:(\d+)\s*m)?$')
      .firstMatch(text);

  if (units != null && (units[1] != null || units[2] != null)) {
    return (double.parse(units[1] ?? '0') * 60 + int.parse(units[2] ?? '0'))
        .round();
  }

  // A bare number is hours.
  final hours = RegExp(r'^\d+(\.\d+)?$').hasMatch(text)
      ? double.parse(text)
      : null;

  return hours == null ? null : (hours * 60).round();
}

String formatBytes(int bytes) {
  if (bytes < 1024) {
    return '$bytes B';
  }

  const units = ['KB', 'MB', 'GB', 'TB'];
  var value = bytes / 1024;
  var unit = 0;

  while (value >= 1024 && unit < units.length - 1) {
    value /= 1024;
    unit++;
  }

  final text = value.toStringAsFixed(value >= 100 ? 0 : 1);

  return '${text.replaceFirst(RegExp(r'\.0$'), '')} ${units[unit]}';
}

/// Symbols Egyptians and their neighbours expect in Arabic.
const _arabicSymbols = {
  'EGP': 'ج.م.',
  'SAR': 'ر.س.',
  'AED': 'د.إ.',
  'KWD': 'د.ك.',
  'QAR': 'ر.ق.',
  'BHD': 'د.ب.',
  'OMR': 'ر.ع.',
  'JOD': 'د.أ.',
};

/// Dates and amounts in the app's language. Dates in Arabic have Arabic
/// digits and amounts have Latin ones, like the web app's.
class Format {
  Format(this.locale, this._words)
    : _dates = locale == 'ar' ? 'ar_EG' : 'en_GB',
      _numbers = locale == 'ar' ? 'ar' : 'en_GB';

  final String locale;
  final Words _words;
  final String _dates;
  final String _numbers;

  /// A calendar day: "23 Dec".
  String day(String day) => DateFormat.MMMd(_dates).format(dayToDate(day));

  /// A calendar day in full: "Wednesday 23 December".
  String longDay(String day) =>
      DateFormat.MMMMEEEEd(_dates).format(dayToDate(day));

  String weekday(String day) => DateFormat.E(_dates).format(dayToDate(day));

  /// The name of an ISO day of the week: 1 is Monday.
  String dayName(int iso) =>
      DateFormat.EEEE(_dates).format(DateTime(2027, 1, 3 + iso));

  String month(String month) =>
      DateFormat.yMMMM(_dates).format(dayToDate('$month-01'));

  String time(DateTime time, [String? zone]) =>
      DateFormat.jm(_dates).format(inZone(time, zone));

  /// The time for today, otherwise the day.
  String recent(DateTime time) => dayOf(time.toLocal()) == todayIn(null)
      ? this.time(time)
      : DateFormat.MMMd(_dates).format(time.toLocal());

  String dateTime(DateTime time) =>
      DateFormat.MMMd(_dates).add_jm().format(time.toLocal());

  /// For values that are sometimes only a day.
  String dateOrTime(String value) =>
      value.length > 10 ? dateTime(DateTime.parse(value)) : day(value);

  /// A meeting's start: "Sun 20 Dec 10:00".
  String when(DateTime time, String? zone) =>
      DateFormat.MMMEd(_dates).add_jm().format(inZone(time, zone));

  /// The line between a chat's days: "Today", "Monday", "3 December".
  String chatDay(DateTime time) {
    final date = time.toLocal();
    final today = DateTime.now();
    final days = DateTime.utc(
      today.year,
      today.month,
      today.day,
    ).difference(DateTime.utc(date.year, date.month, date.day)).inDays;

    return switch (days) {
      0 => _words('mobile.tabs.today'),
      1 => _words('mobile.yesterday'),
      > 1 && < 7 => DateFormat.EEEE(_dates).format(date),
      _ when date.year == today.year => DateFormat.MMMMEEEEd(
        _dates,
      ).format(date),
      _ => DateFormat.yMMMMEEEEd(_dates).format(date),
    };
  }

  String number(num n) => NumberFormat.decimalPattern(_numbers).format(n);

  String percent(num n) =>
      NumberFormat.percentPattern(_numbers).format(n / 100);

  String money(String amount, String currency) => NumberFormat.currency(
    locale: _numbers,
    name: currency,
    symbol: locale == 'ar'
        ? _arabicSymbols[currency] ?? currency
        : '$currency ',
  ).format(double.parse(amount));

  /// "half a day", "3 days".
  String days(num n) =>
      _words('erp.people.days.${daysKey(n)}', {'n': number(n)});
}
