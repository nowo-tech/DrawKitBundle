import { expect, type Page } from '@playwright/test';

/** Demo members (participant ref = username) and the organizer; every password is "demo". */
export const MEMBERS = ['alice', 'bob', 'carol', 'dan', 'eve'] as const;
export type DemoUser = 'org' | (typeof MEMBERS)[number];

/** Hide nothing: wait until the Symfony Web Debug Toolbar has finished loading (dev chrome; optional outside dev). */
export async function waitForWebProfiler(page: Page): Promise<void> {
  await page.waitForSelector('.sf-toolbar', { state: 'visible', timeout: 20000 }).catch(() => undefined);
  await page
    .waitForFunction(
      () => {
        const bar = document.querySelector('.sf-toolbar') as HTMLElement | null;
        return !bar || bar.offsetParent === null || !!document.querySelector('.sf-toolbar-block');
      },
      { timeout: 25000, polling: 250 },
    )
    .catch(() => undefined);
}

/** Signs in through the FormKit login form. */
export async function login(page: Page, user: DemoUser): Promise<void> {
  await page.context().clearCookies();
  await page.goto('/login');
  await page.getByLabel('Username').fill(user);
  await page.getByLabel('Password').fill('demo');
  await page.getByTestId('login-form').getByRole('button', { name: 'Sign in' }).click();
  await expect(page.getByTestId('demo-status')).toBeVisible();
}

/** Submits the organizer form (all five members by default); returns after the redirect. */
export async function runDraw(page: Page, options: { confirm?: boolean; couples?: string[]; participants?: string[] } = {}): Promise<void> {
  await page.goto('/organizer');
  const form = page.getByTestId('draw-form');
  await expect(form).toBeVisible();
  if (options.participants) {
    for (const member of MEMBERS) {
      await form.getByLabel(member.charAt(0).toUpperCase() + member.slice(1), { exact: true }).setChecked(options.participants.includes(member));
    }
  }
  for (const couple of options.couples ?? []) {
    await form.getByLabel(couple, { exact: true }).check();
  }
  if (options.confirm) {
    await form.getByLabel(/Redo the draw: the current result is invalidated/).check();
  }
  await form.getByRole('button', { name: /(Run|Redo) the draw/ }).click();
}

/** Reveals the signed-in member's recipient; returns it. */
export async function reveal(page: Page): Promise<string> {
  await page.goto('/reveal');
  const [response] = await Promise.all([
    page.waitForResponse((r) => r.url().endsWith('/reveal') && r.request().method() === 'POST'),
    page.getByTestId('reveal-form').getByRole('button', { name: 'Reveal my recipient' }).click(),
  ]);
  expect(response.headers()['cache-control']).toContain('no-store');
  expect(response.headers()['cache-control']).toContain('private');
  await expect(page.getByTestId('demo-recipient')).toBeVisible();
  return (await page.getByTestId('demo-recipient').innerText()).trim();
}
