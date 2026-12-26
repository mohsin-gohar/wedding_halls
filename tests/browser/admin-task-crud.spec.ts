import { test, expect } from '@playwright/test';
import { execFileSync } from 'node:child_process';
import { fileURLToPath } from 'node:url';

test('platform administrator uses labelled controls to create, complete and delete a synthetic task', async ({ page, baseURL }) => {
  const fixture = JSON.parse(execFileSync('php', [
    fileURLToPath(new URL('./fixtures/create-auth-users.php', import.meta.url)),
  ], { encoding: 'utf8' })).admin;
  const origin = new URL(baseURL!).origin;
  await page.route('**/*', route =>
    new URL(route.request().url()).origin === origin ? route.continue() : route.abort());
  await page.goto('/login');
  await page.locator('input[type=email]').fill(fixture.email);
  await page.locator('input[type=password]').fill(fixture.password);
  await page.locator('button[type=submit]').first().click();
  await page.waitForURL(url => url.pathname !== '/login');
  await page.goto('/admin?tab=tasks');

  const title = 'Synthetic browser task ' + Date.now();
  await page.getByLabel('Task Title / Action Item').fill(title);
  await page.getByLabel('Category', { exact: true }).selectOption('GENERAL');
  await page.getByLabel('Priority', { exact: true }).selectOption('LOW');
  await expect(page.getByLabel('Due Date', { exact: true })).toBeVisible();
  await page.getByRole('button', { name: '+ Add', exact: true }).click();
  const item = page.getByText(title, { exact: true });
  await expect(item).toBeVisible();
  const complete = page.getByRole('button', { name: 'Mark complete: ' + title, exact: true });
  await expect(complete).toHaveAttribute('aria-pressed', 'false');
  await complete.click();
  const incomplete = page.getByRole('button', { name: 'Mark incomplete: ' + title, exact: true });
  await expect(incomplete).toHaveAttribute('aria-pressed', 'true');
  await page.reload();
  await expect(incomplete).toHaveAttribute('aria-pressed', 'true');

  page.once('dialog', dialog => dialog.accept());
  await page.getByRole('button', { name: 'Delete task: ' + title, exact: true }).click();
  await expect(item).toHaveCount(0);
  await page.reload();
  await expect(item).toHaveCount(0);
});
