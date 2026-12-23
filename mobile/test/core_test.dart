import 'package:flutter_test/flutter_test.dart';
import 'package:material_ui/material_ui.dart' show TextDirection;
import 'package:taskora/api/types.dart';
import 'package:taskora/core/format.dart';
import 'package:taskora/core/push.dart';
import 'package:taskora/core/server.dart';
import 'package:taskora/core/text.dart';
import 'package:taskora/features/meetings.dart';
import 'package:timezone/data/latest_all.dart' as zones;

void main() {
  setUpAll(zones.initializeTimeZones);

  test('a typed server address', () {
    expect(
      normalizeServer(' taskora.example.com/ '),
      'https://taskora.example.com',
    );
    expect(normalizeServer('https://a.example.com/'), 'https://a.example.com');
    expect(normalizeServer('192.168.1.5:8000'), 'http://192.168.1.5:8000');
    expect(normalizeServer('taskora.test'), 'http://taskora.test');
    // Only addresses on the local network go without HTTPS.
    expect(normalizeServer('http://a.example.com'), 'https://a.example.com');
    expect(normalizeServer('172.32.0.1'), 'https://172.32.0.1');
    expect(normalizeServer('10.example.com'), 'https://10.example.com');
    expect(normalizeServer('  '), '');
  });

  test('calendar days', () {
    final late = DateTime.parse('2026-12-23T22:30:00Z');

    expect(todayIn('Africa/Cairo', late), '2026-12-24');
    expect(todayIn('Asia/Kuwait', late), '2026-12-24');
    expect(todayIn('UTC', late), '2026-12-23');
    expect(inZone(late, 'UTC').hour, 22);
    expect(inZone(late, 'Asia/Kuwait').hour, 1);
    expect(dayOf(dayToDate('2026-03-01')), '2026-03-01');
    expect(shiftMonth('2026-01', -1), '2025-12');
    expect(shiftMonth('2026-12', 1), '2027-01');
  });

  test('how days are counted in words', () {
    expect([0.5, 1, 2, 3, 10, 11, 2.5].map(daysKey), [
      'half',
      'one',
      'two',
      'few',
      'few',
      'many',
      'many',
    ]);
  });

  test('durations, as typed and as shown', () {
    for (final (typed, minutes) in [
      ('1:30', 90),
      ('1.5', 90),
      ('90m', 90),
      ('2h', 120),
      ('1h 30m', 90),
      ('٢س', 120),
      ('٤٥ دقيقة', 45),
      ('', 0),
      ('soon', null),
      ('1:75', null),
    ]) {
      expect(parseDuration(typed), minutes, reason: typed);
    }

    expect([0, 2700, 7200, 5400].map(formatDuration), [
      '0m',
      '45m',
      '2h',
      '1h 30m',
    ]);
    expect(formatClock(3725), '01:02:05');
  });

  test('initials', () {
    expect(initials('Mona Member'), 'MM');
    expect(initials('منى علي'), 'مع');
    expect(initials(' cher '), 'C');
    expect(initials(''), '');
  });

  test('mentions, and the direction of what someone wrote', () {
    expect(splitMentions('Hi @Mona Ali, look', ['Mona', 'Mona Ali']), [
      (text: 'Hi ', mention: false),
      (text: '@Mona Ali', mention: true),
      (text: ', look', mention: false),
    ]);
    expect(directionOf('Done.'), TextDirection.ltr);
    expect(directionOf('12. تم'), TextDirection.rtl);
  });

  test('the screen a notification opens', () {
    // Firebase sends text only.
    expect(screenFor({'project_key': 'WEB', 'number': '7'}), '/task/WEB-7');
    expect(screenFor({'project_key': 'WEB'}), '/project/WEB');
    expect(screenFor({'meeting_id': '3'}), '/meeting/3');
    expect(screenFor({'conversation_id': '9'}), '/chat/9');
    expect(screenFor({'type': 'timer'}), '/time');
    expect(screenFor({}), '/notifications');
  });

  test('when a meeting can be joined', () {
    Meeting meeting([Map<String, dynamic> change = const {}]) => Meeting({
      'starts_at': '2026-12-23T10:00:00Z',
      'ends_at': '2026-12-23T11:00:00Z',
      'join_url': 'https://teams.example.com/1',
      'status': 'scheduled',
      ...change,
    });
    DateTime at(String time) => DateTime.parse('2026-12-23T$time:00Z');

    expect(canJoin(meeting(), at('09:44')), isFalse);
    expect(canJoin(meeting(), at('09:46')), isTrue);
    expect(canJoin(meeting(), at('11:01')), isFalse);
    expect(canJoin(meeting({'join_url': null}), at('10:00')), isFalse);
    expect(canJoin(meeting({'status': 'cancelled'}), at('10:00')), isFalse);
  });
}
