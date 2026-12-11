import { test, expect } from './helpers';

test.describe('F03 visitor reads the news', () => {
  test('F03-H1 list, filter, article, back', async ({ page }) => {
    await page.goto('/news');
    await expect(page.getByRole('link', { name: /冬の限定メニュー/ })).toBeVisible();
    await page.getByRole('link', { name: '告知' }).click();
    await expect(page).toHaveURL(/category=notice/);
    await expect(page.getByRole('link', { name: /冬の限定メニュー/ })).toHaveCount(0);
    await page.getByRole('link', { name: /公式サイトを公開/ }).click();
    await expect(page.getByRole('heading', { level: 1 })).toContainText('公式サイトを公開');
    await page.getByRole('link', { name: '一覧へ戻る' }).click();
    await expect(page).toHaveURL(/\/news$/);
  });
  test('F03-E1 home shows the latest news and links to it', async ({ page }) => {
    await page.goto('/');
    await page.getByRole('link', { name: /公式サイトを公開/ }).click();
    await expect(page).toHaveURL(/\/news\/1$/);
  });
  test('F03-E2 unknown article id is a 404', async ({ page }) => {
    expect((await page.goto('/news/999'))?.status()).toBe(404);
  });
  test('F03-E3 junk category falls back to all', async ({ page }) => {
    await page.goto('/news?category=<script>');
    await expect(page.getByRole('link', { name: /冬の限定メニュー/ })).toBeVisible();
  });
});
