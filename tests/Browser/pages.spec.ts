import { expect, test } from './support/test';
import { collectConsoleErrors, expectNoSeriousA11yViolations } from './support/axe';

test('the home page shows every section type without console errors', async ({ page }) => {
    const errors = collectConsoleErrors(page);
    await page.goto('/');

    await expect(page.getByRole('heading', { level: 1, name: 'E2E home: full_bleed' })).toBeVisible();
    await expect(page.getByRole('heading', { name: 'E2E home: split' })).toBeVisible();
    await expect(page.getByRole('heading', { name: 'Before you go' }).first()).toBeVisible();
    await expect(page.getByText('Sunrise on the Gulf').first()).toBeVisible();
    await expect(page.getByRole('heading', { name: 'Good to know' })).toBeVisible();
    await expect(page.getByRole('heading', { name: 'Get the weekend in your inbox' }).first()).toBeVisible();
    await expect(page.getByRole('heading', { name: 'Plan your day' }).first()).toBeVisible();
    await expect(page.getByRole('heading', { name: /Towns in the .* area/ })).toBeVisible();
    await expect(page.getByRole('heading', { name: /Nearby in the .* area/ })).toBeVisible();

    expect(errors).toEqual([]);
    await expectNoSeriousA11yViolations(page);
});

test('an owner page renders', async ({ page }) => {
    await page.goto('/e2e-page');

    await expect(page.getByRole('heading', { level: 1, name: 'E2E page' })).toBeVisible();
    await expect(page.getByText('A page the browser suite reads.')).toBeVisible();
    await expectNoSeriousA11yViolations(page);
});

test('a town page shows the owner intro', async ({ page }) => {
    await page.goto('/towns/destin');

    await expect(page.getByRole('heading', { level: 1, name: 'Destin' })).toBeVisible();
    await expect(page.getByText('E2E intro for Destin')).toBeVisible();
    await expectNoSeriousA11yViolations(page);
});

test('an unknown address shows the 404 page', async ({ page }) => {
    const response = await page.goto('/does-not-exist');

    expect(response?.status()).toBe(404);
    await expect(page.getByRole('heading', { level: 1, name: 'Page not found' })).toBeVisible();
    await expectNoSeriousA11yViolations(page);
});
