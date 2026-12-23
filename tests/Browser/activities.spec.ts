import { expect, test } from './support/test';
import { collectConsoleErrors, expectNoSeriousA11yViolations } from './support/axe';

test('Things to do shows the tours, the attractions and the category chips', async ({ page }) => {
    const errors = collectConsoleErrors(page);
    await page.goto('/things-to-do?area=destin');

    await expect(page.getByRole('navigation', { name: 'Kinds' }).getByRole('link', { name: 'Dolphin cruises' })).toBeVisible();
    await expect(page.getByRole('heading', { level: 2, name: 'Tours and activities' })).toBeVisible();
    await expect(page.getByRole('link', { name: 'E2E Sunset Dolphin Cruise' })).toBeVisible();
    await expect(page.getByRole('link', { name: 'E2E Deep Sea Fishing' })).toBeVisible();
    await expect(page.getByRole('heading', { level: 2, name: 'Attractions and places to go' })).toBeVisible();
    await expect(page.getByRole('link', { name: 'E2E Fishing Museum' })).toBeVisible();
    await expectNoSeriousA11yViolations(page);
    expect(errors).toEqual([]);
});

test('an activity page books on Viator through a sponsored link', async ({ page }) => {
    const errors = collectConsoleErrors(page);
    await page.goto('/things-to-do?area=destin');
    await Promise.all([page.waitForURL('**/things-to-do/e2e-sunset-dolphin-cruise'), page.getByRole('link', { name: 'E2E Sunset Dolphin Cruise' }).first().click()]);

    await expect(page.getByRole('heading', { level: 1, name: 'E2E Sunset Dolphin Cruise' })).toBeVisible();
    const book = page.getByRole('link', { name: 'Book on Viator' });
    await expect(book).toBeVisible();
    await expect(book).toHaveAttribute('rel', /sponsored/);
    await expect(page.getByText('We may earn a commission when you book through these links.')).toBeVisible();
    await expectNoSeriousA11yViolations(page);
    expect(errors).toEqual([]);
});

test('Things to do is in the menu on desktop and Do in the tabs on mobile', async ({ page }, testInfo) => {
    await page.goto('/');

    if (testInfo.project.name === 'mobile') {
        const tabs = page.getByRole('navigation', { name: 'Tabs' });
        await Promise.all([page.waitForURL('**/things-to-do'), tabs.getByRole('link', { name: 'Do', exact: true }).click()]);
    } else {
        const menu = page.getByRole('navigation', { name: 'Main', exact: true });
        await Promise.all([page.waitForURL('**/things-to-do'), menu.getByRole('link', { name: 'Things to do' }).click()]);
    }
    await expect(page.getByRole('heading', { level: 2, name: 'Tours and activities' })).toBeVisible();
});

test('the fishing chip shows its sponsor, labeled', async ({ page }) => {
    const errors = collectConsoleErrors(page);
    await page.goto('/things-to-do?area=destin&category=fishing');

    await expect(page.getByText('Sponsored', { exact: true })).toBeVisible();
    await expect(page.getByRole('link', { name: /E2E fishing sponsor/ })).toHaveAttribute('rel', /sponsored/);
    await expectNoSeriousA11yViolations(page);

    await page.goto('/things-to-do?area=destin');
    await expect(page.getByText('E2E fishing sponsor')).toHaveCount(0);
    expect(errors).toEqual([]);
});
