import { expect, test } from '@playwright/test';
import { execFileSync } from 'node:child_process';
import { fileURLToPath } from 'node:url';

test('a transport owner books a dispatch outside a saved maintenance window', async ({ page, baseURL }) => {
  const expectedOrigin = new URL(baseURL!).origin;
  await page.route('**/*', route => new URL(route.request().url()).origin === expectedOrigin ? route.continue() : route.abort());
  const fixture: { email: string; password: string; reference: string; date: string } = JSON.parse(execFileSync('php', [
    fileURLToPath(new URL('./fixtures/create-auth-users.php', import.meta.url)), '--fleet',
  ], { encoding: 'utf8' }));
  const date = fixture.date;
  await page.setViewportSize({ width: 390, height: 844 });
  await page.goto('/login');
  await page.locator('input[type=email]').fill(fixture.email);
  await page.locator('input[type=password]').fill(fixture.password);
  await page.locator('button[type=submit]').first().click();
  await page.waitForURL(url => url.pathname !== '/login');
  await page.goto('/vendor/fleet');

  await page.getByLabel('Model', { exact: true }).fill('Browser Test Van');
  await page.getByLabel('Registration', { exact: true }).fill('QA-VAN-01');
  await page.getByLabel('Color', { exact: true }).fill('Ivory');
  await page.getByRole('button', { name: 'Save vehicle' }).click();
  await expect(page.getByText('Vehicle saved.')).toBeVisible();
  await page.getByLabel('Driver name').fill('Browser Test Driver');
  await page.getByRole('button', { name: 'Save driver' }).click();
  await expect(page.getByText('Driver saved.')).toBeVisible();

  const maintenance = page.locator('form[wire\\:submit=scheduleMaintenance]');
  await maintenance.getByLabel('Vehicle to service').selectOption({ index: 1 });
  await maintenance.getByLabel('Reason for maintenance').fill('Synthetic service');
  await maintenance.getByLabel('Maintenance start').fill(date + 'T18:00');
  await maintenance.getByLabel('Maintenance end').fill(date + 'T20:00');
  await maintenance.getByRole('button', { name: 'Block vehicle time' }).click();
  await expect(page.getByText('Maintenance scheduled.')).toBeVisible();

  const dispatch = page.locator('form[wire\\:submit=scheduleDispatch]');
  // Select in visible form order so this also exercises the old binding,
  // whose field names conflict with Livewire's browser dispatch alias.
  const choices = dispatch.locator('select');
  await expect(choices).toHaveCount(3);
  for (const choice of await choices.all()) await choice.selectOption({ index: 1 });
  await dispatch.getByLabel('Departure').fill(date + 'T18:00');
  await dispatch.getByLabel('Return').fill(date + 'T20:00');
  await dispatch.getByRole('button', { name: 'Schedule dispatch' }).click();
  await expect(page.getByRole('alert')).toContainText('This vehicle has scheduled maintenance during that time.');

  await dispatch.getByLabel('Departure').fill(date + 'T20:00');
  await dispatch.getByLabel('Return').fill(date + 'T21:00');
  await dispatch.getByRole('button', { name: 'Schedule dispatch' }).click();
  await expect(page.getByText('Dispatch scheduled.')).toBeVisible();
  await page.reload();
  await expect(page.getByText(fixture.reference + ' · Browser Test Van · QA-VAN-01 · Browser Test Driver', { exact: true })).toBeVisible();
});
