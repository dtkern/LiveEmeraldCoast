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
