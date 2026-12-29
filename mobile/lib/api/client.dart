import 'dart:async';
import 'dart:convert';
import 'dart:io';

import 'package:http/http.dart' as http;
import 'package:http/io_client.dart';
import 'package:image_picker/image_picker.dart' show XFile;

typedef Json = Map<String, dynamic>;

/// Why a request failed.
class ApiError implements Exception {
  const ApiError(this.status, this.message, [this.errors = const {}]);

  /// The server could not be reached, or something else answered.
  static const unreachable = ApiError(0, '');

  final int status;
  final String message;

  /// What's wrong with each field, for a 422.
  final Map<String, List<String>> errors;

  /// The first complaint about a field, if there is one.
  String? field(String name) => errors[name]?.firstOrNull;

  @override
  String toString() => 'ApiError($status, $message)';
}

/// Talks to /api/v1. The session keeps what every request carries up to
/// date.
class ApiClient {
  ApiClient([http.Client? http]) : _http = http ?? IOClient();

  static const _timeout = Duration(seconds: 20);
  static const _uploadTimeout = Duration(minutes: 10);

  final http.Client _http;

  String server = '';
  String? token;
  String? company;
  String locale = 'ar';

  /// What tells this phone from others when clocking in, once registered.
  String? device;
  void Function() onSignedOut = () {};

  Future<Json> get(String path, {String? server}) =>
      send('GET', path, server: server);

  Future<Json> post(String path, [Json body = const {}]) =>
      send('POST', path, body: body);

  Future<Json> patch(String path, Json body) => send('PATCH', path, body: body);

  Future<Json> put(String path, Json body) => send('PUT', path, body: body);

  Future<Json> delete(String path, [Json body = const {}]) =>
      send('DELETE', path, body: body);

  /// [server] asks one other than the current one, when changing it.
  Future<Json> send(
    String method,
    String path, {
    Json? body,
    String? server,
  }) async {
    final request = http.Request(method, _url(path, server))
      ..headers.addAll(_headers(server));

    if (body != null) {
      request.headers['Content-Type'] = 'application/json';
      request.body = jsonEncode(body);
    }

    return _json(await _answer(request, _timeout));
  }

  /// Fields, lists and files, for a comment or a message.
  Future<Json> upload(String path, Json fields, List<XFile> files) async {
    final request = http.MultipartRequest('POST', _url(path, null))
      ..headers.addAll(_headers(null));

    fields.forEach((name, value) {
      if (value is List) {
        for (final (i, item) in value.indexed) {
          request.fields['$name[$i]'] = '$item';
        }
      } else {
        request.fields[name] = '$value';
      }
    });

    for (final file in files) {
      request.files.add(
        await http.MultipartFile.fromPath(
          'files[]',
          file.path,
          filename: file.name,
        ),
      );
    }

    return _json(await _answer(request, _uploadTimeout));
  }

  /// A file only this person may see, such as a payslip's PDF.
  Future<List<int>> bytes(String path) => _bytes(
    http.Request('GET', _url(path, null))..headers.addAll(_headers(null)),
  );

  /// What a signed link leads to. It may be on another server, so the token
  /// stays here.
  Future<List<int>> linked(String url) =>
      _bytes(http.Request('GET', Uri.parse(url)));

  Future<List<int>> _bytes(http.Request request) async {
    final answer = await _answer(request, _uploadTimeout);

    if (answer.statusCode >= 400) {
      _json(answer);
    }

    return answer.bodyBytes;
  }

  Uri _url(String path, String? server) =>
      Uri.parse('${server ?? this.server}/api/v1/$path');

  Map<String, String> _headers(String? server) => {
    'Accept': 'application/json',
    'Accept-Language': locale,
    // The token goes to the server it came from, and nowhere else.
    if (token != null && server == null) ...{
      'Authorization': 'Bearer $token',
      'X-Company': ?company,
      'X-Attendance-Device': ?device,
    },
  };

  Future<http.Response> _answer(http.BaseRequest request, Duration time) async {
    final carried = request.headers['Authorization'];

    try {
      final answer = await _http
          .send(request)
          .then(http.Response.fromStream)
          .timeout(time);

      // The token ran out, or the device was signed out from the web.
      if (answer.statusCode == 401 &&
          carried != null &&
          carried == 'Bearer $token') {
        onSignedOut();
      }

      return answer;
    } on TimeoutException {
      throw ApiError.unreachable;
    } on IOException {
      throw ApiError.unreachable;
    } on http.ClientException {
      throw ApiError.unreachable;
    }
  }

  Json _json(http.Response answer) {
    if (answer.statusCode == 204) {
      return const {};
    }

    Object? body;

    try {
      body = jsonDecode(utf8.decode(answer.bodyBytes));
    } on FormatException {
      body = null;
    }

    if (answer.statusCode >= 400) {
      final json = body is Json ? body : const <String, dynamic>{};
      final errors = json['errors'];

      throw ApiError(
        answer.statusCode,
        json['message'] is String ? json['message'] as String : '',
        {
          if (errors is Json)
            for (final MapEntry(:key, :value) in errors.entries)
              key: [for (final line in value as List) '$line'],
        },
      );
    }

    // Something answered, but it isn't Taskora.
    return body is Json ? body : throw ApiError.unreachable;
  }
}
