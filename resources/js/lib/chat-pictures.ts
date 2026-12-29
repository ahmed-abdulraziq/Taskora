import type { ChatMessage, FileItem, Person } from '@/types';

/** A picture sent in a chat, who sent it and when. */
export type ChatPicture = {
    file: FileItem;
    user: Person | null;
    at: string;
};

/** Pictures a browser shows by itself; the rest stay file cards. */
export function isPicture(file: FileItem): boolean {
    return file.file_type === 'image' && file.previewable && file.can.view;
}

/** Every picture in these messages, in the order they were sent. */
export function picturesOf(messages: ChatMessage[]): ChatPicture[] {
    return messages.flatMap((message) =>
        message.files.filter(isPicture).map((file) => ({
            file,
            user: message.user,
            at: message.created_at,
        })),
    );
}
