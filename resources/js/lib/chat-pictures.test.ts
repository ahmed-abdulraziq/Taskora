import { describe, expect, it } from 'vitest';
import type { ChatMessage, FileItem } from '@/types';
import { isPicture, picturesOf } from './chat-pictures';

const file = (id: number, more: Partial<FileItem> = {}) =>
    ({
        id,
        file_type: 'image',
        previewable: true,
        can: { view: true },
        ...more,
    }) as FileItem;

const message = (files: FileItem[], created_at: string) =>
    ({ files, created_at, user: null }) as unknown as ChatMessage;

describe('isPicture', () => {
    it('leaves out files a browser cannot show as a picture', () => {
        expect(isPicture(file(1))).toBe(true);
        expect(isPicture(file(1, { previewable: false }))).toBe(false);
        expect(isPicture(file(1, { file_type: 'pdf' }))).toBe(false);
    });
});

describe('picturesOf', () => {
    it('lists the pictures of every message in order', () => {
        const pictures = picturesOf([
            message([file(4), file(5, { file_type: 'pdf' })], 'monday'),
            message([], 'tuesday'),
            message([file(7), file(6)], 'friday'),
        ]);

        expect(pictures.map((p) => [p.file.id, p.at])).toEqual([
            [4, 'monday'],
            [7, 'friday'],
            [6, 'friday'],
        ]);
    });
});
