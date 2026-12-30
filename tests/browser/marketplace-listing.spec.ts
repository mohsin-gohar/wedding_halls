import { expect, test, type Page } from '@playwright/test';
import { execFileSync } from 'node:child_process';
import { fileURLToPath } from 'node:url';

type Credentials = { email: string; password: string };

async function login(page: Page, credentials: Credentials) {
  await page.goto('/login');
  await page.locator('input[type=email]').fill(credentials.email);
  await page.locator('input[type=password]').fill(credentials.password);
  await page.locator('button[type=submit]').first().click();
  await page.waitForURL(url => url.pathname !== '/login');
}

test('owner requests and hides a directory listing; administrator publishes it', async ({ browser, page, baseURL }) => {
  const fixtures: { owner: Credentials; admin: Credentials; slug: string; name: string } = JSON.parse(execFileSync('php', [
    fileURLToPath(new URL('./fixtures/create-auth-users.php', import.meta.url)), '--listing',
  ], { encoding: 'utf8' }));
  const ownerContext = await browser.newContext({ baseURL, viewport: { width: 390, height: 844 } });
  const adminContext = await browser.newContext({ baseURL });
  const profile = '/vendor/' + fixtures.slug;
  const expectedOrigin = new URL(baseURL!).origin;

  try {
    for (const context of [ownerContext, adminContext, page.context()]) {
      await context.route('**/*', route => new URL(route.request().url()).origin === expectedOrigin ? route.continue() : route.abort());
    }
    const owner = await ownerContext.newPage();
    await login(owner, fixtures.owner);
    await owner.goto('/vendor/settings/listing');
    await expect(owner.getByRole('heading', { name: 'Not listed' })).toBeVisible();
    owner.once('dialog', dialog => dialog.accept());
    await owner.getByRole('button', { name: 'Give permission and request publication' }).press('Enter');
    await expect(owner.getByRole('heading', { name: 'Pending admin review' })).toBeVisible();
    expect((await page.request.get(profile)).status()).toBe(404);

    const admin = await adminContext.newPage();
    await login(admin, fixtures.admin);
    await admin.goto('/admin?tab=vendors');
    const row = admin.getByRole('row').filter({ hasText: fixtures.name });
    await expect(row).toBeVisible();
    admin.once('dialog', dialog => dialog.accept());
    await row.getByRole('button', { name: 'Publish listing', exact: true }).click();
    await expect(admin.getByText('Vendor directory listing published.')).toBeVisible();
    expect((await page.request.get(profile)).status()).toBe(200);

    await owner.reload();
    await expect(owner.getByRole('heading', { name: 'Published', exact: true })).toBeVisible();
    owner.once('dialog', dialog => dialog.accept());
    await owner.getByRole('button', { name: 'Hide directory listing' }).press('Enter');
    await expect(owner.getByRole('heading', { name: 'Not listed' })).toBeVisible();
    expect((await page.request.get(profile)).status()).toBe(404);
  } finally {
    await adminContext.close();
    await ownerContext.close();
  }
});
