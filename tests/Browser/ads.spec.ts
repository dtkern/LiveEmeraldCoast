import { expect, test } from './support/test';
import { expectNoSeriousA11yViolations } from './support/axe';

test('the home page shows the home feature as a sponsored card', async ({ page }) => {
    await page.goto('/');

    const card = page.getByRole('region', { name: 'Sponsored' });
    await expect(card.getByRole('heading', { name: 'E2E home feature' })).toBeVisible();
    await expect(card.getByText('Sponsored', { exact: true })).toBeVisible();
    await expect(card.getByRole('link', { name: 'Learn more' })).toHaveAttribute('rel', /sponsored/);
    await expectNoSeriousA11yViolations(page);
});

test('an area page shows the area sponsor near the top', async ({ page }) => {
    await page.goto('/areas/destin');

    const card = page.getByRole('region', { name: 'Sponsored' });
    await expect(card.getByRole('heading', { name: 'E2E area sponsor' })).toBeVisible();
    await expect(card.getByRole('link', { name: 'Learn more' })).toHaveAttribute('rel', /sponsored/);
    await expectNoSeriousA11yViolations(page);
});

test('the beach conditions carry the conditions sponsor line', async ({ page }) => {
    await page.goto('/beaches/navarre-beach');

    const conditions = page.locator('[data-beach-conditions]').first();
    await expect(conditions.getByRole('heading', { name: 'Conditions at Navarre Beach' })).toBeVisible();
    await expect(conditions.getByText('Sponsored', { exact: true })).toBeVisible();
    const link = conditions.getByRole('link', { name: 'E2E conditions sponsor — Learn more' });
    await expect(link).toBeVisible();
    await expect(link).toHaveAttribute('rel', /sponsored/);
    await expectNoSeriousA11yViolations(page);
});
