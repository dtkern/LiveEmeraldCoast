import { expect, test } from './support/test';
import { expectNoSeriousA11yViolations } from './support/axe';

test('the header sits over the hero and the footer lists the six areas', async ({ page }) => {
    await page.goto('/');

    await expect(page.locator('header[data-header="over-hero"]')).toBeVisible();
    const footer = page.getByRole('contentinfo');
    for (const area of ['Panama City', 'Santa Rosa Beach', 'Miramar Beach / Destin', 'Fort Walton Beach', 'Navarre', 'Pensacola']) {
        await expect(footer.getByRole('heading', { name: area, exact: true })).toBeVisible();
    }
    await expectNoSeriousA11yViolations(page);
});

test('the town picker switches to Pensacola and the choice survives a reload', async ({ page }) => {
    await page.goto('/');

    await page.locator('[data-current-town] summary').click();
    await page.getByLabel('Your town').selectOption('pensacola');
    await Promise.all([page.waitForURL('**/'), page.getByRole('button', { name: 'Show this town' }).click()]);

    await expect(page.locator('[data-current-town]')).toHaveAttribute('data-current-town', 'pensacola');
    await page.reload();
    await expect(page.locator('[data-current-town]')).toHaveAttribute('data-current-town', 'pensacola');
    await expectNoSeriousA11yViolations(page);
});

test('mobile shows the bottom tabs and folds the menu; desktop the reverse', async ({ page }, testInfo) => {
    await page.goto('/e2e-page');
    const tabs = page.getByRole('navigation', { name: 'Tabs' });
    const mainMenu = page.getByRole('navigation', { name: 'Main', exact: true });

    if (testInfo.project.name === 'mobile') {
        await expect(tabs).toBeVisible();
        await expect(mainMenu).toBeHidden();
        await page.locator('[data-mobile-menu] summary').click();
        await expect(page.getByRole('navigation', { name: 'Main (mobile)' }).getByRole('link', { name: 'Blog' })).toBeVisible();
    } else {
        await expect(tabs).toBeHidden();
        await expect(mainMenu.getByRole('link', { name: 'Blog' })).toBeVisible();
    }
    await expectNoSeriousA11yViolations(page);
});

for (const path of ['/', '/beaches/navarre-beach', '/towns/destin', '/eat', '/things-to-do', '/places/e2e-gulf-hotel-destin']) {
    test(`${path} does not scroll sideways`, async ({ page }) => {
        await page.goto(path);

        const overflow = await page.evaluate(() => document.documentElement.scrollWidth - document.documentElement.clientWidth);
        expect(overflow).toBeLessThanOrEqual(0);
    });
}
