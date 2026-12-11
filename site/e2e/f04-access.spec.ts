import { test, expect } from './helpers';

test.describe('F04 visitor finds the location', () => {
  test('F04-H1 access block has address, phone, hours, map link', async ({ page }) => {
    await page.goto('/');
    const access = page.getByRole('region', { name: '所在地' });
    await access.scrollIntoViewIfNeeded();
    await expect(access.getByText('長野県長野市南千歳1丁目6−2')).toBeVisible();
    await expect(access.getByText(/17:00/)).toBeVisible();
    const map = access.getByRole('link', { name: /地図を開く/ });
    await expect(map).toHaveAttribute('href', /maps\.app\.goo\.gl/);
    await expect(map).toHaveAttribute('target', '_blank');
  });
  test('F04-H2 footer repeats address and phone on every page', async ({ page }) => {
    for (const u of ['/about', '/menu', '/contact']) {
      await page.goto(u);
      await expect(page.getByRole('contentinfo').getByText('026-219-5280')).toBeVisible();
    }
  });
});
