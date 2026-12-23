import { test } from 'node:test';
import assert from 'node:assert/strict';
import { AUDIT_CONFIG, failures, pageStatus, THRESHOLDS } from './check.mjs';

/** A Lighthouse result with the given category scores (0–1) and audits. */
function report(scores, audits = {}) {
    const categories = {};
    for (const [id, score] of Object.entries(scores)) {
        categories[id] = { id, score, auditRefs: Object.keys(audits).map((auditId) => ({ id: auditId })) };
    }
    const auditMap = {};
    for (const [id, score] of Object.entries(audits)) {
        auditMap[id] = { id, score };
    }
    return { categories, audits: auditMap };
}

test('reports a category under its threshold with the audits that pulled it down', () => {
    const lines = failures(
        report({ performance: 0.89, accessibility: 1, 'best-practices': 1, seo: 1 }, { 'largest-contentful-paint': 0.5, 'cumulative-layout-shift': 1 }),
        THRESHOLDS,
    );

    assert.equal(lines.length, 1);
    assert.match(lines[0], /performance 89 < 90/);
    assert.match(lines[0], /largest-contentful-paint/);
    assert.doesNotMatch(lines[0], /cumulative-layout-shift/);
});

test('reports nothing when every category scores 100', () => {
    assert.deepEqual(failures(report({ performance: 1, accessibility: 1, 'best-practices': 1, seo: 1 }), THRESHOLDS), []);
});

test('reports a category the report is missing', () => {
    const lines = failures(report({ performance: 1, accessibility: 1, 'best-practices': 1 }), THRESHOLDS);

    assert.equal(lines.length, 1);
    assert.match(lines[0], /seo missing/);
});

test('holds every page to 90 for performance and 100 for the rest', () => {
    assert.deepEqual(THRESHOLDS, { performance: 90, accessibility: 100, 'best-practices': 100, seo: 100 });
});

test('ignores only the console errors of the outside hosts the audit cannot resolve', () => {
    const options = AUDIT_CONFIG.audits.find((audit) => audit.path === 'errors-in-console').options;

    assert.equal(AUDIT_CONFIG.extends, 'lighthouse:default');
    assert.deepEqual(options.ignoredPatterns, ['ERR_NAME_NOT_RESOLVED']);
});

test('a page answering 200 has no status failure', async () => {
    assert.equal(await pageStatus('http://localhost:8110', '/eat', async () => ({ status: 200 })), null);
});

test('a redirect is a failure, never followed', async () => {
    let options;
    const line = await pageStatus('http://localhost:8110', '/old', async (url, given) => {
        options = given;
        return { status: 301 };
    });

    assert.equal(options.redirect, 'manual');
    assert.equal(line, '/old answered 301');
});

test('an error status names the page', async () => {
    assert.equal(await pageStatus('http://localhost:8110', '/broken', async () => ({ status: 500 })), '/broken answered 500');
});

test('a page that cannot be reached names the page and the reason', async () => {
    const line = await pageStatus('http://localhost:8110', '/eat', async () => {
        throw new TypeError('fetch failed', { cause: { code: 'ECONNREFUSED' } });
    });

    assert.equal(line, '/eat could not be reached (ECONNREFUSED)');
});
