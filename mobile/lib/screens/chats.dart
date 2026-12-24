import 'package:go_router/go_router.dart';
import 'package:lucide_icons_flutter/lucide_icons.dart';
import 'package:material_ui/material_ui.dart';

import '../api/types.dart';
import '../core/app.dart';
import '../core/cache.dart';
import '../core/text.dart';
import '../ui/kit.dart';
import '../ui/palette.dart';
import '../ui/screen.dart';
import 'project.dart' show nextCursor;
import 'tabs.dart';

class ChatsScreen extends StatefulWidget {
  const ChatsScreen({super.key});

  @override
  State<ChatsScreen> createState() => _ChatsScreenState();
}

class _ChatsScreenState extends State<ChatsScreen> with Serving {
  @override
  Widget build(BuildContext context) {
    final t = context.t;
    final query = watch('chat', poll: Poll.live);
    final chats = listOf(query.data, Chat.new);

    return Scaffold(
      appBar: TabBarTop(t('nav.chat')),
      body: PageBody(
        of: [query],
        children: () => [
          AppButton.outline(
            icon: LucideIcons.plus,
            label: t('chat.newDirect'),
            onPressed: () => context.push('/new-chat'),
          ),
          if (chats.isEmpty)
            Empty(icon: LucideIcons.messageCircle, text: t('mobile.noChats'))
          else
            Rows([for (final chat in chats) _row(context, chat)]),
        ],
      ),
    );
  }

  Widget _row(BuildContext context, Chat chat) {
    final colors = Palette.of(context);
    final last = chat.lastMessage;

    return RowTile(
      lines: 1,
      lead: chat.type == 'direct' && chat.people.isNotEmpty
          ? Avatar.of(chat.people.first, size: 42)
          : DecoratedBox(
              decoration: BoxDecoration(
                color: colors.accent,
                borderRadius: BorderRadius.circular(14),
              ),
              child: SizedBox.square(
                dimension: 42,
                child: Icon(LucideIcons.hash, size: 20, color: colors.onAccent),
              ),
            ),
      title: chat.name,
      below: last == null
          ? null
          : Say.small(
              _preview(context, chat, last),
              lines: 1,
              color: chat.unread > 0 ? null : colors.muted,
            ),
      end: Column(
        crossAxisAlignment: CrossAxisAlignment.end,
        spacing: 4,
        children: [
          if (last != null)
            Say(
              context.format.recent(last.at),
              size: TextSize.tiny,
              color: colors.muted,
            ),
          Count(chat.unread),
        ],
      ),
      onTap: () => context.push('/chat/${chat.id}'),
    );
  }

  String _preview(BuildContext context, Chat chat, LastMessage last) {
    final t = context.t;
    final from = last.mine
        ? t('chat.you')
        : chat.type != 'direct' && last.from != null
        ? '${last.from}: '
        : '';
    final text =
        last.text ?? t(last.hasFiles ? 'chat.sentFiles' : 'chat.deleted');

    return '$from$text';
  }
}

/// Someone to start a chat with.
class NewChatScreen extends StatefulWidget {
  const NewChatScreen({super.key});

  @override
  State<NewChatScreen> createState() => _NewChatScreenState();
}

class _NewChatScreenState extends State<NewChatScreen> with Serving {
  final _search = TextEditingController();

  @override
  void dispose() {
    _search.dispose();
    super.dispose();
  }

  Future<void> _start(Person person) async {
    int? chat;
    await act(() async {
      final answer = await context.app.api.post('chat/direct', {
        'user_id': person.id,
      });
      chat = dataOf(answer, Chat.new)!.id;
    }, touches: ['chat']);

    if (chat != null && mounted) {
      context.pushReplacement('/chat/$chat');
    }
  }

  @override
  Widget build(BuildContext context) {
    final t = context.t;
    final query = watchPages('members', nextCursor);
    final members = {
      for (final page in query.pages)
        for (final member in listOf(page, Member.new))
          if (member.status == 'active' &&
              member.user.id != context.session.user?.id)
            member.user.id: member,
    };

    return Scaffold(
      appBar: AppBar(title: Text(t('chat.newDirect'))),
      body: PageBody(
        of: [query],
        children: () => [
          Field(controller: _search, placeholder: t('chat.findPeople')),
          ListenableBuilder(
            listenable: _search,
            builder: (context, _) {
              final people = matchPeople(
                [for (final member in members.values) member.user],
                _search.text.trim(),
                members.length,
              );

              return people.isEmpty
                  ? Say(
                      t('chat.noPeople'),
                      center: true,
                      color: Palette.of(context).muted,
                    )
                  : Rows([
                      for (final person in people)
                        RowTile(
                          lead: Avatar.of(person, size: 36),
                          title: person.name,
                          detail: members[person.id]!.jobTitle,
                          onTap: busy() ? null : () => _start(person),
                        ),
                    ]);
            },
          ),
          if (query.hasMore)
            AppButton.outline(
              label: t('mobile.more'),
              busy: query.fetchingMore,
              onPressed: query.more,
            ),
        ],
      ),
    );
  }
}
