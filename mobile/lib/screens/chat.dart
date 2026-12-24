import 'dart:async';

import 'package:go_router/go_router.dart';
import 'package:lucide_icons_flutter/lucide_icons.dart';
import 'package:material_ui/material_ui.dart';

import '../api/client.dart';
import '../api/types.dart';
import '../core/app.dart';
import '../core/cache.dart';
import '../core/format.dart';
import '../core/push.dart';
import '../core/text.dart';
import '../features/comments.dart';
import '../features/composer.dart';
import '../features/files.dart';
import '../features/live.dart';
import '../features/pictures.dart';
import '../features/receipts.dart';
import '../ui/dialogs.dart';
import '../ui/kit.dart';
import '../ui/palette.dart';
import '../ui/screen.dart';

/// The ones the server takes (MessageReaction::EMOJIS).
const _emojis = ['👍', '❤️', '😂', '🎉', '👀', '✅', '🙏', '🔥'];

/// The same colour for a person everywhere in chat, as on the web.
const _personColors = [
  'blue',
  'orange',
  'green',
  'purple',
  'pink',
  'teal',
  'amber',
];

/// A chat, or one thread in it.
class ChatScreen extends StatefulWidget {
  const ChatScreen({required this.chatId, this.thread, super.key});

  final String chatId;
  final String? thread;

  @override
  State<ChatScreen> createState() => _ChatScreenState();
}

class _ChatScreenState extends State<ChatScreen> with Serving {
  int? _read;
  Timer? _receipts;
  late Push _push;

  @override
  void didChangeDependencies() {
    super.didChangeDependencies();
    _push = context.app.push;
    // Another screen can come over this one, and leave again.
    _front(ModalRoute.of(context)?.isCurrent ?? true);
  }

  void _front(bool front) {
    if (front) {
      _push.reading = widget.chatId;
    } else if (_push.reading == widget.chatId) {
      _push.reading = null;
    }
  }

  @override
  void dispose() {
    _front(false);
    _receipts?.cancel();
    super.dispose();
  }

  String get _path => 'chat/${widget.chatId}/messages';

  /// Threads are kept apart from the chat they hang on.
  String get _pagesPath =>
      widget.thread == null ? _path : '$_path?thread=${widget.thread}';

  /// What asks for the messages before a page's.
  static String? _before(Json page) => page['has_more'] == true
      ? 'before=${((page['messages'] as List).first as Json)['id']}'
      : null;

  /// Newest first, for a list that starts at the bottom.
  static List<Message> _messagesOf(Json page) => [
    for (final message in (page['messages'] as List).reversed)
      Message(message as Json),
  ];

  /// Opens a picture among all of this chat's. Older pages are asked for
  /// apart from the chat's own, which it would reload with every message.
  void _showPicture(FileItem picture, List<Json> pages) {
    final app = context.app;
    final t = context.t;
    final path = _pagesPath;
    var oldest = pages.last;

    List<Shot> shots(Json page) => [
      for (final message in _messagesOf(page))
        ...shotsOf(
          message.files,
          by: message.user?.name ?? t('chat.formerMember'),
          at: message.createdAt,
        ),
    ];

    showPictures(
      context,
      picture,
      [for (final page in pages) ...shots(page)],
      older: () async {
        final before = _before(oldest);

        if (before == null) {
          return null;
        }

        oldest = await app.api.get(
          '$path${path.contains('?') ? '&' : '?'}$before',
        );

        return shots(oldest);
      },
    );
  }

  void _onEvent(String event) {
    final cache = context.app.cache;

    if (event != 'chat.receipts') {
      cache.refresh([_path]);
    } else if (widget.thread == null) {
      // Everyone in a room gets a message at once: one refresh for all.
      _receipts ??= Timer(const Duration(seconds: 1), () {
        _receipts = null;
        cache.refresh([_path]);
      });
    }
  }

  /// How far the message got, on one's own in the chat itself. Null from
  /// a server that doesn't tell yet.
  static Reach? _reach(Message message, List<Json> pages) {
    final receipts = pages.first['receipts'] as List?;

    return receipts == null || !message.mine || message.deleted
        ? null
        : reachOf(message, [
            for (final receipt in receipts) Receipt(receipt as Json),
          ]);
  }

  /// Tells the server how far this person has read.
  Future<void> _markRead(int newest) async {
    if (_read == newest || widget.thread != null) {
      return;
    }

    _read = newest;
    final app = context.app;

    try {
      await app.api.post('chat/${widget.chatId}/read', {'message_id': newest});
      app.cache.refresh(['chat']);
      unawaited(app.push.clearChat(widget.chatId));
    } on ApiError {
      _read = null; // With the next message, then.
    }
  }

  Future<bool> _send(Draft draft) => act(
    () => context.app.api.upload(_path, {
      'body': draft.body,
      'mentions': draft.mentionIds,
      if (mentionsRoom(draft.body)) 'mention_room': 1,
      'parent_id': ?widget.thread,
    }, draft.files),
    touches: ['chat'],
  );

  Future<void> _react(Message message, String emoji) => act(
    () => context.app.api.post('chat/messages/${message.id}/reactions', {
      'emoji': emoji,
    }),
    touches: [_path],
  );

  Future<void> _delete(Message message) async {
    final t = context.t;
    final sure = await confirm(
      context,
      t('chat.confirmDelete'),
      t('chat.delete'),
    );

    if (sure && mounted) {
      await act(
        () => context.app.api.delete('chat/messages/${message.id}'),
        touches: ['chat'],
      );
    }
  }

  void _openThread(Message message) =>
      context.push('/chat/${widget.chatId}?thread=${message.id}');

  void _hold(Message message, Reach? reach, List<Person> people) =>
      showPanel<void>(context, context.t('chat.react'), (context) {
        void then(void Function() run) {
          Navigator.pop(context);
          run();
        }

        return Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: 12,
          children: [
            if (reach != null) ReachPeople(reach, people: people),
            Wrap(
              alignment: WrapAlignment.spaceBetween,
              children: [
                for (final emoji in _emojis)
                  IconButton(
                    tooltip: emoji,
                    onPressed: () => then(() => _react(message, emoji)),
                    icon: Text(emoji, style: const TextStyle(fontSize: 24)),
                  ),
              ],
            ),
            if (widget.thread == null || message.mine)
              Rows([
                if (widget.thread == null)
                  RowTile(
                    icon: LucideIcons.reply,
                    title: context.t('chat.reply'),
                    onTap: () => then(() => _openThread(message)),
                  ),
                if (message.mine)
                  RowTile(
                    icon: LucideIcons.trash2,
                    danger: true,
                    title: context.t('chat.delete'),
                    onTap: () => then(() => _delete(message)),
                  ),
              ]),
          ],
        );
      });

  @override
  Widget build(BuildContext context) {
    final t = context.t;
    final company = context.session.company;
    final thread = widget.thread;
    final chat = dataOf(watch('chat/${widget.chatId}').data, Chat.new);
    final query = watchPages(_pagesPath, _before, poll: Poll.live);
    final messages = [for (final page in query.pages) ..._messagesOf(page)];

    if (messages.isNotEmpty) {
      final newest = messages.first.id;
      WidgetsBinding.instance.addPostFrameCallback((_) {
        if (mounted) {
          unawaited(_markRead(newest));
        }
      });
    }

    return Scaffold(
      appBar: AppBar(
        title: Text(thread == null ? chat?.name ?? '' : t('chat.thread')),
      ),
      body: LiveChannel(
        channel: company == null
            ? null
            : 'company.${company.id}.chat.${widget.chatId}',
        onEvent: _onEvent,
        child: Column(
          children: [
            Expanded(child: _messages(context, query, messages, chat)),
            if (chat != null)
              chat.can('post')
                  ? Composer(
                      placeholder: thread == null
                          ? t('chat.writeTo', {'name': chat.name})
                          : t('chat.replyPlaceholder'),
                      people: [
                        for (final person in chat.members)
                          if (person.id != context.session.user?.id) person,
                      ],
                      onSend: _send,
                    )
                  : SafeArea(
                      top: false,
                      child: Padding(
                        padding: const EdgeInsets.all(16),
                        child: Say.small(
                          t(
                            chat.archived
                                ? 'chat.archivedNote'
                                : 'chat.readOnly',
                          ),
                          center: true,
                          color: Palette.of(context).muted,
                        ),
                      ),
                    ),
          ],
        ),
      ),
    );
  }

  Widget _messages(
    BuildContext context,
    PagedQuery query,
    List<Message> messages,
    Chat? chat,
  ) {
    if (query.data == null) {
      return query.error == null
          ? const Loading()
          : Failed(error: query.error!, retry: query.fetch);
    }

    if (messages.isEmpty) {
      return Center(
        child: Empty(
          icon: LucideIcons.smilePlus,
          text: context.t('chat.empty'),
        ),
      );
    }

    final names = [
      for (final person in chat?.members ?? const <Person>[]) person.name,
    ];

    return NotificationListener<ScrollUpdateNotification>(
      onNotification: (scroll) {
        if (scroll.metrics.extentAfter < 400) {
          unawaited(query.more());
        }

        return false;
      },
      child: ListView.builder(
        reverse: true,
        padding: const EdgeInsets.all(12),
        keyboardDismissBehavior: ScrollViewKeyboardDismissBehavior.onDrag,
        itemCount: messages.length + (query.hasMore ? 1 : 0),
        itemBuilder: (context, i) => i == messages.length
            ? const Padding(padding: EdgeInsets.all(16), child: Loading())
            : _Bubble(
                key: ValueKey(messages[i].id),
                message: messages[i],
                previous: i + 1 < messages.length ? messages[i + 1] : null,
                names: names,
                direct: chat?.type == 'direct',
                reach: _reach(messages[i], query.pages)?.status,
                onHold: () => _hold(
                  messages[i],
                  chat == null || chat.type == 'direct'
                      ? null
                      : _reach(messages[i], query.pages),
                  chat?.members ?? const [],
                ),
                onReact: (emoji) => _react(messages[i], emoji),
                onThread: () => _openThread(messages[i]),
                onPicture: (picture) => _showPicture(picture, query.pages),
              ),
      ),
    );
  }
}

class _Bubble extends StatelessWidget {
  const _Bubble({
    required this.message,
    required this.previous,
    required this.names,
    required this.direct,
    required this.reach,
    required this.onHold,
    required this.onReact,
    required this.onThread,
    required this.onPicture,
    super.key,
  });

  final Message message;
  final Message? previous;
  final List<String> names;
  final bool direct;
  final ReachStatus? reach;
  final VoidCallback onHold;
  final ValueChanged<String> onReact;
  final VoidCallback onThread;
  final ValueChanged<FileItem> onPicture;

  @override
  Widget build(BuildContext context) {
    final t = context.t;
    final colors = Palette.of(context);
    final day = dayOf(message.createdAt.toLocal());
    final newDay =
        previous == null || dayOf(previous!.createdAt.toLocal()) != day;
    // The same person's messages in a row stay together.
    final grouped =
        !newDay &&
        message.user != null &&
        message.user!.id == previous?.user?.id;
    final mine = message.mine;
    final showPerson = !mine && !direct;
    final link = Say.style(
      context,
      TextSize.small,
      color: colors.primary,
      weight: FontWeight.w500,
    );

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        SizedBox(height: grouped ? 2 : 10),
        if (newDay)
          Padding(
            padding: const EdgeInsets.symmetric(vertical: 10),
            child: Say(
              context.format.chatDay(message.createdAt),
              size: TextSize.tiny,
              center: true,
              color: colors.muted,
            ),
          ),
        Row(
          mainAxisAlignment: mine
              ? MainAxisAlignment.end
              : MainAxisAlignment.start,
          crossAxisAlignment: CrossAxisAlignment.start,
          spacing: 8,
          children: [
            if (showPerson)
              grouped
                  ? const SizedBox(width: 30)
                  : Avatar.of(message.user, size: 30),
            ConstrainedBox(
              constraints: BoxConstraints(
                maxWidth: MediaQuery.sizeOf(context).width * 0.76,
              ),
              child: Column(
                crossAxisAlignment: mine
                    ? CrossAxisAlignment.end
                    : CrossAxisAlignment.start,
                spacing: 4,
                children: [
                  _bubble(context, named: showPerson && !grouped),
                  for (final task in message.tasks)
                    InkWell(
                      onTap: () => context.push('/task/${task.ref}'),
                      child: Text('${task.ref} · ${task.title}', style: link),
                    ),
                  if (message.reactions.isNotEmpty)
                    Wrap(
                      spacing: 4,
                      runSpacing: 4,
                      children: [
                        for (final reaction in message.reactions)
                          _reaction(context, reaction),
                      ],
                    ),
                  if (message.replyCount > 0)
                    InkWell(
                      onTap: onThread,
                      child: Text(
                        t('chat.replies', {'count': message.replyCount}),
                        style: link,
                      ),
                    ),
                ],
              ),
            ),
          ],
        ),
      ],
    );
  }

  Widget _bubble(BuildContext context, {required bool named}) {
    final t = context.t;
    final colors = Palette.of(context);
    final mine = message.mine;
    final quiet = mine ? colors.onPrimary : colors.muted;
    const round = Radius.circular(16);
    const corner = Radius.circular(4);
    final edited = message.edited ? ' ${t('chat.edited')}' : '';

    return Material(
      color: mine ? colors.primary : colors.card,
      clipBehavior: Clip.antiAlias,
      shape: RoundedRectangleBorder(
        side: mine ? BorderSide.none : BorderSide(color: colors.border),
        borderRadius: BorderRadiusDirectional.only(
          topStart: round,
          topEnd: round,
          bottomStart: mine ? round : corner,
          bottomEnd: mine ? corner : round,
        ),
      ),
      child: InkWell(
        onLongPress: message.deleted ? null : onHold,
        child: Padding(
          padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 8),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            spacing: 4,
            children: [
              if (named)
                Say.small(
                  message.user?.name ?? t('chat.formerMember'),
                  weight: FontWeight.w600,
                  color: colors
                      .named(
                        _personColors[(message.user?.id ?? 0) %
                            _personColors.length],
                      )
                      .text,
                ),
              if (message.deleted)
                Say.small(t('chat.deleted'), color: quiet)
              else if (message.body case final body? when body != '')
                Mentions(
                  body,
                  names: names,
                  color: mine ? colors.onPrimary : null,
                ),
              if (message.files.isNotEmpty)
                Attachments(
                  message.files,
                  by: message.user?.name ?? t('chat.formerMember'),
                  at: message.createdAt,
                  onPicture: onPicture,
                ),
              Row(
                mainAxisSize: MainAxisSize.min,
                spacing: 4,
                children: [
                  Say(
                    context.format.time(message.createdAt) + edited,
                    size: TextSize.tiny,
                    color: quiet,
                  ),
                  if (reach case final reach?) ReachMark(reach),
                ],
              ),
            ],
          ),
        ),
      ),
    );
  }

  Widget _reaction(BuildContext context, Reaction reaction) {
    final colors = Palette.of(context);

    return Semantics(
      button: true,
      selected: reaction.mine,
      child: Material(
        color: reaction.mine ? colors.accent : colors.card,
        shape: StadiumBorder(
          side: BorderSide(
            color: reaction.mine ? colors.primary : colors.border,
          ),
        ),
        child: InkWell(
          customBorder: const StadiumBorder(),
          onTap: () => onReact(reaction.emoji),
          child: Padding(
            padding: const EdgeInsets.symmetric(horizontal: 8, vertical: 3),
            child: Say(
              '${reaction.emoji} ${reaction.count}',
              size: TextSize.tiny,
            ),
          ),
        ),
      ),
    );
  }
}
