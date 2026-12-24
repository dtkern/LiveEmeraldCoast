/**
 * The scores every audited page must reach, as a phone (0–100), and the
 * failure lines of one Lighthouse result against them.
 */
export const THRESHOLDS = { performance: 90, accessibility: 100, 'best-practices': 100, seo: 100 };

/**
 * Lighthouse's defaults, except that the console errors of the outside
 * hosts the audit makes unresolvable (map tiles, feed pictures) don't count.
 */
export const AUDIT_CONFIG = {
    extends: 'lighthouse:default',
    audits: [{ path: 'errors-in-console', options: { ignoredPatterns: ['ERR_NAME_NOT_RESOLVED'] } }],
};

/**
 * One line per category under its threshold: "{category} {score} < {threshold}
 * ({ids of its audits scoring under 0.9})", or "{category} missing".
 *
 * @param {{ categories?: Record<string, { score: number|null, auditRefs?: { id: string }[] }>, audits?: Record<string, { id: string, score: number|null }> }} report
 * @param {Record<string, number>} thresholds
 * @returns {string[]}
 */
export function failures(report, thresholds) {
    const lines = [];

    for (const [id, threshold] of Object.entries(thresholds)) {
        const category = report.categories?.[id];

        if (category === undefined || typeof category.score !== 'number') {
            lines.push(`${id} missing`);
            continue;
        }

        const score = Math.round(category.score * 100);

        if (score < threshold) {
            const low = (category.auditRefs ?? [])
                .map((ref) => report.audits?.[ref.id])
                .filter((audit) => audit !== undefined && typeof audit.score === 'number' && audit.score < 0.9)
                .map((audit) => audit.id);

            lines.push(`${id} ${score} < ${threshold} (${low.join(', ')})`);
        }
    }

    return lines;
}

/**
 * The failure line of a page's plain request, or null when it answers 200.
 * Redirects are not followed: a page that moved is a failure, not its target.
 *
 * @param {string} base
 * @param {string} pagePath
 * @param {typeof fetch} request
 * @returns {Promise<string|null>}
 */
export async function pageStatus(base, pagePath, request = fetch) {
    try {
        const response = await request(base + pagePath, { redirect: 'manual' });

        return response.status === 200 ? null : `${pagePath} answered ${response.status}`;
    } catch (error) {
        return `${pagePath} could not be reached (${error?.cause?.code ?? error?.message ?? 'unknown error'})`;
    }
}
