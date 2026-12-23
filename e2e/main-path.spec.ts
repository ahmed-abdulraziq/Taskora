import { expect, test } from '@playwright/test';
import { settled, translator, verificationLink } from './support/app';

/**
 * The main path, once in each language (H13): sign up, verify the email,
 * make a company, a project and a task, time the task, comment on it,
 * run it in a sprint, plan a milestone and find it on the calendar, log
 * time on the week's timesheet, see it in the company report and
 * download that as a PDF, and upload a file.
 */
test('a new person gets from sign-up to tracked time and a file', async ({
    page,
}, testInfo) => {
    const language = testInfo.project.name === 'arabic' ? 'ar' : 'en';
    const direction = language === 'ar' ? 'rtl' : 'ltr';
    const t = translator(language);
    const run = `${language}${Date.now().toString(36)}`;
    const email = `e2e-${run}@example.test`;
    const password = 'Correct-Horse-Battery-9';
    const slug = `e2e-${run}`;

    await test.step('sign up', async () => {
        await page.goto('/register');
        await expect(page.locator('html')).toHaveAttribute('lang', language);
        await expect(page.locator('html')).toHaveAttribute('dir', direction);

        await page.locator('#name').fill(`E2E ${run}`);
        await page.locator('#email').fill(email);
        await page.locator('#password').fill(password);
        await page.locator('#password_confirmation').fill(password);
        await page.locator('#terms').click();
        await page.locator('[data-test="register-user-button"]').click();

        await expect(page).toHaveURL(/\/(email\/verify|verify-email)/);
    });

    await test.step('verify the email', async () => {
        await page.goto(await verificationLink(email));
        await expect(page).not.toHaveURL(/\/(email\/verify|verify-email)/);
    });

    await test.step('make a company', async () => {
        await page.goto('/onboarding');
        await page.locator('#name').fill(`Company ${run}`);
        await page.locator('#slug').fill(slug);
        await page.locator('[data-test="create-company-button"]').click();

        await expect(page).toHaveURL(new RegExp(`/${slug}(/|$)`));
        await expect(page.locator('html')).toHaveAttribute('dir', direction);
    });

    await test.step('make a project', async () => {
        await page.goto(`/${slug}/projects`);
        // The header and the empty list both offer it.
        await page
            .getByRole('button', { name: t('projects.new') })
            .first()
            .click();
        await page.locator('#new-project-name').fill('Launch site');
        await page.locator('#new-project-key').fill('WEB');
        await page.getByRole('button', { name: t('projects.create') }).click();

        await expect(page).toHaveURL(new RegExp(`/${slug}/projects/WEB`));
    });

    await test.step('add a task', async () => {
        await page.getByRole('button', { name: t('tasks.new') }).click();
        await page.locator('#new-task-title').fill('Write the copy');
        await page.getByRole('button', { name: t('tasks.create') }).click();

        await expect(
            page.getByRole('button', { name: /WEB-1\s*Write the copy/ }),
        ).toBeVisible();
    });

    await test.step('time the task', async () => {
        await page
            .getByRole('button', { name: /WEB-1\s*Write the copy/ })
            .click();

        const drawer = page.getByRole('dialog');
        const start = drawer.getByRole('button', {
            name: t('time.startTimer'),
        });
        const stop = drawer.getByRole('button', { name: t('time.stopTimer') });

        await start.click();
        await expect(stop).toBeVisible();
        await page.waitForTimeout(1_500);
        await stop.click();
        await expect(start).toBeVisible();
        await page.keyboard.press('Escape');
    });

    await test.step('comment on the task', async () => {
        const comment = `${t('collaboration.comments.title')} ${run}`;

        await page
            .getByRole('button', { name: /WEB-1\s*Write the copy/ })
            .click();

        const drawer = page.getByRole('dialog');
        await drawer
            .getByRole('textbox', {
                name: t('collaboration.comments.placeholder'),
            })
            .fill(comment);
        await drawer
            .getByRole('button', {
                name: t('collaboration.comments.post'),
                exact: true,
            })
            .click();
        await expect(drawer.getByText(comment)).toBeVisible();

        await drawer
            .getByRole('tab', { name: t('collaboration.activity.title') })
            .click();
        await expect(
            drawer.getByText(t('collaboration.activity.commented')),
        ).toBeVisible();
        await page.keyboard.press('Escape');

        await page.goto(`/${slug}/projects/WEB/activity`);
        await expect(page.getByText(comment).first()).toBeVisible();

        await page
            .getByRole('button', {
                name: t('collaboration.notifications.open'),
            })
            .click();
        await expect(
            page.getByText(t('collaboration.notifications.empty')),
        ).toBeVisible();
        await page.keyboard.press('Escape');
    });

    await test.step('plan a sprint, fill it and run it on the board', async () => {
        const sprint = t('sprints.defaultName', { number: '1' });

        await page.goto(`/${slug}/projects/WEB/backlog`);
        await page.getByRole('button', { name: t('sprints.plan') }).click();
        const dialog = page.getByRole('dialog');
        await expect(dialog.locator('#sprint-name')).toHaveValue(sprint);
        await dialog.getByRole('button', { name: t('sprints.create') }).click();
        await expect(dialog).toBeHidden();

        await page
            .getByRole('checkbox', {
                name: t('sprints.select', { ref: 'WEB-1' }),
            })
            .click();
        await page
            .getByRole('combobox', { name: t('sprints.moveTo') })
            .selectOption({ label: sprint });
        await expect(page.getByText(t('sprints.emptyBacklog'))).toBeVisible();

        await page.getByRole('button', { name: t('sprints.start') }).click();
        await page
            .getByRole('dialog')
            .getByRole('button', { name: t('sprints.start') })
            .click();
        await expect(page.getByText(t('sprints.running'))).toBeVisible();

        await page.goto(`/${slug}/projects/WEB/board`);
        await expect(
            page.getByRole('link', { name: t('sprints.thisSprint') }),
        ).toBeVisible();
        await expect(page.getByText('Write the copy')).toBeVisible();
    });

    await test.step('plan a milestone and find it on the calendar', async () => {
        const name = `Beta ${run}`;

        await page.goto(`/${slug}/projects/WEB/timeline`);
        await page.getByRole('button', { name: t('milestones.add') }).click();
        const dialog = page.getByRole('dialog');
        await dialog.locator('#milestone-name').fill(name);
        // It starts on the day being looked at: today.
        await expect(dialog.locator('#milestone-date')).not.toHaveValue('');
        await dialog
            .getByRole('button', { name: t('milestones.create') })
            .click();
        await expect(dialog).toBeHidden();
        await expect(page.getByText(name).first()).toBeVisible();

        await page.goto(`/${slug}/calendar`);
        await expect(
            page.getByRole('heading', { name: t('calendar.title') }),
        ).toBeVisible();
        await expect(page.getByText(name).first()).toBeVisible();
    });

    await test.step('log time on the timesheet', async () => {
        await page.goto(`/${slug}/time-tracker`);

        const row = page.locator('tr', { hasText: 'WEB-1' });
        const today = row.locator('input.border-primary\\/40');

        await today.fill('1:30');
        await today.press('Enter');
        await settled(page);

        await page.reload();
        await expect(
            page
                .locator('tr', { hasText: 'WEB-1' })
                .locator('input.border-primary\\/40'),
        ).toHaveValue('1:30');
    });

    await test.step('see the hours in the company report and download it', async () => {
        await page.goto(`/${slug}/reports?tab=members`);

        await expect(
            page.getByRole('heading', { name: t('reports.title') }),
        ).toBeVisible();
        // The 1:30 logged above, as hours.
        await expect(
            page.getByRole('cell', { name: '1.5' }).first(),
        ).toBeVisible();

        const download = page.waitForEvent('download');
        await page
            .getByRole('link', { name: t('reports.downloadPdf') })
            .click();
        expect((await download).suggestedFilename()).toMatch(/\.pdf$/);
    });

    await test.step('upload a file', async () => {
        await page.goto(`/${slug}/files`);

        const chooser = page.waitForEvent('filechooser');
        await page.getByRole('button', { name: t('files.upload') }).click();
        await (
            await chooser
        ).setFiles({
            name: `brief-${run}.txt`,
            mimeType: 'text/plain',
            buffer: Buffer.from('The launch brief.\n'),
        });

        await expect(page.getByText(`brief-${run}.txt`).first()).toBeVisible();
    });
});
