type Block =
    | { kind: 'heading' | 'small' | 'text'; lines: string[] }
    | { kind: 'bullets' | 'numbers'; lines: string[] };

/** Lines that go together: a heading, a list or a paragraph. */
export function blocksOf(body: string): Block[] {
    const blocks: Block[] = [];

    for (const line of body.split(/\r?\n/)) {
        const last = blocks.at(-1);
        const [kind, text]: [Block['kind'] | 'gap', string] = /^##+ /.test(line)
            ? ['small', line.replace(/^##+ /, '')]
            : line.startsWith('# ')
              ? ['heading', line.slice(2)]
              : /^[-•] /.test(line)
                ? ['bullets', line.slice(2)]
                : /^[0-9٠-٩]+[.)-] /.test(line)
                  ? ['numbers', line.replace(/^[0-9٠-٩]+[.)-] /, '')]
                  : line.trim() === ''
                    ? ['gap', '']
                    : ['text', line];

        if (kind === 'gap') {
            blocks.push({ kind: 'text', lines: [] });
        } else if (
            last?.kind === kind &&
            kind !== 'heading' &&
            kind !== 'small'
        ) {
            last.lines.push(text);
        } else {
            blocks.push({ kind, lines: [text] });
        }
    }

    return blocks.filter((block) => block.lines.length > 0);
}
