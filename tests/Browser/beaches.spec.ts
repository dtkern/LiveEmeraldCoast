import { expect, test } from './support/test';
import { collectConsoleErrors, expectNoSeriousA11yViolations } from './support/axe';

test('the beaches list shows every area\'s beaches on a map', async ({ page }) => {
    const errors = collectConsoleErrors(page);
    await page.goto('/beaches');

    await expect(page.getByRole('heading', { level: 1, name: 'Beaches' })).toBeVisible();
    await expect(page.getByRole('region', { name: 'Map of Emerald Coast beaches' })).toBeVisible();
    await expect(page.getByRole('link', { name: 'Navarre Beach', exact: true }).first()).toBeVisible();
    await expect(page.locator('.leaflet-marker-icon').first()).toBeVisible();
    await expectNoSeriousA11yViolations(page);
    expect(errors).toEqual([]);
});

test('a beach page shows its conditions, intro and access map with directions', async ({ page }) => {
    const errors = collectConsoleErrors(page);
    await page.goto('/beaches/navarre-beach');

    await expect(page.getByRole('heading', { level: 1 })).toContainText('E2E Navarre Beach: the quiet one');
    await expect(page.getByText('E2E intro for Navarre Beach')).toBeVisible();
    // The scheduler may refresh the seeded readings with live ones: any risk will do here (Pest pins the seed's).
    await expect(page.locator('[data-conditions-strip]').getByText(/Rip current: (Low|Moderate|High)/).first()).toBeVisible();
    await expect(page.getByText('Check the posted flag at the beach.')).toBeVisible();

    const map = page.getByRole('region', { name: 'Map of beach access at Navarre Beach' });
    await expect(map).toBeVisible();
    const cards = page.locator('[id^="beach-access-"] > li');
    const markers = map.locator('.leaflet-marker-icon');
    await expect(markers.first()).toBeVisible();
    const cardCount = await cards.count();
    expect(cardCount).toBeGreaterThanOrEqual(6);
    await expect(markers).toHaveCount(cardCount);
    await expect(page.getByRole('link', { name: 'Directions to E2E Navarre Pier access' })).toBeVisible();

    await markers.first().click();
    await expect(map.locator('.leaflet-popup').getByRole('link', { name: /^Directions to / })).toBeVisible();

    await expectNoSeriousA11yViolations(page);
    expect(errors).toEqual([]);
});

test('"Beaches" is in the menu on desktop and in the tabs on mobile', async ({ page }, testInfo) => {
    await page.goto('/e2e-page');

    const nav = testInfo.project.name === 'mobile'
        ? page.getByRole('navigation', { name: 'Tabs' })
        : page.getByRole('navigation', { name: 'Main', exact: true });

    await Promise.all([page.waitForURL('**/beaches'), nav.getByRole('link', { name: 'Beaches' }).click()]);
    await expect(page.getByRole('heading', { level: 1, name: 'Beaches' })).toBeVisible();
});
