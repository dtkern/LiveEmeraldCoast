/**
 * The pages Lighthouse audits: one of every public page type, on the
 * content `lec:browser:seed` puts in place.
 */
export const PAGES = [
    '/',
    '/beaches',
    '/beaches/navarre-beach',
    '/events',
    '/towns/destin',
    '/towns/destin/this-weekend',
    '/areas/destin',
    '/eat',
    '/stay',
    '/things-to-do',
    '/places/e2e-harbor-grill-destin',
    '/places/e2e-gulf-hotel-destin',
    '/things-to-do/e2e-sunset-dolphin-cruise',
    '/blog',
    '/blog/e2e-post',
    '/newsletter',
    '/privacy',
    '/e2e-page',
];

/**
 * The seeded event's page: the first link on Destin's events list whose
 * path starts with /events/e2e-boat-parade, or null.
 *
 * @param {string} base
 * @returns {Promise<string|null>}
 */
export async function eventPath(base) {
    const response = await fetch(`${base}/events?area=destin`);
    const html = await response.text();

    for (const match of html.matchAll(/href="([^"]+)"/g)) {
        const path = new URL(match[1], base).pathname;

        if (path.startsWith('/events/e2e-boat-parade')) {
            return path;
        }
    }

    return null;
}
