import 'dart:convert';
import 'dart:io';

import 'package:flutter_test/flutter_test.dart';
import 'package:http/http.dart' as http;
import 'package:http/testing.dart';
import 'package:taskora/api/client.dart';
import 'package:taskora/api/types.dart';
import 'package:taskora/core/pictures.dart';

void main() {
  test('a picture is asked for once, and signing out drops it', () async {
    final asked = <http.Request>[];
    final folder = await Directory.systemTemp.createTemp();
    addTearDown(() => folder.delete(recursive: true));
    final pictures = Pictures(
      ApiClient(
          MockClient((request) async {
            asked.add(request);

            return request.url.host == 'files.example.com'
                ? http.Response.bytes([1, 2, 3], 200)
                : http.Response(
                    jsonEncode({
                      'data': {'url': 'https://files.example.com/signed'},
                    }),
                    200,
                  );
          }),
        )
        ..server = 'https://taskora.example.com'
        ..token = 'secret',
      folder,
    );
    final picture = FileItem({'id': 7, 'version': 1});

    expect(pictures.ready(picture), isNull);
    final both = await Future.wait([
      pictures.load(picture),
      pictures.load(picture),
    ]).timeout(const Duration(seconds: 5));

    expect(await both.first.readAsBytes(), [1, 2, 3]);
    expect(pictures.ready(picture), isNotNull);
    expect(asked, hasLength(2));
    // The link may lead to another server, which never sees the token.
    expect(asked.last.headers, isNot(contains('Authorization')));
    expect(pictures.ready(FileItem({'id': 7, 'version': 2})), isNull);

    await pictures.clear();
    expect(pictures.ready(picture), isNull);
  });
}
