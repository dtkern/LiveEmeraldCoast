import { expect, test } from './support/test';
import { expectNoSeriousA11yViolations, OWNER } from './support/axe';

test('the owner renames a page, publishes it and sees it on the site', async ({ page }, testInfo) => {
    // One project edits the shared page; two at once would race.
    test.skip(testInfo.project.name !== 'desktop', 'desktop only');

    const title = `E2E admin page ${Date.now()}`;

    await page.goto('/admin/login');
    await page.getByLabel('Email address').fill(OWNER.email);
    await page.getByRole('textbox', { name: 'Password' }).fill(OWNER.password);
    await page.getByRole('button', { name: 'Sign in' }).click();
    await expect(page.getByRole('heading', { name: 'Dashboard' })).toBeVisible();

    await page.goto('/admin/pages');
    await page.getByRole('link', { name: 'E2E admin page' }).first().click();
    await page.getByLabel('Title*').fill(title);

    const publish = page.getByRole('button', { name: 'Publish', exact: true });
    if (await publish.isVisible()) {
        await publish.click();
        await expect(page.getByText('Published.')).toBeVisible();
    } else {
        await page.getByRole('button', { name: 'Save changes' }).click();
        await expect(page.getByText('Saved')).toBeVisible();
    }

    await page.goto('/e2e-admin-page');
    await expect(page.getByRole('heading', { level: 1 })).toContainText('E2E admin page');
    await expect(page).toHaveTitle(new RegExp(title));
    await expectNoSeriousA11yViolations(page);
});
