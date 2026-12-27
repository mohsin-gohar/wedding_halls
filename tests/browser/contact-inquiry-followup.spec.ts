import { test, expect } from '@playwright/test';
import { execFileSync } from 'node:child_process';
import { fileURLToPath } from 'node:url';

test('same-name public contact inquiries stay separate and explicit admin follow-up survives reload', async ({ page, baseURL }) => {
  const origin = new URL(baseURL!);
  expect(['127.0.0.1', 'localhost', '[::1]']).toContain(origin.hostname);
  // The fixture also refuses production and non-disposable databases.
  const fixture = JSON.parse(execFileSync('php', [
    fileURLToPath(new URL('./fixtures/create-auth-users.php', import.meta.url)),
  ], { encoding: 'utf8' })).admin;
  await page.route('**/*', route =>
    new URL(route.request().url()).origin === origin.origin ? route.continue() : route.abort());

  const suffix = Date.now();
  const name = 'Synthetic Concierge ' + suffix;
  const first = 'contact-first-' + suffix + '@example.test';
  const second = 'contact-second-' + suffix + '@example.test';
  for (const [email, phone] of [[first, '03000000001'], [second, '03000000002']]) {
    await page.goto('/contact');
    await page.getByLabel('Your Full Name').fill(name);
    await page.getByLabel('Email Address').fill(email);
    await page.getByLabel('Phone / WhatsApp').fill(phone);
    await page.getByLabel('City', { exact: true }).selectOption('Lahore');
    await page.getByLabel('Event Details & Requirements').fill('Synthetic inquiry only; no real contact or booking.');
    await page.getByRole('button', { name: /Transmit Inquiry/i }).click();
    await expect(page.getByText('Inquiry received', { exact: false })).toBeVisible();
  }

  const recoveryFixturePath = fileURLToPath(new URL('./fixtures/create-auth-users.php', import.meta.url));
  const recoveryFixture = JSON.parse(execFileSync('php', [recoveryFixturePath, '--contact-recovery'], { encoding: 'utf8' }));
  const recoveryCount = () => JSON.parse(execFileSync('php', [recoveryFixturePath, '--contact-recovery-status', recoveryFixture.id], { encoding: 'utf8' })).tasks;
  expect(recoveryCount()).toBe(0);

  await page.goto('/login');
  await page.locator('input[type=email]').fill(fixture.email);
  await page.locator('input[type=password]').fill(fixture.password);
  await page.locator('button[type=submit]').first().click();
  await page.waitForURL(url => url.pathname !== '/login');
  await page.goto('/admin?tab=tasks');

  const inbox = page.getByRole('region', { name: 'Concierge Inquiry Inbox' });
  // A GET /admin (including the post-login redirect) and reload must not
  // create business tasks. The explicit recovery action is the write.
  expect(recoveryCount()).toBe(0);
  await page.reload();
  expect(recoveryCount()).toBe(0);
  await page.getByRole('button', { name: 'Recover pending tasks', exact: true }).click();
  await expect.poll(recoveryCount).toBe(1);
  await page.reload();
  expect(recoveryCount()).toBe(1);

  const firstCard = inbox.getByRole('article').filter({ hasText: first });
  const secondCard = inbox.getByRole('article').filter({ hasText: second });
  await expect(firstCard).toBeVisible();
  await expect(secondCard).toBeVisible();
  await firstCard.getByRole('button', { name: 'Mark contacted: ' + name + ', ' + first, exact: true }).click();
  await expect(firstCard).toHaveCount(0);
  await expect(secondCard).toBeVisible();
  await page.reload();
  await expect(firstCard).toHaveCount(0);
  await expect(secondCard).toBeVisible();

  await inbox.getByLabel('Inquiry status').selectOption('CONTACTED');
  await expect(firstCard).toBeVisible();
  await expect(secondCard).toHaveCount(0);
  await firstCard.getByRole('button', { name: 'Resolve inquiry: ' + first, exact: true }).click();
  await expect(firstCard).toHaveCount(0);
  await page.reload();
  await inbox.getByLabel('Inquiry status').selectOption('RESOLVED');
  await expect(firstCard).toBeVisible();
  await expect(firstCard.getByText('RESOLVED', { exact: true })).toBeVisible();
});
