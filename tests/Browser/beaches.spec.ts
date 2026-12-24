import type { Locator, Page } from '@playwright/test';
import { expect, test } from './support/test';
import { collectConsoleErrors, expectNoSeriousA11yViolations } from './support/axe';

/** Every tap target on the maps: single pins and numbered clusters. */
const TARGETS = '.lec-marker, .lec-cluster';

/** The counts on the visible clusters, as numbers. */
async function clusterCounts(scope: Page | Locator): Promise<number[]> {
    return (await scope.locator('.lec-cluster').allTextContents()).map((text) => Number.parseInt(text, 10));
}

/** The cluster holding the most markers, and that count. */
async function largestCluster(page: Page): Promise<{ cluster: Locator; count: number }> {
    const counts = await clusterCounts(page);
    const count = Math.max(...counts);

    return { cluster: page.locator('.lec-cluster').nth(counts.indexOf(count)), count };
}

/** A tapped cluster of `count` split: several targets show, none holding them all. */
async function expectSplit(page: Page, count: number): Promise<void> {
    expect(await page.locator(TARGETS).count()).toBeGreaterThanOrEqual(2);
    expect(Math.max(0, ...await clusterCounts(page))).toBeLessThan(count);
}

/** The first `selector` inside the map's visible box, or null (the plugin also draws targets just past its edge). */
async function inView(page: Page, map: Locator, selector: string): Promise<Locator | null> {
    const box = await map.boundingBox();
    const targets = page.locator(selector);
    for (let i = 0; i < await targets.count(); i++) {
        const target = await targets.nth(i).boundingBox();
        if (box && target && target.x >= box.x && target.y >= box.y && target.x + target.width <= box.x + box.width && target.y + target.height <= box.y + box.height) {
            return targets.nth(i);
        }
    }

    return null;
}

/** No two map targets overlap, so each keeps its 24 px. */
async function expectNoOverlap(page: Page, label: string): Promise<void> {
    const targets = page.locator(TARGETS);
    const boxes = (await Promise.all((await targets.all()).map((target) => target.boundingBox()))).filter((box) => box !== null);
    for (let i = 0; i < boxes.length; i++) {
        for (let j = i + 1; j < boxes.length; j++) {
            const a = boxes[i];
            const b = boxes[j];
            const overlap = a.x < b.x + b.width - 0.5 && b.x < a.x + a.width - 0.5 && a.y < b.y + b.height - 0.5 && b.y < a.y + a.height - 0.5;
            expect(overlap, `${label}: targets ${i} and ${j} overlap`).toBe(false);
        }
    }
}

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
    const markers = map.locator('.lec-marker');
    await expect(map.locator(TARGETS).first()).toBeVisible();
    await page.waitForTimeout(400);
    const cardCount = await cards.count();
    expect(cardCount).toBeGreaterThanOrEqual(6);
    const clustered = (await clusterCounts(map)).reduce((sum, count) => sum + count, 0);
    expect(await markers.count() + clustered).toBe(cardCount);
    await expect(page.getByRole('link', { name: 'Directions to E2E Navarre Pier access' })).toBeVisible();

    if (await markers.count() === 0) {
        await map.locator('.lec-cluster').first().click();
        await expect(markers.first()).toBeVisible();
        await page.waitForTimeout(600);
    }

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
    const targets = page.locator(TARGETS);
    await expect(targets.first()).toBeVisible();

    for (const target of await targets.all()) {
        const box = await target.boundingBox();
        expect(box?.width ?? 0).toBeGreaterThanOrEqual(24);
        expect(box?.height ?? 0).toBeGreaterThanOrEqual(24);
    }
});

test('map markers never overlap, so each keeps its 24 px target', async ({ page }) => {
    for (const path of ['/', '/beaches', '/beaches/navarre-beach']) {
        await page.goto(path);
        await expect(page.locator(TARGETS).first()).toBeVisible();
        await page.waitForTimeout(400);
        await expectNoOverlap(page, path);
    }
});

test('every pin sits on its own spot', async ({ page }) => {
    let pins = 0;

    for (const path of ['/', '/beaches', '/beaches/navarre-beach']) {
        await page.goto(path);
        await expect(page.locator(TARGETS).first()).toBeVisible();
        await page.waitForTimeout(400);

        const margins = await page.locator('.lec-marker').evaluateAll((elements) => elements.map((element) => [element.style.marginLeft, element.style.marginTop]));
        pins += margins.length;
        for (const margin of margins) {
            expect(margin, path).toEqual(['-12px', '-12px']);
        }
    }

    expect(pins).toBeGreaterThan(0);
});

test('a cluster shows how many it holds and zooms in when tapped', async ({ page }) => {
    await page.goto('/beaches');
    await expect(page.locator('.lec-cluster').first()).toBeVisible();
    await page.waitForTimeout(400);

    const { cluster, count } = await largestCluster(page);
    expect(count).toBeGreaterThanOrEqual(2);
    await expect(cluster).toHaveAttribute('aria-label', `${count} beaches here. Zoom in.`);
    await expect(cluster).toHaveAttribute('title', `${count} beaches here. Zoom in.`);

    await cluster.click();
    await page.waitForTimeout(600);
    await expectSplit(page, count);

    const map = page.getByRole('region', { name: 'Map of Emerald Coast beaches' });
    for (let step = 0; step < 10 && await inView(page, map, '.lec-marker') === null; step++) {
        await (await inView(page, map, '.lec-cluster'))?.click();
        await page.waitForTimeout(600);
    }

    const marker = await inView(page, map, '.lec-marker');
    expect(marker, 'a pin inside the map').not.toBeNull();
    await marker!.click();
    await expect(page.locator('.leaflet-popup').getByRole('link').first()).toBeVisible();
});

test('a cluster\'s count sits in the middle of its circle', async ({ page }) => {
    await page.goto('/beaches');
    const cluster = page.locator('.lec-cluster').first();
    await expect(cluster).toBeVisible();
    await page.waitForTimeout(400);

    const offset = await cluster.evaluate((element) => {
        const range = document.createRange();
        range.selectNodeContents(element);
        const text = range.getBoundingClientRect();
        const box = element.getBoundingClientRect();

        return { x: text.left + text.width / 2 - (box.left + box.width / 2), y: text.top + text.height / 2 - (box.top + box.height / 2) };
    });
    expect(Math.abs(offset.x)).toBeLessThan(1.5);
    expect(Math.abs(offset.y)).toBeLessThan(1.5);
});

test('a cluster opens from the keyboard', async ({ page }) => {
    await page.goto('/beaches');
    await expect(page.locator('.lec-cluster').first()).toBeVisible();
    await page.waitForTimeout(400);

    const { cluster, count } = await largestCluster(page);
    await cluster.focus();
    await page.keyboard.press('Enter');
    await page.waitForTimeout(600);
    await expectSplit(page, count);
});

test('zooming in and back out keeps every target clear', async ({ page }) => {
    await page.goto('/beaches');
    await expect(page.locator('.lec-cluster').first()).toBeVisible();
    await page.waitForTimeout(400);

    const { cluster, count } = await largestCluster(page);
    await cluster.click();
    await page.waitForTimeout(600);
    await expectSplit(page, count);

    for (let step = 0; step < 10 && Math.max(0, ...await clusterCounts(page)) < count; step++) {
        await page.locator('.leaflet-control-zoom-out').click();
        await page.waitForTimeout(600);
    }

    expect(Math.max(0, ...await clusterCounts(page))).toBeGreaterThanOrEqual(count);
    await expectNoOverlap(page, 'after zoom out');
});

/** Taps the largest cluster on /beaches and reports which animations ran: the clusters' split, the map's zoom. */
async function animationsOnTap(page: Page): Promise<{ cluster: boolean; zoom: boolean }> {
    await page.goto('/beaches');
    await expect(page.locator('.lec-cluster').first()).toBeVisible();
    await page.waitForTimeout(400);

    await page.locator('[data-map]').evaluate((element) => {
        const seen = { cluster: false, zoom: false };
        (window as unknown as { seen: typeof seen }).seen = seen;
        const look = () => {
            seen.cluster ||= element.querySelector('.leaflet-cluster-anim') !== null;
            seen.zoom ||= element.querySelector('.leaflet-zoom-anim') !== null;
        };
        new MutationObserver(look).observe(element, { attributes: true, attributeFilter: ['class'], subtree: true });
    });

    await (await largestCluster(page)).cluster.click();
    await page.waitForTimeout(1200);

    return page.evaluate(() => (window as unknown as { seen: { cluster: boolean; zoom: boolean } }).seen);
}

test('clusters and the map zoom don\'t animate when motion is reduced', async ({ page }) => {
    await page.emulateMedia({ reducedMotion: 'reduce' });

    expect(await animationsOnTap(page)).toEqual({ cluster: false, zoom: false });
});

test('clusters and the map zoom animate otherwise', async ({ page }) => {
    await page.emulateMedia({ reducedMotion: 'no-preference' });

    expect(await animationsOnTap(page)).toEqual({ cluster: true, zoom: true });
});
