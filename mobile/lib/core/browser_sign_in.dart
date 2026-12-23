import 'dart:convert';
import 'dart:math';

import 'package:crypto/crypto.dart';
import 'package:flutter/foundation.dart';
import 'package:flutter/services.dart';
import 'package:flutter_web_auth_2/flutter_web_auth_2.dart';

import '../api/client.dart';

typedef OpenBrowser = Future<String> Function(String url, String scheme);

const _letters =
    'ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz0123456789-_';

String _secret(int length) {
  final random = Random.secure();

  return [
    for (var i = 0; i < length; i++) _letters[random.nextInt(_letters.length)],
  ].join();
}

Future<String> _open(String url, String scheme) =>
    FlutterWebAuth2.authenticate(url: url, callbackUrlScheme: scheme);

/// Opens the server's own sign-in page, where Google, Microsoft and
/// passkeys work (T-702). It comes back with a code that is worth nothing
/// without the secret kept here. Null when the person closes the page.
Future<Json?> askBrowser(
  String server, {
  @visibleForTesting OpenBrowser open = _open,
}) async {
  final verifier = _secret(64);
  final state = _secret(32);
  final challenge = base64Url
      .encode(sha256.convert(ascii.encode(verifier)).bytes)
      .replaceAll('=', '');
  final page = Uri.parse('$server/app/sign-in').replace(
    queryParameters: {
      'challenge': challenge,
      'redirect': 'taskora://signed-in',
      'state': state,
    },
  );
  final String answer;

  try {
    answer = await open('$page', 'taskora');
  } on PlatformException catch (error) {
    if (error.code == 'CANCELED') {
      return null;
    }

    rethrow;
  }

  final back = Uri.parse(answer).queryParameters;
  final code = back['code'];

  // An answer to a question this phone didn't ask is ignored.
  return code == null || back['state'] != state
      ? null
      : {'code': code, 'verifier': verifier};
}
