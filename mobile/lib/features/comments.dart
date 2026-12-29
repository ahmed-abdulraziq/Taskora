import 'package:lucide_icons_flutter/lucide_icons.dart';
import 'package:material_ui/material_ui.dart';

import '../api/types.dart';
import '../core/app.dart';
import '../core/text.dart';
import '../ui/dialogs.dart';
import '../ui/kit.dart';
import '../ui/palette.dart';
import '../ui/screen.dart';
import 'composer.dart';
import 'files.dart';

/// Text with its @mentions standing out.
class Mentions extends StatelessWidget {
  const Mentions(this.text, {required this.names, this.color, super.key});

  final String text;
  final List<String> names;
  final Color? color;

  @override
  Widget build(BuildContext context) => Text.rich(
    textDirection: directionOf(text),
    textAlign: startOf(context),
    TextSpan(
      style: Say.style(context, TextSize.body, color: color),
      children: [
        for (final part in splitMentions(text, names))
          TextSpan(
            text: part.text,
            style: part.mention
                ? TextStyle(
                    fontWeight: FontWeight.w600,
                    color: color ?? Palette.of(context).primary,
                  )
                : null,
          ),
      ],
    ),
  );
}

extension SendComment<T extends StatefulWidget> on Serving<T> {
  /// Sends a comment to a task or a project, by its comments path.
  Future<bool> sendComment(String path, Draft draft) => act(
    () => context.app.api.upload(path, {
      'body': draft.body,
      'mention_ids': draft.mentionIds,
    }, draft.files),
    touches: [path],
  );
}

class Comments extends StatefulWidget {
  const Comments({required this.comments, required this.path, super.key});

  final List<Comment> comments;
  final String path;

  @override
  State<Comments> createState() => _CommentsState();
}

class _CommentsState extends State<Comments> with Serving {
  Future<void> _delete(Comment comment) async {
    final t = context.t;
    final sure = await confirm(
      context,
      t('collaboration.comments.confirmDelete'),
      t('collaboration.comments.delete'),
    );

    if (sure && mounted) {
      await act(
        () => context.app.api.delete('comments/${comment.id}'),
        touches: [widget.path],
      );
    }
  }

  @override
  Widget build(BuildContext context) {
    final t = context.t;

    return Section(
      title: t('collaboration.comments.title'),
      children: [
        if (widget.comments.isEmpty)
          Empty(
            icon: LucideIcons.messageSquare,
            text: t('collaboration.comments.empty'),
          ),
        for (final comment in widget.comments) _comment(context, comment),
      ],
    );
  }

  Widget _comment(BuildContext context, Comment comment) {
    final t = context.t;
    final colors = Palette.of(context);
    final edited = comment.edited
        ? ' · ${t('collaboration.comments.edited')}'
        : '';

    return Panel(
      key: ValueKey(comment.id),
      children: [
        Row(
          spacing: 10,
          children: [
            Avatar.of(comment.author, size: 30),
            Expanded(
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  Say.small(
                    comment.author?.name ??
                        t('collaboration.comments.deletedUser'),
                    weight: FontWeight.w600,
                  ),
                  Say(
                    context.format.dateTime(comment.createdAt) + edited,
                    size: TextSize.tiny,
                    color: colors.muted,
                  ),
                ],
              ),
            ),
            if (comment.internal)
              Icon(
                LucideIcons.lock,
                size: 16,
                color: colors.muted,
                semanticLabel: t('collaboration.comments.internal'),
              ),
            if (comment.can('delete'))
              AppIconButton(
                icon: LucideIcons.trash2,
                label: t('collaboration.comments.delete'),
                color: colors.muted,
                onPressed: busy() ? null : () => _delete(comment),
              ),
          ],
        ),
        if (comment.body != '')
          Mentions(
            comment.body,
            names: [for (final person in comment.mentions) person.name],
          ),
        if (comment.files.isNotEmpty)
          Attachments(
            comment.files,
            by: comment.author?.name ?? t('collaboration.comments.deletedUser'),
            at: comment.createdAt,
          ),
      ],
    );
  }
}
