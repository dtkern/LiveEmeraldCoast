import { defineConfig, devices } from '@playwright/test';

/**
 * Runs inside the `playwright` Compose service (profile `e2e`) against the
 * nginx `webserver`. Seed first: `docker compose exec app php artisan lec:browser:seed`.
 */
export default defineConfig({
    testDir: './tests/Browser',
    outputDir: './test-results',
    fullyParallel: true,
    forbidOnly: !!process.env.CI,
    retries: 0,
    reporter: [['list'], ['html', { open: 'never', outputFolder: 'playwright-report' }]],
    use: {
        baseURL: process.env.PLAYWRIGHT_BASE_URL ?? 'http://webserver',
        trace: 'retain-on-failure',
    },
    projects: [
        // Signs the owner in once per run (the login allows five tries a minute).
        {
            name: 'setup',
            testMatch: /auth\.setup\.ts/,
            use: { ...devices['Desktop Chrome'] },
        },
        {
            name: 'mobile',
            use: { ...devices['Desktop Chrome'], viewport: { width: 390, height: 844 } },
            dependencies: ['setup'],
        },
        {
            name: 'desktop',
            use: { ...devices['Desktop Chrome'], viewport: { width: 1366, height: 900 } },
            dependencies: ['setup'],
        },
    ],
});
