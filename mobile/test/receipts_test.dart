import 'package:flutter_test/flutter_test.dart';
import 'package:taskora/api/types.dart';
import 'package:taskora/features/receipts.dart';

void main() {
  final message = Message({'id': 10, 'created_at': '2026-12-24T10:00:00Z'});
  Receipt receipt(
    int user,
    int delivered,
    int read, [
    String? joined = '2026-12-01T10:00:00Z',
  ]) => Receipt({
    'user_id': user,
    'delivered_id': delivered,
    'read_id': read,
    'joined_at': joined,
  });
  ReachStatus status(List<Receipt> receipts) =>
      reachOf(message, receipts).status;

  test('a message goes from sent to delivered to seen', () {
    expect(status([receipt(1, 9, 9)]), ReachStatus.sent);
    expect(status([receipt(1, 10, 9)]), ReachStatus.delivered);
    expect(status([receipt(1, 12, 12)]), ReachStatus.seen);
  });

  test('it waits for everyone, and tells who saw it meanwhile', () {
    final reach = reachOf(message, [receipt(1, 10, 10), receipt(2, 10, 3)]);

    expect(reach.status, ReachStatus.delivered);
    expect(reach.seen, [1]);
    expect(
      status([receipt(1, 10, 10), receipt(2, 0, 0, null)]),
      ReachStatus.sent,
    );
  });

  test('people who joined after the message do not count', () {
    final late = receipt(2, 10, 10, '2026-12-24T11:00:00Z');

    expect(reachOf(message, [receipt(1, 10, 3), late]).seen, isEmpty);
    expect(status([late]), ReachStatus.sent);
  });
}
