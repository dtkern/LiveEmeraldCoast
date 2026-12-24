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

/** The map has stopped moving: no zoom or cluster animation left, and its targets hold still. */
async function settled(page: Page): Promise<void> {
    const snapshot = () => page.evaluate(() => {
        const moving = document.querySelector('.leaflet-cluster-anim, .leaflet-zoom-anim') !== null;
        const boxes = Array.from(document.querySelectorAll('.lec-marker, .lec-cluster'))
            .map((target) => { const box = target.getBoundingClientRect(); return `${Math.round(box.x)},${Math.round(box.y)}`; });

        return moving ? 'moving' : boxes.join('|');
    });
    let last = await snapshot();
    for (let i = 0; i < 40; i++) {
        await page.waitForTimeout(100);
        const now = await snapshot();
        if (now !== 'moving' && now === last) {
            return;
        }
        last = now;
    }
    throw new Error('the map did not settle');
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
    await settled(page);
    const cardCount = await cards.count();
    expect(cardCount).toBeGreaterThanOrEqual(6);
    const clustered = (await clusterCounts(map)).reduce((sum, count) => sum + count, 0);
    expect(await markers.count() + clustered).toBe(cardCount);
    await expect(page.getByRole('link', { name: 'Directions to E2E Navarre Pier access' })).toBeVisible();

    if (await markers.count() === 0) {
        await map.locator('.lec-cluster').first().click();
        await expect(markers.first()).toBeVisible();
        await settled(page);
    }

    const pin = await inView(page, map, '.lec-marker');
    expect(pin, 'a pin inside the map').not.toBeNull();
    await pin!.click();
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
        await settled(page);
        await expectNoOverlap(page, path);
    }
});

test('every pin sits on its own spot', async ({ page }) => {
    let pins = 0;

    for (const path of ['/', '/beaches', '/beaches/navarre-beach']) {
        await page.goto(path);
        await expect(page.locator(TARGETS).first()).toBeVisible();
        await settled(page);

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
    await settled(page);

    const { cluster, count } = await largestCluster(page);
    expect(count).toBeGreaterThanOrEqual(2);
    await expect(cluster).toHaveAttribute('aria-label', `${count} beaches here. Zoom in.`);
    await expect(cluster).toHaveAttribute('title', `${count} beaches here. Zoom in.`);

    await cluster.click();
    await settled(page);
    await expectSplit(page, count);

    const map = page.getByRole('region', { name: 'Map of Emerald Coast beaches' });
    for (let step = 0; step < 10 && await inView(page, map, '.lec-marker') === null; step++) {
        await (await inView(page, map, '.lec-cluster'))?.click();
        await settled(page);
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
    await settled(page);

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
    await settled(page);

    const { cluster, count } = await largestCluster(page);
    await cluster.focus();
    await page.keyboard.press('Enter');
    await settled(page);
    await expectSplit(page, count);
});

test('zooming in and back out keeps every target clear', async ({ page }) => {
    await page.goto('/beaches');
    await expect(page.locator('.lec-cluster').first()).toBeVisible();
    await settled(page);

    const { cluster, count } = await largestCluster(page);
    await cluster.click();
    await settled(page);
    await expectSplit(page, count);

    for (let step = 0; step < 10 && Math.max(0, ...await clusterCounts(page)) < count; step++) {
        await page.locator('.leaflet-control-zoom-out').click();
        await settled(page);
    }

    expect(Math.max(0, ...await clusterCounts(page))).toBeGreaterThanOrEqual(count);
    await expectNoOverlap(page, 'after zoom out');
});

/** Taps the largest cluster on /beaches and reports which animations ran: the clusters' split, the map's zoom. */
async function animationsOnTap(page: Page): Promise<{ cluster: boolean; zoom: boolean }> {
    await page.goto('/beaches');
    await expect(page.locator('.lec-cluster').first()).toBeVisible();
    await settled(page);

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

for (const motion of ['no-preference', 'reduce'] as const) {
test(`focus moves into the map after Enter opens a cluster (motion: ${motion})`, async ({ page }) => {
    await page.emulateMedia({ reducedMotion: motion });
    await page.goto('/beaches');
    await expect(page.locator('.lec-cluster').first()).toBeVisible();
    await settled(page);

    const { cluster } = await largestCluster(page);
    await cluster.focus();
    await page.keyboard.press('Enter');
    await settled(page);

    const focused = await page.evaluate(() => {
        const active = document.activeElement;
        const map = document.querySelector('[data-map]');
        if (!active || !map || !active.matches('.lec-marker, .lec-cluster') || !map.contains(active)) {
            return null;
        }
        const box = active.getBoundingClientRect();
        const frame = map.getBoundingClientRect();

        return box.left >= frame.left && box.top >= frame.top && box.right <= frame.right && box.bottom <= frame.bottom;
    });
    expect(focused, 'a pin or cluster inside the map has focus').toBe(true);
});
}

/** The in-view clusters of the map, smallest count first. */
async function inViewClusters(map: Locator): Promise<Locator[]> {
    const box = await map.boundingBox();
    const clusters: { cluster: Locator; count: number }[] = [];
    for (const cluster of await map.locator('.lec-cluster').all()) {
        const c = await cluster.boundingBox();
        if (box && c && c.x >= box.x && c.y >= box.y && c.x + c.width <= box.x + box.width && c.y + c.height <= box.y + box.height) {
            clusters.push({ cluster, count: Number.parseInt(await cluster.innerText(), 10) });
        }
    }

    return clusters.sort((a, b) => a.count - b.count).map(({ cluster }) => cluster);
}

for (const motion of ['no-preference', 'reduce'] as const) {
test(`Enter on two pins on one spot moves focus to one of them (motion: ${motion})`, async ({ page }) => {
    await page.emulateMedia({ reducedMotion: motion });
    await page.goto('/beaches/navarre-beach');
    const map = page.getByRole('region', { name: 'Map of beach access at Navarre Beach' });
    await expect(map.locator(TARGETS).first()).toBeVisible();
    await settled(page);

    // Open the smallest cluster in view from the keyboard until one fans out (the seed stacks two
    // accesses on one spot); when an Enter leaves no cluster in view, zoom back out and try the next.
    const fannedOut = () => page.evaluate(() => Array.from(document.querySelectorAll('.lec-cluster')).some((circle) => Number(getComputedStyle(circle).opacity) < 1));
    let skip = 0;
    for (let step = 0; step < 40 && !await fannedOut(); step++) {
        const clusters = await inViewClusters(map);
        if (clusters.length === 0) {
            await map.locator('.leaflet-control-zoom-out').click();
            await settled(page);
            skip++;
            continue;
        }
        await clusters[Math.min(skip, clusters.length - 1)].focus();
        await page.keyboard.press('Enter');
        await settled(page);
    }
    expect(await fannedOut(), 'a stacked pair fanned out').toBe(true);

    const focused = await page.evaluate(() => {
        const circle = Array.from(document.querySelectorAll('.lec-cluster')).find((c) => Number(getComputedStyle(c).opacity) < 1)?.getBoundingClientRect();
        const active = document.activeElement;
        if (!circle || !active || !active.matches('.lec-marker')) {
            return null;
        }
        const box = active.getBoundingClientRect();

        return { title: active.getAttribute('title'), distance: Math.hypot(box.x + box.width / 2 - circle.x - circle.width / 2, box.y + box.height / 2 - circle.y - circle.height / 2) };
    });
    expect(focused, 'a pin has focus').not.toBeNull();
    expect(focused!.title).toMatch(/^E2E Gulf Boulevard access 4/);
    expect(focused!.distance, 'the focused pin is one of the fanned pair').toBeLessThan(80);
});
}

test('two pins on one spot fan out clear of their faded circle', async ({ page }) => {
    await page.goto('/beaches/navarre-beach');
    const map = page.getByRole('region', { name: 'Map of beach access at Navarre Beach' });
    await expect(map.locator(TARGETS).first()).toBeVisible();
    await settled(page);

    // Tap the smallest cluster in view until one fans out (the seed stacks two accesses on one spot);
    // when a tap leaves no cluster in view, zoom back out and try the next smallest.
    const fannedOut = () => page.evaluate(() => Array.from(document.querySelectorAll('.lec-cluster')).some((circle) => Number(getComputedStyle(circle).opacity) < 1));
    let skip = 0;
    for (let step = 0; step < 40 && !await fannedOut(); step++) {
        const clusters = await inViewClusters(map);
        if (clusters.length === 0) {
            await map.locator('.leaflet-control-zoom-out').click();
            await settled(page);
            skip++;
            continue;
        }
        await clusters[Math.min(skip, clusters.length - 1)].click();
        await settled(page);
    }
    expect(await fannedOut(), 'a stacked pair fanned out').toBe(true);

    const spread = await page.evaluate(() => {
        const circles = Array.from(document.querySelectorAll<HTMLElement>('.lec-cluster')).filter((circle) => Number(getComputedStyle(circle).opacity) < 1);
        const circle = circles[0]?.getBoundingClientRect();
        if (!circle) {
            return null;
        }
        const centre = { x: circle.x + circle.width / 2, y: circle.y + circle.height / 2 };

        return Array.from(document.querySelectorAll('.lec-marker'))
            .map((pin) => { const box = pin.getBoundingClientRect(); return Math.hypot(box.x + box.width / 2 - centre.x, box.y + box.height / 2 - centre.y); })
            .filter((distance) => distance < 80);
    });
    expect(spread, 'a faded circle with its fanned pins').not.toBeNull();
    expect(spread!.length).toBeGreaterThanOrEqual(2);
    for (const distance of spread!) {
        expect(distance, 'a fanned pin clears the circle\'s 16 px radius plus its own 12 px').toBeGreaterThanOrEqual(28);
    }
});
