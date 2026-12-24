import 'dart:io';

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

typedef Draft = ({String body, List<int> mentionIds, List<XFile> photos});

/// The server takes this many files at a time (FileRules::MAX_FILES).
const maxPhotos = 10;

/// Where comments and messages are written: text with @mentions, and
/// photos. What was typed stays until the server has it.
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
  List<XFile> _photos = const [];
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
    final source = await pick(context, t('collaboration.comments.attach'), [
      Option(
        ImageSource.camera,
        t('mobile.photos.camera'),
        lead: const Icon(LucideIcons.camera, size: 20),
      ),
      Option(
        ImageSource.gallery,
        t('mobile.photos.library'),
        lead: const Icon(LucideIcons.imagePlus, size: 20),
      ),
    ]);

    if (source == null) {
      return;
    }

    // Phone photos are far larger than anyone needs on a task.
    const side = 2400.0;
    const quality = 80;
    final picker = ImagePicker();
    final room = maxPhotos - _photos.length;

    try {
      final picked = source == ImageSource.camera || room == 1
          ? [
              ?await picker.pickImage(
                source: source,
                maxWidth: side,
                maxHeight: side,
                imageQuality: quality,
              ),
            ]
          : await picker.pickMultiImage(
              maxWidth: side,
              maxHeight: side,
              imageQuality: quality,
              limit: room,
            );

      if (mounted) {
        setState(() => _photos = [..._photos, ...picked.take(room)]);
      }
    } on PlatformException {
      if (mounted) {
        toast(context, t('mobile.photos.noCamera'), wrong: true);
      }
    }
  }

  Future<void> _send() async {
    setState(() => _busy = true);
    final sent = await widget.onSend((
      body: _text.text.trim(),
      mentionIds: mentionedIds(_text.text, widget.people),
      photos: _photos,
    ));

    if (mounted) {
      setState(() {
        _busy = false;

        if (sent) {
          _text.clear();
          _photos = const [];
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
    final empty = _text.text.trim() == '' && _photos.isEmpty;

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
              if (_photos.isNotEmpty)
                SizedBox(
                  height: 64,
                  child: ListView.separated(
                    scrollDirection: Axis.horizontal,
                    itemCount: _photos.length,
                    separatorBuilder: (_, _) => const SizedBox(width: 8),
                    itemBuilder: (_, i) => _photo(context, _photos[i]),
                  ),
                ),
              Row(
                crossAxisAlignment: CrossAxisAlignment.end,
                spacing: 4,
                children: [
                  AppIconButton(
                    icon: LucideIcons.imagePlus,
                    label: t('collaboration.comments.attach'),
                    color: colors.muted,
                    onPressed: _busy || _photos.length >= maxPhotos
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

  Widget _photo(BuildContext context, XFile photo) => Semantics(
    button: true,
    label: '${context.t('common.remove')} ${photo.name}',
    child: GestureDetector(
      onTap: () =>
          setState(() => _photos = [..._photos.where((p) => p != photo)]),
      child: ClipRRect(
        borderRadius: BorderRadius.circular(10),
        child: Stack(
          children: [
            Image.file(
              File(photo.path),
              width: 64,
              height: 64,
              cacheWidth: 192,
              fit: BoxFit.cover,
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
