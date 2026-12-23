import { resolve } from 'node:path';
import { expect, test } from './support/test';
import { expectNoSeriousA11yViolations, MEMBER_SESSION } from './support/axe';

test.describe('signed in as a member', () => {
    test.use({ storageState: MEMBER_SESSION });

    test('the account home offers to share events and photos', async ({ page }) => {
        await page.goto('/account');

        await expect(page.getByRole('heading', { name: 'Your account' })).toBeVisible();
        await expect(page.getByRole('link', { name: 'Share an event' })).toBeVisible();
        await expect(page.getByRole('link', { name: 'Share photos' })).toBeVisible();
        await expectNoSeriousA11yViolations(page);
    });

    test('the member shares an event and sees it waiting for review', async ({ page }, testInfo) => {
        const title = `E2E shared ${testInfo.project.name} ${Date.now()}`;
        const date = new Date(Date.now() + 30 * 24 * 3600 * 1000).toISOString().slice(0, 10);

        await page.goto('/account/events/create');
        await expect(page.getByRole('heading', { name: 'Share an event' })).toBeVisible();
        await expectNoSeriousA11yViolations(page);

        await page.getByRole('textbox', { name: 'Title' }).fill(title);
        await page.getByRole('textbox', { name: 'Date', exact: true }).fill(date);
        await page.getByRole('textbox', { name: 'Start time' }).fill('18:00');
        await page.getByRole('textbox', { name: 'Venue' }).fill('E2E Henderson Beach');
        await page.getByRole('button', { name: 'Town' }).click();
        await page.getByRole('combobox', { name: /Town.*Search/ }).fill('Destin');
        await page.getByRole('option', { name: 'Destin', exact: true }).click();
        await page.getByRole('textbox', { name: 'Description' }).fill('Bring gloves.');
        await page.getByRole('button', { name: 'Create', exact: true }).click();

        await expect(page.getByText('Thanks! The editor will review your event soon.')).toBeVisible();
        const row = page.getByRole('row', { name: new RegExp(title) });
        await expect(row.getByText('Waiting for review')).toBeVisible();
        await expectNoSeriousA11yViolations(page);
    });

    test('the member shares a photo of Navarre Beach', async ({ page }) => {
        await page.goto('/beaches/navarre-beach');
        await Promise.all([page.waitForURL(/\/account\/photos\/upload\?place=beach/), page.getByRole('link', { name: 'Share your photos of Navarre Beach' }).click()]);

        await expect(page.getByRole('heading', { name: 'Share photos' })).toBeVisible();
        // FilePond replaces the plain input once it has loaded; give the file to its own input.
        const input = page.locator('input.filepond--browser');
        await expect(input).toBeAttached();
        await input.setInputFiles(resolve('tests/Browser/support/photo.png'));
        await expect(page.locator('.filepond--file-status-main', { hasText: 'Upload complete' })).toBeVisible({ timeout: 15000 });
        await page.getByLabel('Caption (optional)').fill('E2E pier at noon');
        await page.getByLabel('These photos are mine').check();
        await expectNoSeriousA11yViolations(page);
        await page.getByRole('button', { name: 'Send photos' }).click();

        await expect(page.getByText('Thanks! Your photos will appear once they\'re reviewed.')).toBeVisible();
    });

    test('the member claims the fishing museum and sees the request waiting', async ({ page }, testInfo) => {
        // One project claims the seeded museum; a second claim by the same member is refused.
        test.skip(testInfo.project.name !== 'desktop', 'desktop only');

        await page.goto('/places/e2e-fishing-museum-destin');
        await Promise.all([page.waitForURL('**/account/places/claim/e2e-fishing-museum-destin'), page.getByRole('link', { name: 'Claim this page' }).click()]);

        await expect(page.getByRole('heading', { name: 'Manage E2E Fishing Museum' })).toBeVisible();
        await expectNoSeriousA11yViolations(page);
        await page.getByRole('textbox', { name: 'Your role at the business' }).fill('Curator');
        await page.getByRole('textbox', { name: 'A business phone or email we can check' }).fill('(850) 555-0103');
        await Promise.all([page.waitForURL('**/account/places'), page.getByRole('button', { name: 'Send my request' }).click()]);

        const requests = page.getByRole('region', { name: 'Your requests' });
        await expect(requests.getByRole('listitem').filter({ hasText: 'E2E Fishing Museum' })).toContainText('Waiting for review');
        await expectNoSeriousA11yViolations(page);
    });
});

test('signing up asks for a display name', async ({ page }) => {
    await page.goto('/account/register');

    await expect(page.getByLabel('Display name')).toBeVisible();
    await expectNoSeriousA11yViolations(page);
});
