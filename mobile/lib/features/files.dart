import 'dart:io';

import 'package:lucide_icons_flutter/lucide_icons.dart';
import 'package:material_ui/material_ui.dart';
import 'package:path_provider/path_provider.dart';
import 'package:share_plus/share_plus.dart';
import 'package:url_launcher/url_launcher.dart';

import '../api/client.dart';
import '../api/types.dart';
import '../core/app.dart';
import '../core/format.dart';
import '../ui/kit.dart';
import '../ui/palette.dart';
import '../ui/screen.dart';

/// Opens a page in a browser over the app.
Future<void> openPage(String url) =>
    launchUrl(Uri.parse(url), mode: LaunchMode.inAppBrowserView);

/// Fetches a PDF only this person may see, and hands it to the phone.
Future<void> openPdf(ApiClient api, String path, String name) async {
  final bytes = await api.bytes(path);
  final file = File('${(await getTemporaryDirectory()).path}/$name');
  await file.writeAsBytes(bytes);
  await SharePlus.instance.share(
    ShareParams(files: [XFile(file.path, mimeType: 'application/pdf')]),
  );
}

/// Files on a comment or a message; a press opens one.
class Attachments extends StatefulWidget {
  const Attachments(this.files, {super.key});

  final List<FileItem> files;

  @override
  State<Attachments> createState() => _AttachmentsState();
}

class _AttachmentsState extends State<Attachments> with Serving {
  /// By a link that works for a few minutes.
  Future<void> _open(FileItem file) => act(() async {
    final answer = await context.app.api.get('files/${file.id}/download');
    await openPage((answer['data'] as Json)['url'] as String);
  }, what: file.id);

  @override
  Widget build(BuildContext context) {
    final colors = Palette.of(context);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      mainAxisSize: MainAxisSize.min,
      spacing: 4,
      children: [
        for (final file in widget.files)
          Material(
            color: colors.surface,
            shape: RoundedRectangleBorder(
              borderRadius: BorderRadius.circular(10),
              side: BorderSide(color: colors.border),
            ),
            child: InkWell(
              borderRadius: BorderRadius.circular(10),
              onTap: file.can('download') && !busy(file.id)
                  ? () => _open(file)
                  : null,
              child: Padding(
                padding: const EdgeInsets.symmetric(
                  horizontal: 10,
                  vertical: 8,
                ),
                child: Row(
                  mainAxisSize: MainAxisSize.min,
                  spacing: 8,
                  children: [
                    Icon(LucideIcons.fileText, size: 18, color: colors.primary),
                    Flexible(child: Say.small(file.name, lines: 1)),
                    Say(
                      formatBytes(file.size),
                      size: TextSize.tiny,
                      color: colors.muted,
                    ),
                  ],
                ),
              ),
            ),
          ),
      ],
    );
  }
}
