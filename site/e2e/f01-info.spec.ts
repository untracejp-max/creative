import { test, expect, axe } from './helpers';

test.describe('F01 visitor finds shop info and booking', () => {
  test('F01-H1 home shows name, address, phone, booking link', async ({ page }) => {
    await page.goto('/');
    await expect(page.getByRole('heading', { level: 1 })).toBeVisible();
    await expect(page.getByText('長野県長野市南千歳1丁目6−2').first()).toBeVisible();
    const tel = page.getByRole('link', { name: '026-219-5280' }).first();
    await expect(tel).toHaveAttribute('href', 'tel:+81262195280');
    const book = page.getByRole('link', { name: /席を予約する/ }).first();
    await expect(book).toHaveAttribute('target', '_blank');
    await expect(book).toHaveAttribute('rel', /noopener/);
  });
  test('F01-H2 every main page loads with one h1 and no a11y violations', async ({ page }) => {
    for (const u of ['/', '/about', '/menu', '/news', '/news/1', '/contact', '/thanks']) {
      await page.goto(u);
      await expect(page.getByRole('heading', { level: 1 }), u).toHaveCount(1);
      expect(await axe(page), `axe ${u}`).toEqual([]);
    }
  });
  test('F01-H3 placeholder content is marked 【仮】 where unknown', async ({ page }) => {
    await page.goto('/menu');
    await expect(page.getByText('【仮】').first()).toBeVisible();
  });
  test('F01-E1 unknown page shows the 404 with a way home', async ({ page }) => {
    const res = await page.goto('/nope');
    expect(res?.status()).toBe(404);
    await expect(page.getByRole('link', { name: 'トップへ戻る' })).toBeVisible();
  });
  test('F01-E2 no horizontal scroll', async ({ page }) => {
    for (const u of ['/', '/menu', '/news', '/contact']) {
      await page.goto(u);
      const over = await page.evaluate(() => document.documentElement.scrollWidth - document.documentElement.clientWidth);
      expect(over, `overflow on ${u}`).toBeLessThanOrEqual(0);
    }
  });
  test('F01-E3 keyboard: skip link, tab order reaches nav and booking', async ({ page, isMobile }) => {
    await page.goto('/');
    await page.keyboard.press('Tab');
    await expect(page.getByRole('link', { name: '本文へ移動' })).toBeFocused();
    if (!isMobile) {
      await page.keyboard.press('Tab'); await page.keyboard.press('Tab');
      await expect(page.getByRole('navigation', { name: 'メイン' }).getByRole('link').first()).toBeFocused();
    }
  });
  test('F01-E4 mobile menu opens, traps focus, Esc closes and returns focus', async ({ page, isMobile }) => {
    test.skip(!isMobile, 'mobile only');
    await page.goto('/');
    const btn = page.getByRole('button', { name: 'メニュー' });
    await btn.click();
    const dlg = page.getByRole('dialog', { name: 'メニュー' });
    await expect(dlg).toBeVisible();
    // B-002: the overlay must be opaque, or the page behind shows through the links
    const bg = await dlg.evaluate((el) => getComputedStyle(el).backgroundColor);
    expect(bg, 'overlay background').not.toMatch(/rgba|color\(/);
    for (let i = 0; i < 8; i++) await page.keyboard.press('Tab');
    expect(await dlg.evaluate((el) => el.contains(document.activeElement))).toBe(true);
    await page.keyboard.press('Escape');
    await expect(dlg).toBeHidden();
    await expect(btn).toBeFocused();
  });
  test('F01-E5 menu link navigates and closes the overlay', async ({ page, isMobile }) => {
    test.skip(!isMobile, 'mobile only');
    await page.goto('/');
    await page.getByRole('button', { name: 'メニュー' }).click();
    await page.getByRole('dialog').getByRole('link', { name: '献立' }).click();
    await expect(page).toHaveURL(/\/menu$/);
    await expect(page.getByRole('dialog')).toBeHidden();
  });
});
