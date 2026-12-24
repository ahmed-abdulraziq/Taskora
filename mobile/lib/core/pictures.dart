import 'dart:io';

import '../api/client.dart';
import '../api/types.dart';

/// Pictures people sent, kept on the phone once seen: links to them only
/// work for a few minutes, and nobody should pay for one twice. The phone
/// clears them when it runs out of room, and signing out does too.
class Pictures {
  Pictures(this._api, Directory folder)
    : _folder = Directory('${folder.path}/taskora-pictures');

  final ApiClient _api;
  final Directory _folder;
  final _asked = <String, Future<File>>{};
  int _person = 0;

  /// A new version of a file is another picture.
  File _file(FileItem picture) =>
      File('${_folder.path}/${picture.id}-${picture.version ?? 0}');

  /// The picture if it is already here.
  File? ready(FileItem picture) {
    final file = _file(picture);

    return file.existsSync() ? file : null;
  }

  Future<File> load(FileItem picture) {
    final file = _file(picture);

    return _asked[file.path] ??= _fetch(picture, file).whenComplete(() {
      // Not returned: it would then wait for itself.
      _asked.remove(file.path);
    });
  }

  Future<File> _fetch(FileItem picture, File file) async {
    final person = _person;
    final answer = await _api.get('files/${picture.id}/download?inline=1');
    final bytes = await _api.linked((answer['data'] as Json)['url'] as String);

    if (person != _person) {
      throw ApiError.unreachable; // Signed out meanwhile.
    }

    // Under its own name only once it is all there.
    await _folder.create(recursive: true);
    final part = await File('${file.path}.part').writeAsBytes(bytes);

    return part.rename(file.path);
  }

  /// The person who comes next starts with none.
  Future<void> clear() async {
    _person++;
    _asked.clear();

    try {
      await _folder.delete(recursive: true);
    } on FileSystemException {
      // None yet.
    }
  }
}
