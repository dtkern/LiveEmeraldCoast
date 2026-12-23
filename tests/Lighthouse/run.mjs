/**
 * Audits every page of pages.mjs with Lighthouse as a phone and exits 1
 * when any page is under THRESHOLDS. Runs in the Playwright container
 * (`npm run lighthouse`), after `lec:browser:seed`: a TCP forward from
 * 127.0.0.1:{port} to webserver:80 lets the pages and their media share
 * APP_URL's host, and Chrome resolves no other host, so nothing outside
 * the stack loads. Reports go to lighthouse-report/.
 */
import { mkdirSync, readdirSync, writeFileSync, existsSync } from 'node:fs';
import net from 'node:net';
import path from 'node:path';
import * as chromeLauncher from 'chrome-launcher';
import lighthouse from 'lighthouse';
import { AUDIT_CONFIG, failures, THRESHOLDS } from './check.mjs';
import { eventPath, PAGES } from './pages.mjs';

const port = Number(new URL(process.env.PLAYWRIGHT_APP_URL ?? 'http://localhost:8110').port || 80);
const base = `http://localhost:${port}`;
const reports = path.resolve('lighthouse-report');

/** @returns {string} The Playwright image's Chromium. */
function chromePath() {
    for (const dir of readdirSync('/ms-playwright').filter((name) => name.startsWith('chromium-')).sort()) {
        for (const sub of readdirSync(`/ms-playwright/${dir}`).filter((name) => name.startsWith('chrome-linux'))) {
            const candidate = `/ms-playwright/${dir}/${sub}/chrome`;

            if (existsSync(candidate)) {
                return candidate;
            }
        }
    }

    throw new Error('No Chromium under /ms-playwright.');
}

/** @returns {Promise<net.Server>} The forward from 127.0.0.1:{port} to webserver:80. */
function forward() {
    const server = net.createServer((client) => {
        const upstream = net.connect(80, 'webserver');
        client.pipe(upstream).pipe(client);
        client.on('error', () => upstream.destroy());
        upstream.on('error', () => client.destroy());
    });

    return new Promise((resolve, reject) => {
        server.once('error', reject);
        server.listen(port, '127.0.0.1', () => resolve(server));
    });
}

/** @param {string} pagePath */
function slug(pagePath) {
    return pagePath === '/' ? 'home' : pagePath.replace(/[^a-z0-9]+/gi, '-').replace(/^-|-$/g, '');
}

const server = await forward();
const chrome = await chromeLauncher.launch({
    chromePath: chromePath(),
    chromeFlags: ['--headless=new', '--no-sandbox', '--host-resolver-rules=MAP * ~NOTFOUND, EXCLUDE localhost'],
});
const lines = [];

try {
    mkdirSync(reports, { recursive: true });
    const event = await eventPath(base);
    const pages = [...PAGES];

    if (event === null) {
        lines.push('/events?area=destin has no link to /events/e2e-boat-parade…');
    } else {
        pages.push(event);
    }

    for (const pagePath of pages) {
        const response = await fetch(base + pagePath);

        if (response.status !== 200) {
            lines.push(`${pagePath} answered ${response.status}`);
            continue;
        }

        const result = await lighthouse(base + pagePath, {
            port: chrome.port,
            output: 'html',
            logLevel: 'error',
            onlyCategories: Object.keys(THRESHOLDS),
        }, AUDIT_CONFIG);

        if (result === undefined) {
            lines.push(`${pagePath}: no report`);
            continue;
        }

        writeFileSync(path.join(reports, `${slug(pagePath)}.html`), String(result.report));
        const scores = Object.keys(THRESHOLDS).map((id) => `${id} ${Math.round((result.lhr.categories[id]?.score ?? 0) * 100)}`).join(', ');
        console.log(`${pagePath}: ${scores}`);
        lines.push(...failures(result.lhr, THRESHOLDS).map((line) => `${pagePath}: ${line}`));
    }
} finally {
    await chrome.kill();
    server.close();
}

if (lines.length > 0) {
    console.error(`\n${lines.length} failure(s):\n${lines.join('\n')}`);
    process.exit(1);
}

console.log('\nEvery page meets the thresholds.');
