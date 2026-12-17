#!/usr/bin/env node
// Fails when a component uses a physical Tailwind utility (ml-, pr-, left-,
// text-right, border-l, rounded-r, ...) instead of its logical twin
// (ms-, pe-, start-, text-end, border-s, rounded-e, ...). Logical utilities
// flip on their own between Arabic (RTL) and English (LTR).
//
// A line may opt out with the comment `rtl-ignore` when the physical side is
// intended, e.g. classes keyed to the sidebar's `side` prop.
import { readdirSync, readFileSync, statSync } from 'node:fs';
import { join } from 'node:path';

const ROOT = 'resources/js';
const SKIP_DIRS = new Set(['actions', 'routes', 'wayfinder']);
const PREFIX = String.raw`(?<=[\s"'\x60:!])`;
const PATTERNS = [
    new RegExp(
        PREFIX +
            String.raw`-?(?:ml|mr|pl|pr|left|right|scroll-m[lr]|scroll-p[lr])-(?=[\w\[(])`,
        'g',
    ),
    new RegExp(PREFIX + String.raw`border-[lr](?=[\s"'\x60-]|$)`, 'g'),
    new RegExp(
        PREFIX + String.raw`rounded-(?:tl|tr|bl|br|l|r)(?=[\s"'\x60-]|$)`,
        'g',
    ),
    new RegExp(PREFIX + String.raw`text-(?:left|right)(?=[\s"'\x60]|$)`, 'g'),
];
// Classes that must stay physical because they follow an explicit side.
const ALLOWED =
    /data-\[side=|data-side|side ===|slide-(?:in|out)|offcanvas\]:(?:left|right)|offcanvas\]:after|\? "left-0|: "right-0|cursor-|left-\[50%\]|rtl-ignore/;

function* files(dir) {
    for (const name of readdirSync(dir)) {
        const path = join(dir, name);

        if (statSync(path).isDirectory()) {
            if (!SKIP_DIRS.has(name)) {
                yield* files(path);
            }
        } else if (path.endsWith('.tsx')) {
            yield path;
        }
    }
}

let problems = 0;

for (const file of files(ROOT)) {
    readFileSync(file, 'utf8')
        .split('\n')
        .forEach((line, index) => {
            if (ALLOWED.test(line)) {
                return;
            }

            for (const pattern of PATTERNS) {
                for (const match of line.matchAll(pattern)) {
                    problems++;
                    console.error(
                        `${file}:${index + 1}: use a logical utility instead of "${match[0]}"`,
                    );
                }
            }
        });
}

if (problems > 0) {
    console.error(
        `\n${problems} physical left/right utilities found. Use ms/me/ps/pe/start/end/text-start/text-end/border-s/border-e/rounded-s/rounded-e.`,
    );
    process.exit(1);
}

console.log('RTL check passed: only logical utilities are used.');
