/// The server the app opens with, unless the person picked another:
/// `--dart-define=TASKORA_SERVER=https://…`.
final defaultServer = normalizeServer(
  const String.fromEnvironment('TASKORA_SERVER'),
);

/// A typed address as the start of every request: "taskora.app/ " becomes
/// "https://taskora.app". Only addresses on the local network, which have no
/// certificate, get http, whatever was typed.
String normalizeServer(String input) {
  final address = input
      .trim()
      .replaceFirst(RegExp('^https?://', caseSensitive: false), '')
      .replaceFirst(RegExp(r'/+$'), '');

  if (address.isEmpty) {
    return '';
  }

  final secure =
      !_isLocal(address) || input.trim().toLowerCase().startsWith('https://');

  return '${secure ? 'https' : 'http'}://$address';
}

/// "https://taskora.app:8080" as "taskora.app".
String hostOf(String server) => Uri.tryParse(server)?.host ?? '';

bool _isLocal(String address) {
  final host = address.split(RegExp('[:/]')).first;

  return host == 'localhost' ||
      RegExp(r'\.(test|local)$', caseSensitive: false).hasMatch(host) ||
      RegExp(r'^(127|10)\.\d+\.\d+\.\d+$').hasMatch(host) ||
      RegExp(r'^192\.168\.\d+\.\d+$').hasMatch(host) ||
      RegExp(r'^172\.(1[6-9]|2\d|3[01])\.\d+\.\d+$').hasMatch(host);
}
