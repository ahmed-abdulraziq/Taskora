// Draws the app's icons from the Taskora mark (the same as
// resources/js/components/app-logo-icon.tsx). Run with `npm run icons` from
// a machine with the repository's own packages (it uses its Playwright).
import { createRequire } from 'node:module';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

const here = path.dirname(fileURLToPath(import.meta.url));
const require = createRequire(path.resolve(here, '../../package.json'));
const { chromium } = require('@playwright/test');

const mark = (scale) =>
    `<path d="M4 7h16M4 12h10M4 17h6" transform="translate(${12 - 12 * scale} ${12 - 12 * scale}) scale(${scale})" fill="none" stroke="#fff" stroke-width="2.4" stroke-linecap="round"/>`;

const icons = [
    // The store and iOS round the corners themselves.
    [
        'icon.png',
        1024,
        `<rect width="24" height="24" fill="#4f39f6"/>${mark(0.62)}`,
    ],
    // Android masks the outer third away.
    ['icon-foreground.png', 1024, mark(0.44)],
    ['icon-notification.png', 96, mark(1)],
];

const browser = await chromium.launch();
const page = await browser.newPage();

for (const [name, size, body] of icons) {
    await page.setViewportSize({ width: size, height: size });
    await page.setContent(
        `<body style="margin:0"><svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" width="${size}" height="${size}" style="display:block">${body}</svg>`,
    );
    await page.screenshot({
        path: path.resolve(here, '../assets', name),
        omitBackground: true,
    });
}

await browser.close();
