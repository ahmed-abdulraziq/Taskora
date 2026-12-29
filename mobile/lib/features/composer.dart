import 'dart:io';

import 'package:file_picker/file_picker.dart';
import 'package:flutter/services.dart';
import 'package:image_picker/image_picker.dart';
import 'package:lucide_icons_flutter/lucide_icons.dart';
import 'package:material_ui/material_ui.dart';

import '../api/types.dart';
import '../core/app.dart';
import '../core/text.dart';
import '../ui/dialogs.dart';
import '../ui/kit.dart';
import '../ui/palette.dart';
import '../ui/screen.dart';

typedef Draft = ({String body, List<int> mentionIds, List<XFile> files});

/// The server takes this many files at a time (FileRules::MAX_FILES).
const maxFiles = 10;

enum _From { camera, photos, files }

/// The kinds the phone draws itself.
final _picture = RegExp(r'\.(jpe?g|png|gif|webp)$', caseSensitive: false);

/// Where comments and messages are written: text with @mentions, photos
/// and files. What was typed stays until the server has it.
class Composer extends StatefulWidget {
  const Composer({
    required this.placeholder,
    required this.people,
    required this.onSend,
    super.key,
  });

  final String placeholder;
  final List<Person> people;

  /// True once it is sent.
  final Future<bool> Function(Draft) onSend;

  @override
  State<Composer> createState() => _ComposerState();
}

class _ComposerState extends State<Composer> {
  final _text = TextEditingController();
  final _focus = FocusNode();
  List<XFile> _files = const [];
  bool _busy = false;

  @override
  void initState() {
    super.initState();
    _text.addListener(() => setState(() {}));
  }

  @override
  void dispose() {
    _text.dispose();
    _focus.dispose();
    super.dispose();
  }

  void _complete(Person person, int start, int caret) {
    final before = '${_text.text.substring(0, start)}@${person.name} ';
    _text.value = TextEditingValue(
      text: before + _text.text.substring(caret),
      selection: TextSelection.collapsed(offset: before.length),
    );
  }

  Future<void> _attach() async {
    final t = context.t;
    final from = await pick(context, t('collaboration.comments.attach'), [
      Option(
        _From.camera,
        t('mobile.photos.camera'),
        lead: const Icon(LucideIcons.camera, size: 20),
      ),
      Option(
        _From.photos,
        t('mobile.photos.library'),
        lead: const Icon(LucideIcons.imagePlus, size: 20),
      ),
      Option(
        _From.files,
        t('mobile.photos.files'),
        lead: const Icon(LucideIcons.fileText, size: 20),
      ),
    ]);

    if (from == null) {
      return;
    }

    final room = maxFiles - _files.length;

    try {
      final picked = from == _From.files
          ? [
              for (final file in await FilePicker.pickFiles())
                XFile(file.path!, name: file.name),
            ]
          : await _takePhotos(from, room);

      if (mounted) {
        setState(() => _files = [..._files, ...picked.take(room)]);
      }
    } on PlatformException {
      if (mounted) {
        toast(
          context,
          from == _From.files
              ? t('common.somethingWentWrong')
              : t('mobile.photos.noCamera'),
          wrong: true,
        );
      }
    }
  }

  Future<List<XFile>> _takePhotos(_From from, int room) async {
    // Phone photos are far larger than anyone needs on a task.
    const side = 2400.0;
    const quality = 80;
    final picker = ImagePicker();

    // The picker for several doesn't take a limit of one.
    return from == _From.camera || room == 1
        ? [
            ?await picker.pickImage(
              source: from == _From.camera
                  ? ImageSource.camera
                  : ImageSource.gallery,
              maxWidth: side,
              maxHeight: side,
              imageQuality: quality,
            ),
          ]
        : picker.pickMultiImage(
            maxWidth: side,
            maxHeight: side,
            imageQuality: quality,
            limit: room,
          );
  }

  Future<void> _send() async {
    setState(() => _busy = true);
    final sent = await widget.onSend((
      body: _text.text.trim(),
      mentionIds: mentionedIds(_text.text, widget.people),
      files: _files,
    ));

    if (mounted) {
      setState(() {
        _busy = false;

        if (sent) {
          _text.clear();
          _files = const [];
        }
      });
    }
  }

  @override
  Widget build(BuildContext context) {
    final t = context.t;
    final colors = Palette.of(context);
    final caret = _text.selection.isValid
        ? _text.selection.end
        : _text.text.length;
    final mention = mentionQuery(_text.text, caret);
    final empty = _text.text.trim() == '' && _files.isEmpty;

    return DecoratedBox(
      decoration: BoxDecoration(
        color: colors.background,
        border: Border(top: BorderSide(color: colors.border)),
      ),
      child: SafeArea(
        top: false,
        child: Padding(
          padding: const EdgeInsets.all(8),
          child: Column(
            mainAxisSize: MainAxisSize.min,
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: 8,
            children: [
              if (mention != null)
                for (final person in matchPeople(
                  widget.people,
                  mention.query,
                  4,
                ))
                  InkWell(
                    onTap: () => _complete(person, mention.start, caret),
                    child: Padding(
                      padding: const EdgeInsets.all(6),
                      child: Row(
                        spacing: 10,
                        children: [
                          Avatar.of(person, size: 26),
                          Say.small(person.name),
                        ],
                      ),
                    ),
                  ),
              if (_files.isNotEmpty)
                SizedBox(
                  height: 64,
                  child: ListView.separated(
                    scrollDirection: Axis.horizontal,
                    itemCount: _files.length,
                    separatorBuilder: (_, _) => const SizedBox(width: 8),
                    itemBuilder: (_, i) => _file(context, _files[i]),
                  ),
                ),
              Row(
                crossAxisAlignment: CrossAxisAlignment.end,
                spacing: 4,
                children: [
                  AppIconButton(
                    icon: LucideIcons.paperclip,
                    label: t('collaboration.comments.attach'),
                    color: colors.muted,
                    onPressed: _busy || _files.length >= maxFiles
                        ? null
                        : _attach,
                  ),
                  Expanded(
                    child: TextField(
                      controller: _text,
                      focusNode: _focus,
                      minLines: 1,
                      maxLines: 5,
                      textCapitalization: TextCapitalization.sentences,
                      style: Say.style(context, TextSize.body),
                      decoration: InputDecoration(
                        hintText: widget.placeholder,
                        isDense: true,
                        fillColor: colors.surface,
                      ),
                    ),
                  ),
                  if (_busy)
                    const Padding(
                      padding: EdgeInsets.all(12),
                      child: SizedBox.square(
                        dimension: 24,
                        child: CircularProgressIndicator(strokeWidth: 2),
                      ),
                    )
                  else
                    AppIconButton(
                      icon: LucideIcons.sendHorizontalDir,
                      label: t('chat.send'),
                      color: colors.primary,
                      filled: true,
                      onPressed: empty ? null : _send,
                    ),
                ],
              ),
            ],
          ),
        ),
      ),
    );
  }

  Widget _file(BuildContext context, XFile file) => Semantics(
    button: true,
    label: '${context.t('common.remove')} ${file.name}',
    child: GestureDetector(
      onTap: () => setState(() => _files = [..._files.where((f) => f != file)]),
      child: ClipRRect(
        borderRadius: BorderRadius.circular(10),
        child: Stack(
          children: [
            if (_picture.hasMatch(file.name))
              Image.file(
                File(file.path),
                width: 64,
                height: 64,
                cacheWidth: 192,
                fit: BoxFit.cover,
              )
            else
              Container(
                width: 150,
                height: 64,
                color: Palette.of(context).surface,
                padding: const EdgeInsetsDirectional.fromSTEB(10, 8, 28, 8),
                alignment: AlignmentDirectional.centerStart,
                child: Say.small(file.name, lines: 2),
              ),
            const PositionedDirectional(
              top: 4,
              end: 4,
              child: CircleAvatar(
                radius: 10,
                backgroundColor: Colors.black54,
                child: Icon(LucideIcons.x, size: 14, color: Colors.white),
              ),
            ),
          ],
        ),
      ),
    ),
  );
}
