import { test, expect } from '@playwright/test';
import { mkdirSync } from 'node:fs';
import { resolve } from 'node:path';
import { login, reveal, runDraw, waitForWebProfiler } from './helpers';

/** REQ-DEMO-013 — the three README screenshots (captured as PNG, converted to WebP by scripts/to-webp.mjs). */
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

  test('organizer form and own reveal', async ({ page }) => {
    await login(page, 'org');
    await page.goto('/organizer');
    await expect(page.getByTestId('draw-form')).toBeVisible();
    await waitForWebProfiler(page);
    await page.screenshot({ path: resolve(outDir, 'organizer.png'), fullPage: true });

    await login(page, 'bob');
    await reveal(page);
    await waitForWebProfiler(page);
    await page.screenshot({ path: resolve(outDir, 'reveal.png'), fullPage: true });
  });
});
