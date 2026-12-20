import { expect, test } from './support/test';
import { expectNoSeriousA11yViolations } from './support/axe';

test('the home page carries its SEO and share tags', async ({ page }) => {
    await page.goto('/');

    await expect(page).toHaveTitle(/LiveEmeraldCoast/);
    await expect(page.locator('meta[name="description"]')).toHaveAttribute('content', /.+/);
    await expect(page.locator('link[rel="canonical"]')).toHaveAttribute('href', /\/$/);
    for (const property of ['og:title', 'og:description', 'og:url', 'og:type', 'og:site_name']) {
        await expect(page.locator(`meta[property="${property}"]`)).toHaveAttribute('content', /.+/);
    }
    await expect(page.locator('meta[name="twitter:card"]')).toHaveAttribute('content', /summary/);

    const blocks = await page.locator('script[type="application/ld+json"]').allTextContents();
    expect(blocks.length).toBeGreaterThan(0);
    for (const block of blocks) {
        const data = JSON.parse(block);
        expect(data['@context']).toBe('https://schema.org');
        expect(data['@type']).toBeTruthy();
    }
    await expectNoSeriousA11yViolations(page);
});

test('the sitemap and robots answer', async ({ request }) => {
    const sitemap = await request.get('/sitemap.xml');
    expect(sitemap.status()).toBe(200);
    expect(sitemap.headers()['content-type']).toContain('application/xml');
    const xml = await sitemap.text();
    expect(xml).toContain('<urlset');
    expect(xml).toContain('/e2e-page</loc>');
    expect(xml).toContain('/blog/e2e-post</loc>');

    const robots = await request.get('/robots.txt');
    expect(robots.status()).toBe(200);
    const text = await robots.text();
    expect(text).toContain('User-agent: *');
    expect(text).toContain('Sitemap: ');
});
