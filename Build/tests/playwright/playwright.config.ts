import * as path from 'path';
import { defineConfig } from '@playwright/test';
import config from './config';
import * as os from 'node:os';

// Derived from Build/tests/playwright/playwright.config.ts of the TYPO3 core.

// Limit concurrency locally to a sane level, 4 workers max for now
let worker = Math.round(os.cpus().length / 2);
if (worker > 4) {
  worker = 4;
}

export default defineConfig({
  testDir: '.',
  timeout: 30 * 1000,
  expect: {
    timeout: 10000
  },
  fullyParallel: false,
  forbidOnly: !!process.env.CI,
  retries: process.env.CI ? 2 : 0,
  workers: process.env.CI ? 1 : worker,
  reporter: [
    [
      'list'
    ],
    [
      'html',
      {
        outputFolder: '../../../.Build/tests/playwright-reports',
        open: 'never'
      }
    ]
  ],
  use: {
    ignoreHTTPSErrors: true,
    baseURL: config.baseUrl,
    trace: 'on-first-retry',
  },
  projects: [
    {
      name: 'login',
      testMatch: 'helper/login.setup.ts',
    },
    {
      name: 'e2e',
      testMatch: 'e2e/**/*.spec.ts',
      dependencies: ['login'],
      use: {
        storageState: path.join(__dirname, '.auth/login.json'),
      },
    },
  ],
  outputDir: '../../../.Build/tests/playwright-results'
});
