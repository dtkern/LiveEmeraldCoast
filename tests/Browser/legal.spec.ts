import { expect, test } from './support/test';
import { expectNoSeriousA11yViolations } from './support/axe';

for (const [link, title] of [
    ['Privacy', 'Privacy policy'],
    ['Terms', 'Terms of use'],
    ['Affiliate disclosure', 'Affiliate disclosure'],
] as const) {
    test(`the footer link "${link}" opens the ${title}`, async ({ page }) => {
        await page.goto('/');

        await page.getByRole('navigation', { name: 'About this site' }).getByRole('link', { name: link, exact: true }).click();

        await expect(page.getByRole('heading', { level: 1, name: title })).toBeVisible();
        await expectNoSeriousA11yViolations(page);
    });
}

test('the footer links the newsletter', async ({ page }) => {
    await page.goto('/');

    await page.getByRole('navigation', { name: 'About this site' }).getByRole('link', { name: 'Newsletter' }).click();

    await expect(page).toHaveURL(/\/newsletter$/);
});
