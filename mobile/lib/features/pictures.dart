import 'dart:async';
import 'dart:io';

import 'package:lucide_icons_flutter/lucide_icons.dart';
import 'package:material_ui/material_ui.dart';
import 'package:path_provider/path_provider.dart';
import 'package:share_plus/share_plus.dart';

import '../api/client.dart';
import '../api/types.dart';
import '../core/app.dart';
import '../ui/kit.dart';
import '../ui/palette.dart';

/// A picture, who sent it and when.
typedef Shot = ({FileItem picture, String by, DateTime at});

/// The pictures among a message's files, the last one first.
List<Shot> shotsOf(
  List<FileItem> files, {
  required String by,
  required DateTime at,
}) => [
  for (final file in files.reversed)
    if (file.isPicture) (picture: file, by: by, at: at),
];

/// Opens [picture] over the whole screen, among [shots], newest first.
/// [older] brings the ones before them, page by page, until it has none.
void showPictures(
  BuildContext context,
  FileItem picture,
  List<Shot> shots, {
  Future<List<Shot>?> Function()? older,
}) => unawaited(
  Navigator.of(context, rootNavigator: true).push(
    MaterialPageRoute<void>(
      fullscreenDialog: true,
      builder: (_) => _PicturesScreen(picture, shots, older),
    ),
  ),
);

/// A picture in a message, cut to a square so the messages around it stay
/// where they are while it loads.
class PictureTile extends StatelessWidget {
  const PictureTile(
    this.picture, {
    required this.size,
    required this.onTap,
    super.key,
  });

  final FileItem picture;
  final double size;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) => Semantics(
    button: true,
    label: picture.name,
    child: Material(
      color: Palette.of(context).surface,
      clipBehavior: Clip.antiAlias,
      borderRadius: BorderRadius.circular(10),
      child: SizedBox.square(
        dimension: size,
        child: Stack(
          fit: StackFit.expand,
          children: [
            _Picture(
              picture,
              fit: BoxFit.cover,
              color: Palette.of(context).muted,
            ),
            // Over the picture, so that a press shows.
            Material(
              type: MaterialType.transparency,
              child: InkWell(onTap: onTap),
            ),
          ],
        ),
      ),
    ),
  );
}

/// The picture itself, once it is on the phone.
class _Picture extends StatefulWidget {
  const _Picture(this.picture, {required this.fit, required this.color});

  final FileItem picture;
  final BoxFit fit;

  /// Of what shows in its place.
  final Color color;

  @override
  State<_Picture> createState() => _PictureState();
}

class _PictureState extends State<_Picture> {
  File? _file;
  bool _failed = false;
  bool _asked = false;

  @override
  void didChangeDependencies() {
    super.didChangeDependencies();

    if (!_asked) {
      _asked = true;
      _file = context.app.pictures.ready(widget.picture);

      if (_file == null) {
        unawaited(_load());
      }
    }
  }

  @override
  void didUpdateWidget(_Picture old) {
    super.didUpdateWidget(old);

    if (old.picture.id != widget.picture.id ||
        old.picture.version != widget.picture.version) {
      _file = context.app.pictures.ready(widget.picture);

      if (_file == null) {
        unawaited(_load());
      }
    }
  }

  Future<void> _load() async {
    final picture = widget.picture;
    _failed = false;
    File? file;

    try {
      file = await context.app.pictures.load(picture);
    } on ApiError {
      // Said below, with a way to try again.
    } on FileSystemException {
      // No room left on the phone.
    }

    if (mounted && picture.id == widget.picture.id) {
      setState(() {
        _file = file;
        _failed = file == null;
      });
    }
  }

  @override
  Widget build(BuildContext context) {
    final file = _file;

    if (_failed) {
      return Center(
        child: AppIconButton(
          icon: LucideIcons.refreshCw,
          label: context.t('mobile.retry'),
          color: widget.color,
          onPressed: () => setState(() => unawaited(_load())),
        ),
      );
    }

    if (file == null) {
      return const Loading();
    }

    return LayoutBuilder(
      builder: (context, box) {
        // Never larger in memory than it can be looked at: a phone's photo
        // whole takes some 50 MB.
        final most = widget.fit == BoxFit.cover ? 2.0 : 3.0;
        final side =
            (box.biggest.longestSide *
                    MediaQuery.devicePixelRatioOf(context) *
                    most)
                .round()
                .clamp(1, 4096);

        return Image(
          image: ResizeImage(
            FileImage(file),
            width: side,
            height: side,
            policy: ResizeImagePolicy.fit,
          ),
          fit: widget.fit,
          gaplessPlayback: true,
          semanticLabel: widget.picture.name,
          errorBuilder: (_, _, _) =>
              Center(child: Icon(LucideIcons.imageOff, color: widget.color)),
        );
      },
    );
  }
}

/// Pictures over the whole screen: swipe for the next one, pinch or press
/// twice to look closer.
class _PicturesScreen extends StatefulWidget {
  const _PicturesScreen(this.first, this.shots, this.older);

  final FileItem first;
  final List<Shot> shots;
  final Future<List<Shot>?> Function()? older;

  @override
  State<_PicturesScreen> createState() => _PicturesScreenState();
}

class _PicturesScreenState extends State<_PicturesScreen> {
  late final _shots = [...widget.shots];
  late int _at = _shots
      .indexWhere((shot) => shot.picture.id == widget.first.id)
      .clamp(0, _shots.length - 1);
  late final _pages = PageController(initialPage: _at);
  bool _asking = false;
  bool _noOlder = false;

  /// Two fingers, or a picture seen up close, move the picture itself.
  int _fingers = 0;
  bool _close = false;

  @override
  void initState() {
    super.initState();
    unawaited(_older());
  }

  @override
  void dispose() {
    _pages.dispose();
    super.dispose();
  }

  /// Always a few ahead of the person.
  Future<void> _older() async {
    final older = widget.older;

    if (older == null || _asking || _noOlder) {
      return;
    }

    _asking = true;

    try {
      while (mounted && !_noOlder && _shots.length - _at < 4) {
        final more = await older();

        if (mounted) {
          setState(() {
            _noOlder = more == null;
            _shots.addAll(more ?? const []);
          });
        }
      }
    } on ApiError {
      // Asked again with the next swipe.
    } finally {
      _asking = false;
    }
  }

  void _touch(int change) {
    final before = _fingers > 1;
    _fingers += change;

    if (before != _fingers > 1) {
      setState(() {});
    }
  }

  Future<void> _share(FileItem picture) async {
    final file = context.app.pictures.ready(picture);

    if (file == null) {
      return; // Still on its way.
    }

    // The other app gets it by the name it was sent with.
    final folder = await getTemporaryDirectory();
    final named = await file.copy(
      '${folder.path}/${picture.name.replaceAll('/', '-')}',
    );
    await SharePlus.instance.share(
      ShareParams(files: [XFile(named.path, mimeType: picture.mime)]),
    );
  }

  @override
  Widget build(BuildContext context) {
    final shot = _shots[_at];

    return Scaffold(
      backgroundColor: Colors.black,
      appBar: AppBar(
        backgroundColor: Colors.black,
        foregroundColor: Colors.white,
        title: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Say(
              shot.by,
              lines: 1,
              weight: FontWeight.w600,
              color: Colors.white,
            ),
            Say(
              context.format.dateTime(shot.at),
              size: TextSize.tiny,
              color: Colors.white70,
            ),
          ],
        ),
        actions: [
          if (shot.picture.can('download'))
            AppIconButton(
              icon: LucideIcons.share2,
              label: context.t('mobile.photos.share'),
              color: Colors.white,
              onPressed: () => _share(shot.picture),
            ),
        ],
      ),
      body: Listener(
        onPointerDown: (_) => _touch(1),
        onPointerUp: (_) => _touch(-1),
        onPointerCancel: (_) => _touch(-1),
        child: PageView.builder(
          controller: _pages,
          // The newest is the first page, so older ones add up at the end;
          // turned around, they are still where the past is.
          reverse: true,
          allowImplicitScrolling: true,
          physics: _close || _fingers > 1
              ? const NeverScrollableScrollPhysics()
              : null,
          itemCount: _shots.length,
          onPageChanged: (page) {
            setState(() => _at = page);
            unawaited(_older());
          },
          itemBuilder: (context, i) => _Zoom(
            key: ValueKey(_shots[i].picture.id),
            onClose: (close) {
              if (close != _close) {
                setState(() => _close = close);
              }
            },
            child: _Picture(
              _shots[i].picture,
              fit: BoxFit.contain,
              color: Colors.white70,
            ),
          ),
        ),
      ),
    );
  }
}

class _Zoom extends StatefulWidget {
  const _Zoom({required this.onClose, required this.child, super.key});

  /// Whether the picture is seen up close.
  final ValueChanged<bool> onClose;
  final Widget child;

  @override
  State<_Zoom> createState() => _ZoomState();
}

class _ZoomState extends State<_Zoom> {
  static const _closer = 2.5;

  final _view = TransformationController();
  Offset _pressed = Offset.zero;

  bool get _close => _view.value.getMaxScaleOnAxis() > 1.01;

  @override
  void initState() {
    super.initState();
    _view.addListener(() => widget.onClose(_close));
  }

  @override
  void dispose() {
    _view.dispose();
    super.dispose();
  }

  /// Closer to where it was pressed, or back.
  void _toggle() => _view.value = _close
      ? Matrix4.identity()
      : (Matrix4.identity()
          ..translateByDouble(
            _pressed.dx * (1 - _closer),
            _pressed.dy * (1 - _closer),
            0,
            1,
          )
          ..scaleByDouble(_closer, _closer, 1, 1));

  @override
  Widget build(BuildContext context) => GestureDetector(
    onDoubleTapDown: (details) => _pressed = details.localPosition,
    onDoubleTap: _toggle,
    child: InteractiveViewer(
      transformationController: _view,
      maxScale: 5,
      child: SizedBox.expand(child: widget.child),
    ),
  );
}
