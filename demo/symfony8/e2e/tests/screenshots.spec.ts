import { test, expect } from '@playwright/test';
import { mkdirSync } from 'node:fs';
import { resolve } from 'node:path';
import { login, reveal, runDraw, waitForWebProfiler } from './helpers';

/** REQ-DEMO-013 — README screenshots (captured as PNG, converted to WebP by scripts/to-webp.mjs). */
const outDir = process.env.SCREENSHOT_DIR
  ? resolve(process.env.SCREENSHOT_DIR)
  : resolve(__dirname, '../../../../docs/images/demo');

test.beforeAll(() => {
  mkdirSync(outDir, { recursive: true });
});

test.describe.configure({ mode: 'serial' });

test.describe('Draw Kit screenshots', () => {
  test.use({ viewport: { width: 1280, height: 1000 } });

  test('overview — the status of a drawn group (no pairs)', async ({ page }) => {
    await login(page, 'org');
    await runDraw(page);
    await expect(page.getByTestId('demo-status-version')).toHaveText('1');
    await login(page, 'alice');
    await reveal(page);
    await login(page, 'org');
    await waitForWebProfiler(page);
    await page.screenshot({ path: resolve(outDir, 'overview.png'), fullPage: true });
  });

  for (const scheme of ['light', 'dark'] as const) {
    test(`organizer form and reveal (${scheme})`, async ({ page }) => {
      await page.emulateMedia({ colorScheme: scheme });
      const shot = async (name: string): Promise<void> => {
        await waitForWebProfiler(page);
        await page.screenshot({ path: resolve(outDir, `${name}-${scheme}.png`), fullPage: true });
      };
      await login(page, 'org');
      await page.goto('/organizer');
      await expect(page.getByTestId('draw-form')).toBeVisible();
      await shot('organizer');

      await login(page, 'bob');
      await page.goto('/reveal');
      await shot('reveal-ask');
      await reveal(page);
      await shot('reveal');
    });
  }
});
