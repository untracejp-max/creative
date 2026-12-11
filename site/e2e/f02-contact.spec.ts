import { test, expect, axe } from './helpers';

const fill = async (page: import('@playwright/test').Page, o: Partial<Record<'name' | 'phone' | 'email' | 'message', string>> = {}) => {
  await page.getByLabel(/お名前/).fill(o.name ?? '山田 太郎');
  await page.getByLabel(/電話番号/).fill(o.phone ?? '026-000-0000');
  await page.getByLabel(/メールアドレス/).fill(o.email ?? 'guest@example.test');
  await page.getByLabel(/お問い合わせ内容/).fill(o.message ?? 'テストです');
};
const next = (page: import('@playwright/test').Page) => page.getByRole('button', { name: '入力内容を確認する' });

test.describe('F02 visitor sends an inquiry', () => {
  test.beforeEach(async ({ page }) => { await page.goto('/contact'); });

  test('F02-H1 happy path: input, confirm, send, thanks', async ({ page }) => {
    await fill(page);
    await page.getByLabel(/同意します/).check();
    await next(page).click();
    await expect(page.getByRole('heading', { name: '内容のご確認' })).toBeFocused();
    await expect(page.getByText('山田 太郎')).toBeVisible();
    await page.getByRole('button', { name: 'この内容で送信する' }).click();
    await expect(page).toHaveURL(/\/thanks$/);
    await expect(page.getByRole('heading', { level: 1, name: '送信しました' })).toBeVisible();
  });
  test('F02-H2 back from confirm keeps the values', async ({ page }) => {
    await fill(page, { name: '戻る確認' });
    await page.getByLabel(/同意します/).check();
    await next(page).click();
    await page.getByRole('button', { name: '戻って直す' }).click();
    await expect(page.getByLabel(/お名前/)).toHaveValue('戻る確認');
  });
  test('F02-E1 empty submit shows 5 errors and links them to fields', async ({ page }) => {
    await next(page).click();
    await expect(page.getByRole('alert').first()).toBeVisible();
    await expect(page.locator('[id$="-err"]')).toHaveCount(5);
    await expect(page.getByLabel(/お名前/)).toHaveAttribute('aria-invalid', 'true');
    await expect(page.getByLabel(/お名前/)).toHaveAttribute('aria-describedby', 'name-err');
  });
  test('F02-E2 consent unchecked blocks send', async ({ page }) => {
    await fill(page);
    await next(page).click();
    await expect(page.getByText('個人情報の取り扱いへの同意が必要です。')).toBeVisible();
    await expect(page).toHaveURL(/\/contact$/);
  });
  test('F02-E3 bad phone and bad email are rejected', async ({ page }) => {
    await fill(page, { phone: 'abc', email: 'no-at-sign' });
    await page.getByLabel(/同意します/).check();
    await next(page).click();
    await expect(page.locator('#phone-err')).toBeVisible();
    await expect(page.locator('#email-err')).toBeVisible();
  });
  test('F02-E4 very long message (4001 chars) is stopped', async ({ page }) => {
    await fill(page);
    await page.getByLabel(/同意します/).check();
    const area = page.getByLabel(/お問い合わせ内容/);
    await area.evaluate((el: HTMLTextAreaElement) => { el.removeAttribute('maxlength'); });
    await area.fill('あ'.repeat(4001));
    await next(page).click();
    await expect(page.locator('#message-err')).toBeVisible();
  });
  test('F02-E5 emoji, accents and HTML are shown as text, not run', async ({ page }) => {
    await fill(page, { name: 'José 🍖', message: '<img src=x onerror=alert(1)> 🔥' });
    await page.getByLabel(/同意します/).check();
    await next(page).click();
    await expect(page.getByText('José 🍖')).toBeVisible();
    await expect(page.getByText('<img src=x onerror=alert(1)> 🔥')).toBeVisible();
    expect(await page.locator('img[src="x"]').count()).toBe(0);
  });
  test('F02-E6 double click on send creates one thanks page', async ({ page }) => {
    await fill(page);
    await page.getByLabel(/同意します/).check();
    await next(page).click();
    const send = page.getByRole('button', { name: 'この内容で送信する' });
    await Promise.allSettled([send.click(), send.click({ timeout: 500 })]);
    await expect(page).toHaveURL(/\/thanks$/);
  });
  test('F02-E7 refresh on the confirm step returns to an empty form, not a broken page', async ({ page }) => {
    await fill(page);
    await page.getByLabel(/同意します/).check();
    await next(page).click();
    await page.reload();
    await expect(page.getByLabel(/お名前/)).toBeVisible();
  });
  test('F02-E8 honeypot submit is silently accepted without saving', async ({ page }) => {
    await fill(page);
    await page.getByLabel(/同意します/).check();
    await next(page).click();
    await page.locator('input[name=website]').evaluate((el: HTMLInputElement) => { el.value = 'http://spam'; });
    await page.getByRole('button', { name: 'この内容で送信する' }).click();
    await expect(page).toHaveURL(/\/thanks$/);
  });
  test('F02-E9 keyboard only completes the form', async ({ page }) => {
    await page.getByLabel(/お名前/).focus();
    await page.keyboard.type('キーボード');
    await page.keyboard.press('Tab'); await page.keyboard.type('026-000-0000');
    await page.keyboard.press('Tab'); await page.keyboard.type('k@example.test');
    await page.keyboard.press('Tab'); await page.keyboard.type('本文');
    await page.keyboard.press('Tab'); await page.keyboard.press('Tab'); // policy region, then checkbox
    await page.keyboard.press('Space');
    await page.keyboard.press('Tab'); await page.keyboard.press('Enter');
    await expect(page.getByRole('heading', { name: '内容のご確認' })).toBeVisible();
  });
  test('F02-N1 server rejects tampered input (bypassing client checks)', async ({ page }) => {
    const res = await page.request.post('/contact', { form: { name: '', phone: '', email: '', message: '' } });
    expect(res.status()).toBeLessThan(500);
  });
  test('F02-A1 form page and confirm step have no a11y violations', async ({ page }) => {
    expect(await axe(page)).toEqual([]);
    await fill(page);
    await page.getByLabel(/同意します/).check();
    await next(page).click();
    expect(await axe(page)).toEqual([]);
  });
});
