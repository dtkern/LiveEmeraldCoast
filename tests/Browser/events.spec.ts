import { expect, test } from './support/test';
import { collectConsoleErrors, expectNoSeriousA11yViolations } from './support/axe';

const DAY = /^(Monday|Tuesday|Wednesday|Thursday|Friday|Saturday|Sunday), /;

test('the events list shows the area chips and the events by day', async ({ page }) => {
    const errors = collectConsoleErrors(page);
    await page.goto('/events?area=destin');

    await expect(page.getByRole('heading', { level: 1, name: 'Events in Miramar Beach / Destin' })).toBeVisible();
    const chips = page.getByRole('navigation', { name: 'Areas' });
    await expect(chips.getByRole('link', { name: 'All areas' })).toBeVisible();
    await expect(chips.getByRole('link', { name: 'Miramar Beach / Destin' })).toHaveAttribute('aria-current', 'page');
    await expect(page.getByRole('heading', { level: 2, name: DAY }).first()).toBeVisible();
    await expect(page.getByRole('link', { name: 'E2E Boat Parade' })).toBeVisible();
    await expect(page.getByRole('link', { name: 'E2E Winter Market' })).toBeVisible();
    await expect(page.getByRole('link', { name: 'E2E Wednesday Trivia' })).toBeVisible();
    await expectNoSeriousA11yViolations(page);
    expect(errors).toEqual([]);
});

test('an event page shows its time, venue, map and structured data', async ({ page }) => {
    const errors = collectConsoleErrors(page);
    await page.goto('/events?area=destin');
    await Promise.all([page.waitForURL(/\/events\/e2e-boat-parade/), page.getByRole('link', { name: 'E2E Boat Parade' }).click()]);

    await expect(page.getByRole('heading', { level: 1, name: 'E2E Boat Parade' })).toBeVisible();
    await expect(page.getByText(/· \d{1,2}:\d{2} (AM|PM) – \d{1,2}:\d{2} (AM|PM)/).first()).toBeVisible();
    await expect(page.getByText('E2E Harborwalk Village').first()).toBeVisible();
    await expect(page.getByRole('region', { name: 'Map of E2E Harborwalk Village' })).toBeVisible();
    await expect(page.getByRole('link', { name: 'Event details' })).toHaveAttribute('href', 'https://example.com/e2e-boat-parade');

    const blocks = await page.locator('script[type="application/ld+json"]').allTextContents();
    const types = blocks.map((block) => JSON.parse(block)['@type']);
    expect(types).toContain('Event');
    expect(types).toContain('BreadcrumbList');
    await expectNoSeriousA11yViolations(page);
    expect(errors).toEqual([]);
});

test('this weekend in Destin lists both weekend events', async ({ page }) => {
    const errors = collectConsoleErrors(page);
    await page.goto('/towns/destin/this-weekend');

    await expect(page.getByRole('heading', { level: 1, name: 'This weekend in Destin' })).toBeVisible();
    await expect(page.getByRole('link', { name: 'E2E Boat Parade' })).toBeVisible();
    await expect(page.getByRole('link', { name: 'E2E Winter Market' })).toBeVisible();
    await expect(page.getByRole('link', { name: 'E2E Wednesday Trivia' })).toHaveCount(0);
    await expect(page.getByRole('link', { name: 'All upcoming events' })).toBeVisible();
    await expectNoSeriousA11yViolations(page);
    expect(errors).toEqual([]);
});

test('the Destin page shows this weekend and links the weekend page', async ({ page }) => {
    await page.goto('/towns/destin');

    await expect(page.getByRole('heading', { level: 2, name: 'This weekend' })).toBeVisible();
    await expect(page.getByRole('link', { name: 'E2E Boat Parade' })).toBeVisible();
    await Promise.all([page.waitForURL('**/towns/destin/this-weekend'), page.getByRole('link', { name: 'See this weekend in Destin' }).click()]);
    await expect(page.getByRole('heading', { level: 1, name: 'This weekend in Destin' })).toBeVisible();
    await expectNoSeriousA11yViolations(page);
});

test('"Events" is in the menu on desktop and in the tabs on mobile', async ({ page }, testInfo) => {
    await page.goto('/e2e-page');

    const nav = testInfo.project.name === 'mobile'
        ? page.getByRole('navigation', { name: 'Tabs' })
        : page.getByRole('navigation', { name: 'Main', exact: true });

    await Promise.all([page.waitForURL('**/events'), nav.getByRole('link', { name: 'Events' }).click()]);
    await expect(page.getByRole('heading', { level: 1, name: /^Events / })).toBeVisible();
});
