import { test, expect } from '@playwright/test';

// Smoke test of the acceptance setup: the instance with this extension serves the backend.
test('backend loads with the toolbar', async ({ page }) => {
  await page.goto('');
  await expect(page.locator('.t3js-scaffold-toolbar')).toBeVisible();
});
