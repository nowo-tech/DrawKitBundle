import { test, expect } from '@playwright/test';
import AxeBuilder from '@axe-core/playwright';
import { login } from './helpers';

/** REQ-DEMO-013 — login errors, the forms' CSRF, the UiKit shell and an accessibility pass on every page. */
test.describe('Draw Kit demo UI', () => {
  test('a wrong password is refused with an error', async ({ page }) => {
    await page.goto('/login');
    await page.getByLabel('Username').fill('org');
    await page.getByLabel('Password').fill('wrong');
    await page.getByTestId('login-form').getByRole('button', { name: 'Sign in' }).click();
    await expect(page.getByText('The username or password is incorrect.')).toBeVisible();
  });

  test('logout is a POST with a CSRF token; a GET logout is refused', async ({ page }) => {
    await login(page, 'alice');
    const refused = await page.request.get('/logout', { maxRedirects: 0 });
    expect([302, 200]).not.toContain(refused.status());
    await page.goto('/');
    await expect(page.getByTestId('demo-platform-sign-in')).toHaveCount(0);

    await page.locator('.nowo-ui-user-menu__summary').click();
    const form = page.locator('form.nowo-ui-user-menu__logout-form');
    await expect(form).toHaveAttribute('method', /post/i);
    await expect(form.locator('input[name="_csrf_token"]')).toHaveCount(1);
    await form.locator('button[type="submit"]').click();
    await expect(page.getByTestId('demo-platform-sign-in')).toBeVisible();
  });

  test('the organizer and reveal forms carry a CSRF token, primary action first', async ({ page }) => {
    await login(page, 'org');
    await page.goto('/organizer');
    await expect(page.getByTestId('draw-form').locator('input[name$="[_token]"]')).toHaveCount(1);
    const buttons = page.getByTestId('draw-form').locator('button, a').filter({ hasText: /Run the draw|Redo the draw|Cancel/ });
    await expect(buttons.first()).toHaveText(/Run the draw|Redo the draw/);

    await login(page, 'bob');
    await page.goto('/reveal');
    await expect(page.getByTestId('reveal-form').locator('input[name$="[_token]"]')).toHaveCount(1);
  });

  for (const path of ['/', '/login']) {
    test(`no serious accessibility violation on ${path}`, async ({ page }) => {
      await page.goto(path);
      const results = await new AxeBuilder({ page }).exclude('.sf-toolbar').analyze();
      const serious = results.violations.filter((v) => v.impact === 'critical' || v.impact === 'serious');
      expect(serious.map((v) => v.id)).toEqual([]);
    });
  }
});
