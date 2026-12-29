import { describe, expect, it } from 'vitest';
import { fileTypeColor, formatBytes } from './files';

describe('formatBytes', () => {
    it('keeps small sizes in bytes', () => {
        expect(formatBytes(0)).toBe('0 B');
        expect(formatBytes(980)).toBe('980 B');
    });

    it('rounds to one decimal under 100, whole numbers above', () => {
        expect(formatBytes(1536)).toBe('1.5 KB');
        expect(formatBytes(5 * 1024 * 1024)).toBe('5 MB');
        expect(formatBytes(250 * 1024 * 1024)).toBe('250 MB');
        expect(formatBytes(3.25 * 1024 ** 3)).toBe('3.3 GB');
    });
});

describe('fileTypeColor', () => {
    it('gives PDFs and unknown types their colours', () => {
        expect(fileTypeColor('pdf')).toContain('bg-red-600');
        expect(fileTypeColor('other')).toContain('bg-muted-foreground');
    });
});
