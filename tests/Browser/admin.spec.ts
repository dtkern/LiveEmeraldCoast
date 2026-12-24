import { expect, test } from './support/test';
import { expectNoSeriousA11yViolations, OWNER, OWNER_SESSION } from './support/axe';

test('the owner renames a page, publishes it and sees it on the site', async ({ page }, testInfo) => {
    // One project edits the shared page; two at once would race.
    test.skip(testInfo.project.name !== 'desktop', 'desktop only');

    const title = `E2E admin page ${Date.now()}`;

    await page.goto('/admin/login');
    await page.getByLabel('Email address').fill(OWNER.email);
    await page.getByRole('textbox', { name: 'Password' }).fill(OWNER.password);
    await page.getByRole('button', { name: 'Sign in' }).click();
    await expect(page.getByRole('heading', { name: 'Dashboard' })).toBeVisible();

    await page.goto('/admin/pages');
    await page.getByRole('link', { name: 'E2E admin page' }).first().click();
    await page.getByLabel('Title*').fill(title);

    const publish = page.getByRole('button', { name: 'Publish', exact: true });
    if (await publish.isVisible()) {
        await publish.click();
        await expect(page.getByText('Published.')).toBeVisible();
    } else {
        await page.getByRole('button', { name: 'Save changes' }).click();
        await expect(page.getByText('Saved')).toBeVisible();
    }

    await page.goto('/e2e-admin-page');
    await expect(page.getByRole('heading', { level: 1 })).toContainText('E2E admin page');
    await expect(page).toHaveTitle(new RegExp(title));
    await expectNoSeriousA11yViolations(page);
});


test.describe('signed in as the owner', () => {
    test.use({ storageState: OWNER_SESSION });

    test('the owner finds the own ads under Ads', async ({ page }) => {
        await page.goto('/admin');
        const expand = page.getByRole('button', { name: 'Expand sidebar' });
        if (await expand.isVisible()) {
            await expand.click();
        }
        await page.getByRole('navigation').getByRole('link', { name: 'Own ads' }).click();

        await expect(page.getByRole('heading', { level: 1, name: 'Own ads' })).toBeVisible();
        await expect(page.getByRole('cell', { name: 'E2E home feature' }).first()).toBeVisible();
        await expectNoSeriousA11yViolations(page);
    });

    test('the owner sees the data feeds', async ({ page }) => {
        await page.goto('/admin/data-feeds');
        await expect(page.getByText('Beach accesses (Florida DEP)')).toBeVisible();
        await expectNoSeriousA11yViolations(page);
    });

    test('the owner edits a beach\'s radius and its access points stay listed', async ({ page }, testInfo) => {
        // One project edits the shared beach; two at once would race.
        test.skip(testInfo.project.name !== 'desktop', 'desktop only');

        await page.goto('/admin/beaches');
        await page.getByPlaceholder('Search').fill('Navarre Beach');
        await page.getByRole('cell', { name: 'Navarre Beach', exact: true }).first().getByText('Navarre Beach', { exact: true }).click();
        await page.waitForURL(/\/admin\/beaches\/\d+\/edit/);

        // The seed's radius: saving it again keeps every run's assignments the same.
        await page.getByLabel('Radius (miles)').fill('2.5');
        await page.getByRole('button', { name: 'Save changes' }).click();
        await expect(page.getByText('Saved')).toBeVisible();

        await expect(page.getByText('E2E Navarre Pier access')).toBeVisible();
        await expectNoSeriousA11yViolations(page);
    });

    test('the owner approves a member\'s event and it goes live', async ({ page }, testInfo) => {
        // One project approves the seeded event; two at once would race.
        test.skip(testInfo.project.name !== 'desktop', 'desktop only');

        await page.goto('/admin/events?tab=review');
        const row = page.getByRole('row', { name: /E2E Pending Cleanup/ });
        await expect(row).toBeVisible();
        await expectNoSeriousA11yViolations(page);
        await row.getByRole('button', { name: 'Approve', exact: true }).click();
        await expect(page.getByText('Approved. The member hears that it is live.')).toBeVisible();

        await page.goto('/admin/events?tab=upcoming');
        await page.getByRole('searchbox', { name: 'Search', exact: true }).fill('E2E Pending Cleanup');
        await page.getByRole('link', { name: 'E2E Pending Cleanup' }).first().click();
        const href = await page.getByRole('link', { name: 'View on site' }).getAttribute('href');
        expect(href).toMatch(/\/events\/e2e-pending-cleanup-/);

        await page.goto(new URL(href ?? '', 'http://webserver').pathname);
        await expect(page.getByRole('heading', { level: 1, name: 'E2E Pending Cleanup' })).toBeVisible();
    });

    test('the owner approves the member\'s claim on the Gulf Hotel', async ({ page }, testInfo) => {
        // One project approves the seeded claim; two at once would race.
        test.skip(testInfo.project.name !== 'desktop', 'desktop only');

        await page.goto('/admin/place-claims');
        const row = page.getByRole('row', { name: /E2E Gulf Hotel/ });
        await expect(row).toBeVisible();
        await expectNoSeriousA11yViolations(page);
        await row.getByRole('button', { name: 'Approve', exact: true }).click();
        await page.getByRole('alertdialog', { name: 'Approve' }).getByRole('button', { name: 'Confirm' }).click();
        await expect(page.getByText('Approved. The member has been told.')).toBeVisible();
    });

    test('the owner opens Places and Reports', async ({ page }) => {
        await page.goto('/admin/places');
        await expect(page.getByRole('heading', { name: 'Places', exact: true })).toBeVisible();
        await expectNoSeriousA11yViolations(page);

        await page.goto('/admin/place-reports');
        await expect(page.getByRole('heading', { name: 'Reports', exact: true })).toBeVisible();
        await expectNoSeriousA11yViolations(page);
    });

    test('the owner opens the coming issue and sees its preview', async ({ page }) => {
        await page.goto('/admin');
        const expand = page.getByRole('button', { name: 'Expand sidebar' });
        if (await expand.isVisible()) {
            await expand.click();
        }
        await page.getByRole('navigation').getByRole('link', { name: 'Issues' }).click();
        await expect(page.getByRole('heading', { level: 1, name: 'Issues' })).toBeVisible();
        await expectNoSeriousA11yViolations(page);

        // Upcoming issues come first, soonest first: the seeded one leads.
        await page.getByRole('link', { name: 'Open' }).first().click();
        await page.waitForURL(/\/admin\/newsletter-issues\/\d+\/edit/);

        const preview = page.frameLocator('iframe[title="Preview of the issue"]');
        await expect(preview.getByText('From the editor')).toBeVisible();
        await expect(preview.getByText('E2E note: the bridge is open again')).toBeVisible();
    });

    test('the owner sees the approved Navarre Beach photo', async ({ page }) => {
        await page.goto('/admin/gallery-photos?tab=approved');
        await expect(page.getByRole('link', { name: 'Navarre Beach' }).first()).toBeVisible();
        await expectNoSeriousA11yViolations(page);
    });
});
