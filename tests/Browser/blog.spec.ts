import { expect, test } from './support/test';
import { expectNoSeriousA11yViolations } from './support/axe';

test('the blog lists the seeded post and its page shows the cover', async ({ page }) => {
    await page.goto('/blog');

    await expect(page.getByRole('heading', { level: 1, name: 'Blog' })).toBeVisible();
    await expectNoSeriousA11yViolations(page);

    await page.getByRole('link', { name: 'E2E post: ten quiet beaches' }).click();

    await expect(page.getByRole('heading', { level: 1, name: 'E2E post: ten quiet beaches' })).toBeVisible();
    const cover = page.getByRole('img', { name: 'E2E landscape over the Gulf' });
    await expect(cover).toBeVisible();

    await expect(cover).toHaveAttribute('src', /\/storage\/media\/.+\.webp$/);
    await expect.poll(() => cover.evaluate((image: HTMLImageElement) => image.complete && image.naturalWidth)).toBeGreaterThan(0);

    await expectNoSeriousA11yViolations(page);
});
