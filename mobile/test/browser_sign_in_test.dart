import 'dart:convert';

import 'package:crypto/crypto.dart';
import 'package:flutter/services.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:taskora/core/browser_sign_in.dart';

void main() {
  test('brings back the code, with the secret the server was promised', () async {
    late Uri page;
    final answer = await askBrowser(
      'https://taskora.example.com',
      open: (url, _) async {
        page = Uri.parse(url);

        return 'taskora://signed-in?code=abc&state=${page.queryParameters['state']}';
      },
    );
    final verifier = answer!['verifier'] as String;

    expect(
      '${page.origin}${page.path}',
      'https://taskora.example.com/app/sign-in',
    );
    expect(page.queryParameters['redirect'], 'taskora://signed-in');
    expect(answer['code'], 'abc');
    expect(
      base64Url.encode(sha256.convert(ascii.encode(verifier)).bytes),
      '${page.queryParameters['challenge']}=',
    );
    // The secret itself never goes through the browser.
    expect('$page', isNot(contains(verifier)));
  });

  test('nothing comes of a closed page or a stranger’s answer', () async {
    expect(
      await askBrowser(
        'https://a.example.com',
        open: (_, _) => throw PlatformException(code: 'CANCELED'),
      ),
      isNull,
    );
    expect(
      await askBrowser(
        'https://a.example.com',
        open: (_, _) async => 'taskora://signed-in?code=abc&state=other',
      ),
      isNull,
    );
  });
}
