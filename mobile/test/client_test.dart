import 'dart:convert';

import 'package:flutter_test/flutter_test.dart';
import 'package:http/http.dart' as http;
import 'package:http/testing.dart';
import 'package:taskora/api/client.dart';

void main() {
  late http.Request asked;
  late int signedOut;

  ApiClient client(int status, Object? body) =>
      ApiClient(
          MockClient((request) async {
            asked = request;

            return http.Response.bytes(
              utf8.encode(body is String ? body : jsonEncode(body)),
              status,
            );
          }),
        )
        ..server = 'https://taskora.example.com'
        ..token = 'secret'
        ..company = 'nile'
        ..locale = 'ar'
        ..onSignedOut = () => signedOut++;

  Matcher fails(int status) => throwsA(
    isA<ApiError>().having((error) => error.status, 'status', status),
  );

  setUp(() => signedOut = 0);

  test('a request carries the token, the company and the language', () async {
    final answer = await client(200, {'data': 1}).post('timer', {'a': 1});

    expect(answer, {'data': 1});
    expect('${asked.url}', 'https://taskora.example.com/api/v1/timer');
    expect(asked.body, '{"a":1}');
    expect(asked.headers, containsPair('Authorization', 'Bearer secret'));
    expect(asked.headers, containsPair('X-Company', 'nile'));
    expect(asked.headers, containsPair('Accept-Language', 'ar'));
  });

  test('another server never gets the token', () async {
    await client(200, {
      'data': <String, dynamic>{},
    }).get('app', server: 'https://other.example.com');

    expect('${asked.url}', 'https://other.example.com/api/v1/app');
    expect(asked.headers, isNot(contains('Authorization')));
    expect(asked.headers, isNot(contains('X-Company')));
  });

  test('what is wrong with a form', () async {
    final api = client(422, {
      'message': 'لا',
      'errors': {
        'title': ['مطلوب'],
      },
    });

    await expectLater(
      api.post('x'),
      throwsA(
        isA<ApiError>()
            .having((error) => error.message, 'message', 'لا')
            .having((error) => error.field('title'), 'title', 'مطلوب')
            .having((error) => error.field('other'), 'other', isNull),
      ),
    );
  });

  test('a token the server refuses signs the phone out', () async {
    final api = client(401, {'message': 'Unauthenticated.'});
    await expectLater(api.get('me'), fails(401));
    expect(signedOut, 1);

    // A wrong password at sign-in is not a lost session.
    api.token = null;
    await expectLater(api.post('auth/token'), fails(401));
    expect(signedOut, 1);
  });

  test('no signal, and something that isn’t Taskora', () async {
    final lost = ApiClient(
      MockClient((_) => throw http.ClientException('No signal')),
    )..server = 'https://taskora.example.com';

    await expectLater(lost.get('me'), fails(0));
    await expectLater(client(200, '<html>').get('app'), fails(0));
    await expectLater(client(502, '<html>').get('app'), fails(502));
  });
}
