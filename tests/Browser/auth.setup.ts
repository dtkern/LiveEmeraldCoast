import { expect, test as setup } from '@playwright/test';
import { OWNER, OWNER_SESSION } from './support/axe';

setup('sign the owner in', async ({ page }) => {
    await page.goto('/admin/login');
    await page.getByLabel('Email address').fill(OWNER.email);
    await page.getByRole('textbox', { name: 'Password' }).fill(OWNER.password);
    await page.getByRole('button', { name: 'Sign in' }).click();
    await expect(page.getByRole('heading', { name: 'Dashboard' })).toBeVisible();
    await page.context().storageState({ path: OWNER_SESSION });
});
