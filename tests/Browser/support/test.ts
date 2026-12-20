import { test as base } from '@playwright/test';

export { expect } from '@playwright/test';

/**
 * Media URLs carry APP_URL's host (http://localhost:8110 in development),
 * which the browser container can't reach: every request to it goes to the
 * webserver the suite tests instead.
 */
const appUrl = (process.env.PLAYWRIGHT_APP_URL ?? 'http://localhost:8110').replace(/\/$/, '');

export const test = base.extend({
    page: async ({ page, baseURL }, use) => {
        await page.route(`${appUrl}/**`, (route) => route.continue({ url: route.request().url().replace(appUrl, (baseURL ?? '').replace(/\/$/, '')) }));
        await use(page);
    },
});
