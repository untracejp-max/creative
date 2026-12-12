import { defineConfig } from '@playwright/test';
const PORT = process.env.PORT || '3100';

export default defineConfig({
  testDir: './e2e',
  fullyParallel: false,
  workers: 1,
  reporter: [['list']],
  use: { baseURL: `http://localhost:${PORT}`, trace: 'off', launchOptions: { executablePath: process.env.PW_CHROMIUM || undefined } },
  webServer: { command: `npx vite preview --port ${PORT}`, url: `http://localhost:${PORT}`, reuseExistingServer: true, timeout: 60_000 },
  projects: [
    { name: 'pc', use: { viewport: { width: 1440, height: 900 } } },
    { name: 'sp', use: { viewport: { width: 390, height: 844 }, hasTouch: true, isMobile: true } },
  ],
});
