import { expect, test } from './support/test';
import { collectConsoleErrors, expectNoSeriousA11yViolations } from './support/axe';

test('Eat shows the area chips, the seeded restaurant and the OpenStreetMap credit', async ({ page }) => {
    const errors = collectConsoleErrors(page);
    await page.goto('/eat?area=destin');

    const areas = page.getByRole('navigation', { name: 'Areas' });
    await expect(areas.getByRole('link', { name: 'All areas' })).toBeVisible();
    await expect(areas.getByRole('link', { name: 'Miramar Beach / Destin' })).toHaveAttribute('aria-current', 'page');
    await expect(page.getByRole('navigation', { name: 'Kinds' }).getByRole('link', { name: 'Restaurants' })).toBeVisible();
    await expect(page.getByRole('link', { name: 'E2E Harbor Grill' })).toBeVisible();
    await expect(page.getByRole('link', { name: '© OpenStreetMap contributors' })).toBeVisible();
    await expectNoSeriousA11yViolations(page);
    expect(errors).toEqual([]);
});

test('a place page shows its map, the report form and structured data', async ({ page }) => {
    const errors = collectConsoleErrors(page);
    await page.goto('/eat?area=destin');
    await Promise.all([page.waitForURL('**/places/e2e-harbor-grill-destin'), page.getByRole('link', { name: 'E2E Harbor Grill' }).click()]);

    await expect(page.getByRole('heading', { level: 1, name: 'E2E Harbor Grill' })).toBeVisible();
    await expect(page.getByText('Hours: Mo-Su 11:00-21:00')).toBeVisible();
    await expect(page.getByRole('region', { name: 'Map of E2E Harbor Grill' })).toBeVisible();
    await expect(page.getByText('Report a problem', { exact: true })).toBeVisible();

    const blocks = await page.locator('script[type="application/ld+json"]').allTextContents();
    const types = blocks.flatMap((block) => [JSON.parse(block)['@type']].flat());
    expect(types).toContain('Restaurant');
    expect(types).toContain('BreadcrumbList');
    await expectNoSeriousA11yViolations(page);
    expect(errors).toEqual([]);
});

test('a single-pin map draws its pin and no cluster', async ({ page }) => {
    await page.goto('/places/e2e-harbor-grill-destin');
    const map = page.getByRole('region', { name: 'Map of E2E Harbor Grill' });
    await expect(map.locator('.lec-marker')).toHaveCount(1);
    await expect(map.locator('.lec-cluster')).toHaveCount(0);
    await expect(map.locator('.lec-marker')).toHaveCSS('margin-left', '-12px');
});

test('a visitor reports wrong hours and is thanked', async ({ page }) => {
    await page.goto('/places/e2e-harbor-grill-destin');

    await page.getByText('Report a problem', { exact: true }).click();
    await page.getByRole('radio', { name: 'The hours are wrong' }).check();
    await page.getByRole('textbox', { name: /Anything we should know/ }).fill('Closed on Mondays now.');
    await Promise.all([page.waitForURL('**/places/e2e-harbor-grill-destin#report'), page.getByRole('button', { name: 'Send report' }).click()]);

    await expect(page.getByText("Thanks! We'll take a look.")).toBeVisible();
    await expectNoSeriousA11yViolations(page);
});

test('Stay lists the hotel and its page offers Booking.com with the affiliate note', async ({ page }) => {
    const errors = collectConsoleErrors(page);
    await page.goto('/stay?area=destin');
    await Promise.all([page.waitForURL('**/places/e2e-gulf-hotel-destin'), page.getByRole('link', { name: 'E2E Gulf Hotel' }).click()]);

    const booking = page.getByRole('link', { name: 'Check rates on Booking.com' });
    await expect(booking).toBeVisible();
    await expect(booking).toHaveAttribute('rel', /sponsored/);
    await expect(booking).toHaveAttribute('href', 'https://www.booking.com/searchresults.html?ss=E2E%20Gulf%20Hotel%2C%20Destin%2C%20FL&aid=e2e');
    await expect(page.getByText('We may earn a commission when you book through these links.')).toBeVisible();
    await expectNoSeriousA11yViolations(page);
    expect(errors).toEqual([]);
});
