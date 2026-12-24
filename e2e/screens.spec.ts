import { expect, test } from '@playwright/test';
import { settled, verificationLink } from './support/app';

// The pages a company's people open, under /{company}/ (T-607).
const COMPANY_PAGES = [
    'dashboard',
    'projects',
    'my-tasks',
    'calendar',
    'time-tracker',
    'approvals',
    'chat',
    'meetings',
    'files',
    'reports',
    'notifications',
    'teams',
    'clients',
    'members',
    'departments',
    'admin',
    'roles',
    'company',
    'company/security',
    'integrations',
    'storage',
    'audit',
    'files/admin',
];

// The person's own pages.
const OWN_PAGES = [
    '/settings/profile',
    '/settings/connected-accounts',
    '/settings/devices',
    '/settings/notifications',
    '/settings/appearance',
];

// Pages open to everyone.
const PUBLIC_PAGES = ['/', '/terms', '/privacy', '/login', '/register'];

/**
 * Every main screen, once in each language (T-607): it opens, runs without
 * a script error, reads in the language's direction, and nothing pushes it
 * wider than the window, the usual sign of a layout that breaks in
 * right-to-left.
 */
test('every main screen opens cleanly in its language and direction', async ({
    page,
}, testInfo) => {
    const language = testInfo.project.name === 'arabic' ? 'ar' : 'en';
    const direction = language === 'ar' ? 'rtl' : 'ltr';
    const run = `${language}${Date.now().toString(36)}`;
    const email = `screens-${run}@example.test`;
    const password = 'Correct-Horse-Battery-9';
    const slug = `screens-${run}`;
    const errors: string[] = [];

    page.on('pageerror', (error) => errors.push(error.message));

    const check = async (path: string) => {
        const response = await page.goto(path);
        await settled(page);

        expect(response?.status(), path).toBeLessThan(400);
        await expect(page.locator('html'), path).toHaveAttribute(
            'dir',
            direction,
        );

        const overflow = await page.evaluate(
            () =>
                document.documentElement.scrollWidth -
                document.documentElement.clientWidth,
        );
        expect(
            overflow,
            `${path} is wider than the window`,
        ).toBeLessThanOrEqual(1);
        expect(errors, path).toEqual([]);
    };

    for (const path of PUBLIC_PAGES) {
        await check(path);
    }

    await page.goto('/register');
    await page.locator('#name').fill(`Screens ${run}`);
    await page.locator('#email').fill(email);
    await page.locator('#password').fill(password);
    await page.locator('#password_confirmation').fill(password);
    await page.locator('#terms').click();
    await page.locator('[data-test="register-user-button"]').click();
    await expect(page).toHaveURL(/\/(email\/verify|verify-email)/);
    await page.goto(await verificationLink(email));

    await page.goto('/onboarding');
    await page.locator('#name').fill(`Company ${run}`);
    await page.locator('#slug').fill(slug);
    await page.locator('[data-test="create-company-button"]').click();
    await expect(page).toHaveURL(new RegExp(`/${slug}(/|$)`));

    for (const path of COMPANY_PAGES) {
        await check(`/${slug}/${path}`);
    }

    for (const path of OWN_PAGES) {
        await check(path);
    }

    // Again on a phone's width.
    await page.setViewportSize({ width: 390, height: 844 });

    for (const path of [
        ...COMPANY_PAGES.map((p) => `/${slug}/${p}`),
        ...OWN_PAGES,
        ...PUBLIC_PAGES,
    ]) {
        await check(path);
    }
});
