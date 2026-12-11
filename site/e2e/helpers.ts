import { test as base, expect } from '@playwright/test';
import AxeBuilder from '@axe-core/playwright';

// Every test fails on console errors and any 5xx response.
export const test = base.extend({
  page: async ({ page }, use) => {
    const problems: string[] = [];
    // A deliberate visit to a missing page makes the browser log one "404" console line per document.
    // Only that is tolerated; a 404 for an image, script or font still fails the test.
    let doc404 = 0;
    page.on('response', (r) => { if (r.status() === 404 && r.request().resourceType() === 'document') doc404++; });
    page.on('console', (m) => {
      if (m.type() !== 'error') return;
      if (/status of 404/.test(m.text()) && doc404 > 0) { doc404--; return; }
      problems.push(`console: ${m.text()}`);
    });
    page.on('pageerror', (e) => problems.push(`pageerror: ${e.message}`));
    page.on('response', (r) => { if (r.status() >= 500) problems.push(`${r.status()} ${r.url()}`); });
    await use(page);
    expect(problems, 'console errors or 5xx').toEqual([]);
  },
});
export { expect };

export async function axe(page: import('@playwright/test').Page) {
  const r = await new AxeBuilder({ page }).analyze();
  return r.violations.map((v) => `${v.id} (${v.impact}): ${v.nodes.length}x ${v.nodes[0]?.target}`);
}
