import { readFileSync } from 'node:fs';
import { expect, test } from './support/test';
import { expectNoSeriousA11yViolations } from './support/axe';

test('the band above the footer signs a visitor up', async ({ page }, testInfo) => {
    await page.goto('/events');

    const band = page.getByRole('region', { name: 'The weekend, in your inbox' });
    await expect(band.getByText('Events, beach conditions and new places every Thursday.')).toBeVisible();
    await expectNoSeriousA11yViolations(page);

    await band.getByLabel('Email').fill(`e2e+${testInfo.project.name}${Date.now()}@example.test`);
    await band.getByLabel('Your area').selectOption({ label: 'Navarre' });
    await band.getByRole('button', { name: 'Sign me up' }).click();

    await expect(page).toHaveURL(/\/events#newsletter$/);
    await expect(page.getByRole('status')).toHaveText('Thanks! Check your inbox to confirm your subscription.');
    await expectNoSeriousA11yViolations(page);
});

test('the newsletter page offers the extra areas', async ({ page }) => {
    await page.goto('/newsletter');

    await expect(page.getByRole('heading', { level: 1, name: 'The weekend, in your inbox' })).toBeVisible();
    await expect(page.getByLabel('Your area')).toBeVisible();
    const extra = page.getByRole('group', { name: 'Also send me' });
    await expect(extra.getByRole('checkbox', { name: 'Pensacola' })).toBeVisible();
    await expect(extra.getByRole('checkbox')).toHaveCount(6);
    await expectNoSeriousA11yViolations(page);
});

test('a reader changes the extra areas from the link in an issue', async ({ page }) => {
    // Written by lec:browser:seed: the seeded reader's signed "change your areas" path.
    const path = readFileSync('/work/storage/app/e2e/newsletter-areas-path.txt', 'utf8').trim();
    await page.goto(path);

    await expect(page.getByRole('heading', { level: 1, name: 'Your newsletter areas' })).toBeVisible();
    await expect(page.getByText('e2e-reader@example.test')).toBeVisible();
    await expectNoSeriousA11yViolations(page);

    // Both widths save the same choice, so running side by side is harmless.
    const extra = page.getByRole('group', { name: 'Also send me' });
    await expect(extra.getByRole('checkbox', { name: 'Pensacola' })).toBeChecked();
    await extra.getByRole('checkbox', { name: 'Navarre' }).check();
    await page.getByRole('button', { name: 'Save my areas' }).click();

    await expect(page.getByRole('status')).toHaveText('Saved. Your next issue uses these areas.');
    await expect(page.getByRole('group', { name: 'Also send me' }).getByRole('checkbox', { name: 'Navarre' })).toBeChecked();
    await expectNoSeriousA11yViolations(page);
});
