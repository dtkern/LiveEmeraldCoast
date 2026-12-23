import { expect, test } from './support/test';
import { collectConsoleErrors, expectNoSeriousA11yViolations } from './support/axe';

test('the beaches list shows every area\'s beaches on a map', async ({ page }) => {
    const errors = collectConsoleErrors(page);
    await page.goto('/beaches');

    await expect(page.getByRole('heading', { level: 1, name: 'Beaches' })).toBeVisible();
    await expect(page.getByRole('region', { name: 'Map of Emerald Coast beaches' })).toBeVisible();
    await expect(page.getByRole('link', { name: 'Navarre Beach', exact: true }).first()).toBeVisible();
    await expect(page.locator('.leaflet-marker-icon').first()).toBeVisible();
    await expectNoSeriousA11yViolations(page);
    expect(errors).toEqual([]);
});

test('a beach page shows its conditions, intro and access map with directions', async ({ page }) => {
    const errors = collectConsoleErrors(page);
    await page.goto('/beaches/navarre-beach');

    await expect(page.getByRole('heading', { level: 1 })).toContainText('E2E Navarre Beach: the quiet one');
    await expect(page.getByText('E2E intro for Navarre Beach')).toBeVisible();
    // The scheduler may refresh the seeded readings with live ones: any risk will do here (Pest pins the seed's).
    await expect(page.locator('[data-conditions-strip]').getByText(/Rip current: (Low|Moderate|High)/).first()).toBeVisible();
    await expect(page.getByText('Check the posted flag at the beach.')).toBeVisible();

    const map = page.getByRole('region', { name: 'Map of beach access at Navarre Beach' });
    await expect(map).toBeVisible();
    const cards = page.locator('[id^="beach-access-"] > li');
    const markers = map.locator('.leaflet-marker-icon');
    await expect(markers.first()).toBeVisible();
    const cardCount = await cards.count();
    expect(cardCount).toBeGreaterThanOrEqual(6);
    await expect(markers).toHaveCount(cardCount);
    await expect(page.getByRole('link', { name: 'Directions to E2E Navarre Pier access' })).toBeVisible();

    await markers.first().click();
    await expect(map.locator('.leaflet-popup').getByRole('link', { name: /^Directions to / })).toBeVisible();

    await expectNoSeriousA11yViolations(page);
    expect(errors).toEqual([]);
});

test('"Beaches" is in the menu on desktop and in the tabs on mobile', async ({ page }, testInfo) => {
    await page.goto('/e2e-page');

    const nav = testInfo.project.name === 'mobile'
        ? page.getByRole('navigation', { name: 'Tabs' })
        : page.getByRole('navigation', { name: 'Main', exact: true });

    await Promise.all([page.waitForURL('**/beaches'), nav.getByRole('link', { name: 'Beaches' }).click()]);
    await expect(page.getByRole('heading', { level: 1, name: 'Beaches' })).toBeVisible();
});

test('map markers are at least 24 px', async ({ page }) => {
    await page.goto('/beaches/navarre-beach');
    const markers = page.locator('.lec-marker');
    await expect(markers.first()).toBeVisible();

    for (const marker of await markers.all()) {
        const box = await marker.boundingBox();
        expect(box?.width ?? 0).toBeGreaterThanOrEqual(24);
        expect(box?.height ?? 0).toBeGreaterThanOrEqual(24);
    }
});

test('map markers never overlap, so each keeps its 24 px target', async ({ page }) => {
    for (const path of ['/', '/beaches', '/beaches/navarre-beach']) {
        await page.goto(path);
        const markers = page.locator('.lec-marker');
        await expect(markers.first()).toBeVisible();
        await page.waitForTimeout(400);

        const boxes = (await Promise.all((await markers.all()).map((marker) => marker.boundingBox()))).filter((box) => box !== null);
        for (let i = 0; i < boxes.length; i++) {
            for (let j = i + 1; j < boxes.length; j++) {
                const a = boxes[i];
                const b = boxes[j];
                const overlap = a.x < b.x + b.width - 0.5 && b.x < a.x + a.width - 0.5 && a.y < b.y + b.height - 0.5 && b.y < a.y + a.height - 0.5;
                expect(overlap, `${path}: markers ${i} and ${j} overlap`).toBe(false);
            }
        }
    }
});

test('a moved marker\'s popup points at the marker that was tapped', async ({ page }) => {
    await page.goto('/beaches');
    const markers = page.locator('.lec-marker');
    await expect(markers.first()).toBeVisible();
    await page.waitForTimeout(400);

    const shifts = await markers.evaluateAll((elements) => elements.map((element) => Math.hypot(parseInt(element.style.marginLeft, 10) + 12, parseInt(element.style.marginTop, 10) + 12)));
    const moved = shifts.indexOf(Math.max(...shifts));
    expect(shifts[moved]).toBeGreaterThan(10);

    await markers.nth(moved).click();
    const tip = page.locator('.leaflet-popup-tip-container');
    await expect(tip).toBeVisible();
    await page.waitForTimeout(400);

    const marker = await markers.nth(moved).boundingBox();
    const tipBox = await tip.boundingBox();
    expect(Math.abs(tipBox.x + tipBox.width / 2 - (marker.x + marker.width / 2))).toBeLessThan(3);
    expect(Math.abs(tipBox.y + tipBox.height - (marker.y + marker.height / 2))).toBeLessThan(15);
});
