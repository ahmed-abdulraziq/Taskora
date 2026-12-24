import type { FileItem } from './files';
import type { ColorName, Person } from './projects';

export type ConversationType = 'direct' | 'group' | 'room';
export type RoomVisibility = 'public' | 'private';
export type RoomCreators = 'everyone' | 'managers';

export type ConversationSummary = {
    id: number;
    type: ConversationType;
    name: string;
    visibility: RoomVisibility | null;
    source: 'project' | 'department' | null;
    archived: boolean;
    muted: boolean;
    people: Person[];
    direct_user_id: number | null;
    last_message_at: string | null;
};

export type ConversationListItem = ConversationSummary & {
    unread: number;
    last_message: {
        from: string | null;
        mine: boolean;
        text: string | null;
        has_files: boolean;
        at: string;
    } | null;
};

export type ChatTaskCard = {
    id: number;
    ref: string;
    title: string;
    status: string | null;
    done: boolean;
    project: { key: string; name: string; color: ColorName };
};

export type ChatMessage = {
    id: number;
    conversation_id: number;
    parent_id: number | null;
    user: Person | null;
    mine: boolean;
    body: string | null;
    deleted: boolean;
    edited: boolean;
    mentions: number[];
    mentions_room: boolean;
    pinned: boolean;
    reply_count: number;
    last_reply_at: string | null;
    created_at: string;
    reactions: { emoji: string; count: number; mine: boolean }[];
    files: FileItem[];
    tasks: ChatTaskCard[];
    task: { id: number; ref: string } | null;
};

/** How far one of the others got in a chat. */
export type ChatReceipt = {
    user_id: number;
    delivered_id: number;
    read_id: number;
    /** Null for someone who hasn't opened chat yet. */
    joined_at: string | null;
};

export type ConversationDetail = ConversationSummary & {
    description: string | null;
    member_count: number;
    members: (Person & { moderator: boolean })[];
    joined: boolean;
    can: {
        post: boolean;
        manage: boolean;
        pin: boolean;
        add_people: boolean;
        leave: boolean;
        join: boolean;
    };
    pinned: ChatMessage[];
};

export type ActiveConversation = ConversationDetail & {
    messages: ChatMessage[];
    has_more: boolean;
    receipts: ChatReceipt[];
    thread: { root: ChatMessage; replies: ChatMessage[] } | null;
};

export type ChatSearchResult = {
    id: number;
    conversation: ConversationSummary;
    parent_id: number | null;
    user: Person | null;
    body: string;
    created_at: string;
};

export type BrowseRoom = {
    id: number;
    name: string;
    description: string | null;
    members: number;
    joined: boolean;
    archived: boolean;
};

export type ChatSettings = {
    room_creators: RoomCreators;
    retention_days: number | null;
    guests: boolean;
};

export type ChatProjectOption = {
    id: number;
    name: string;
    key: string;
    color: ColorName;
};
