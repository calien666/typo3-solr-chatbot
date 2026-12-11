import { test, expect } from '@playwright/test';

const mock = process.env.MOCK_BASE_URL || 'http://mock:8080';

// The site reads Solr from the WireMock server; without stubs, the module cannot read Solr.
test.beforeEach(async () => {
  await fetch(`${mock}/__admin/reset`, { method: 'POST' });
});

test('chatbot chunks module lists a page and switches its language', async ({ page }) => {
  await page.goto('module/searchbackend/chatbot?id=1');
  const module = page.frameLocator('#typo3-contentIframe');
  const docHeader = module.locator('.module-docheader');

  await expect(module.getByRole('heading', { name: 'Chatbot chunks', level: 1 })).toBeVisible();
  await expect(module.getByText('Solr could not be read')).toBeVisible();

  await docHeader.getByRole('button', { name: /English/ }).click();
  await docHeader.locator('.dropdown-menu').getByText('Deutsch').click();

  await expect(docHeader.getByRole('button', { name: /Deutsch/ })).toBeVisible();
  await expect(module.getByText('Solr could not be read')).toBeVisible();
});
