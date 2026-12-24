/**
 * Makes the stores' pictures from the app's own screens (see README.md):
 *
 *     node mobile/store/images.mjs
 */
import { mkdirSync, readFileSync, readdirSync } from 'node:fs';
import { dirname, join } from 'node:path';
import { fileURLToPath } from 'node:url';
import { chromium } from 'playwright';

const here = dirname(fileURLToPath(import.meta.url));
const app = join(here, '..');
const data = (path, type) =>
    `data:${type};base64,${readFileSync(join(app, path)).toString('base64')}`;

/** The screen integration_test/store_test.dart took, and what it says. */
const slides = [
    ['1', 'يومك كله في شاشة واحدة', 'Your whole day on one screen'],
    ['2', 'كل تفاصيل المهمة بين يديك', 'Every task, down to the detail'],
    ['7', 'محادثات الفريق بجانب العمل', 'Team chat next to the work'],
    ['4', 'اجتماعاتك وردّك عليها', 'Your meetings, answered in a tap'],
    ['5', 'سجّل وقتك بضغطة', 'Time tracked with one tap'],
    ['6', 'حضورك وإجازاتك ومرتبك', 'Attendance, leave and payslips'],
];
const sizes = { play: [1080, 1920], iphone: [1320, 2868] };
const tagline = {
    ar: 'المشاريع والمهام والوقت<br>وعمل الفريق في مكان واحد',
    en: 'Projects, tasks, time<br>and teamwork in one place',
};

const fonts = readdirSync(join(app, 'assets/fonts'))
    .filter((name) => name.endsWith('.ttf'))
    .map((name) => {
        const weight = name.match(/_(\d+)/)[1];

        return `@font-face { font-family: Plex; font-weight: ${weight};
            src: url(${data(`assets/fonts/${name}`, 'font/ttf')}) }`;
    })
    .join('\n');

const page = (locale, body) => `<!doctype html>
<html lang="${locale}" dir="${locale === 'ar' ? 'rtl' : 'ltr'}"><style>
    ${fonts}
    * { box-sizing: border-box; margin: 0 }
    body { background: #4f39f6; color: #fff; font-family: Plex; overflow: hidden }
    .slide { align-items: center; display: flex; flex-direction: column;
        gap: 5vw; height: 100vh; padding: 9vw 7vw 0 }
    h1 { font-size: 7.4vw; font-weight: 700; line-height: 1.35;
        text-align: center; text-wrap: balance }
    .phone { background: #14112e; border-radius: 6vw 6vw 0 0; flex: 1;
        min-height: 0; padding: 1.6vw 1.6vw 0; width: var(--width) }
    .phone div { background: #fff top / 100% auto no-repeat;
        border-radius: 4.6vw 4.6vw 0 0; height: 100% }
    .banner { align-items: center; display: flex; gap: 48px; height: 100vh;
        justify-content: center }
    .banner img { height: 210px }
    .banner h1 { font-size: 76px; line-height: 1.2; text-align: start }
    .banner p { font-size: 34px; line-height: 1.5 }
</style>${body}</html>`;

// CHROMIUM: a browser other than Playwright's own.
const browser = await chromium.launch({ executablePath: process.env.CHROMIUM });
const tab = await browser.newPage();

async function shoot(path, [width, height], html) {
    await tab.setViewportSize({ width, height });
    await tab.setContent(html);
    await tab.evaluate(() => document.fonts.ready);
    await tab.screenshot({ path, quality: 90, type: 'jpeg' });
}

for (const [n, locale] of ['ar', 'en'].entries()) {
    const folder = join(here, locale);
    mkdirSync(folder, { recursive: true });

    for (const [i, slide] of slides.entries()) {
        const screen = data(
            `build/screens/${locale}-${slide[0]}.png`,
            'image/png',
        );

        for (const [store, size] of Object.entries(sizes)) {
            await shoot(
                join(folder, `${store}-${i + 1}.jpg`),
                size,
                page(
                    locale,
                    `<div class="slide" style="--width: ${store === 'play' ? 80 : 90}vw">
                        <h1>${slide[n + 1]}</h1>
                        <div class="phone">
                            <div style="background-image: url(${screen})"></div>
                        </div>
                    </div>`,
                ),
            );
        }
    }

    await shoot(
        join(folder, 'play-banner.jpg'),
        [1024, 500],
        page(
            locale,
            `<div class="banner">
                <img src="${data('assets/icon-foreground.png', 'image/png')}" alt="">
                <div><h1>Taskora</h1><p>${tagline[locale]}</p></div>
            </div>`,
        ),
    );
}

await browser.close();
