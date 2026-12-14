import { test, expect } from '@playwright/test';
import { MEMBERS, login, reveal, runDraw } from './helpers';

/**
 * REQ-DEMO-013 — the five-member isolation scenario on the demo: the organizer runs a five-person draw, each member reveals only their own
 * recipient (never themself, all different), a member cannot run the draw, a redo needs the confirmation and makes a
 * new version that the members see. The demo database starts empty (make reset-draw), so the steps run in order.
 */
test.describe.configure({ mode: 'serial' });

test.describe('Draw Kit demo: a five-person draw', () => {
  test('a guest sees no draw and is sent to the login', async ({ page }) => {
    await page.goto('/');
    await expect(page.getByTestId('demo-status')).toContainText('Sign in to see the draw of the group.');
    await page.goto('/organizer');
    await expect(page).toHaveURL(/\/login$/);
  });

  test('the organizer runs the draw', async ({ page }) => {
    await login(page, 'org');
    await expect(page.getByTestId('demo-status')).toContainText('Nothing drawn yet');
    await runDraw(page);
    await expect(page.getByText(/Draw done: version 1, 5 participants/)).toBeVisible();
    await expect(page.getByTestId('demo-status-version')).toHaveText('1');
    await expect(page.getByTestId('demo-status-participants')).toHaveText('5');
    await expect(page.getByTestId('demo-status-revealed')).toHaveText('0 of 5');
    await expect(page.getByTestId('demo-status-participant')).toHaveText('no');
  });

  test('each member reveals their own recipient: never themself, all different', async ({ page }) => {
    const recipients: string[] = [];
    for (const member of MEMBERS) {
      await login(page, member);
      const recipient = await reveal(page);
      expect(recipient).not.toBe(member);
      expect(MEMBERS as readonly string[]).toContain(recipient);
      await expect(page.getByTestId('demo-revealed-version')).toContainText('Draw version 1, first time you look');
      recipients.push(recipient);
    }
    expect(new Set(recipients).size).toBe(MEMBERS.length);

    await login(page, 'org');
    await expect(page.getByTestId('demo-status-revealed')).toHaveText('5 of 5');
  });

  test('a member cannot organize the draw', async ({ page }) => {
    await login(page, 'alice');
    const response = await page.goto('/organizer');
    expect(response?.status()).toBe(403);
  });

  test('the organizer cannot reveal: not a participant', async ({ page }) => {
    await login(page, 'org');
    const response = await page.goto('/reveal');
    expect(response?.status()).toBe(403);
  });

  test('a redo needs the confirmation, then makes version 2', async ({ page }) => {
    await login(page, 'org');
    await runDraw(page);
    await expect(page.getByText('[DRAW_005]')).toBeVisible();
    await runDraw(page, { confirm: true, couples: ['Alice and Bob'] });
    await expect(page.getByText(/Draw done: version 2, 5 participants/)).toBeVisible();
    await expect(page.getByTestId('demo-status-revealed')).toHaveText('0 of 5');

    await login(page, 'alice');
    const recipient = await reveal(page);
    expect(['carol', 'dan', 'eve']).toContain(recipient);
    await expect(page.getByTestId('demo-revealed-version')).toContainText('Draw version 2');
  });

  test('a stale page is refused (expected version)', async ({ page }) => {
    await login(page, 'org');
    await page.goto('/organizer');
    const form = page.getByTestId('draw-form');
    await form.locator('input[name$="[expected_version]"]').evaluate((input: HTMLInputElement) => {
      input.value = '1';
    });
    await form.getByLabel(/Redo the draw: the current result is invalidated/).check();
    await form.getByRole('button', { name: 'Redo the draw' }).click();
    await expect(page.getByText('[DRAW_006]')).toBeVisible();
  });
});
