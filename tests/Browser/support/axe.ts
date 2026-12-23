import AxeBuilder from '@axe-core/playwright';
import { expect, type Page } from '@playwright/test';

/**
 * Fails on any `serious` or `critical` accessibility violation (WCAG 2.1 AA rules).
 */
export async function expectNoSeriousA11yViolations(page: Page): Promise<void> {
    const results = await new AxeBuilder({ page }).withTags(['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa']).analyze();
    const serious = results.violations
        .filter((violation) => violation.impact === 'serious' || violation.impact === 'critical')
        .map((violation) => `${violation.id}: ${violation.help} (${violation.nodes.map((node) => node.target.join(' ')).join(', ')})`);

    expect(serious, serious.join('\n')).toEqual([]);
}

/**
 * Collects console errors and uncaught exceptions of the page.
 */
export function collectConsoleErrors(page: Page): string[] {
    const errors: string[] = [];
    page.on('console', (message) => {
        if (message.type() === 'error') {
            errors.push(message.text());
        }
    });
    page.on('pageerror', (error) => errors.push(error.message));

    return errors;
}

export const OWNER = { email: 'owner@e2e.test', password: 'e2e-password-123' };

/**
 * The owner's signed-in session, saved by auth.setup.ts.
 */
export const OWNER_SESSION = 'tests/Browser/.auth/owner.json';

export const MEMBER = { email: 'member@e2e.test', password: 'e2e-password-123' };

/**
 * The E2E member's signed-in session, saved by auth.setup.ts.
 */
export const MEMBER_SESSION = 'tests/Browser/.auth/member.json';
