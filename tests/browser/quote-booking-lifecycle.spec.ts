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

test('customer quote request becomes a completed service booking through vendor and customer clicks', async ({ browser, baseURL }) => {
  const fixture: { vendor: Credentials; customer: Credentials; slug: string; date: string } =
    JSON.parse(execFileSync('php', [
      fileURLToPath(new URL('./fixtures/create-auth-users.php', import.meta.url)), '--quote-lifecycle',
    ], { encoding: 'utf8' }));
  const title = 'Browser quote lifecycle ' + fixture.slug;
  const proposal = 'Synthetic catering with six service staff and a buffet for 120 guests.';
  const customerContext = await browser.newContext({ baseURL, viewport: { width: 390, height: 844 } });
  const vendorContext = await browser.newContext({ baseURL });
  const errors: string[] = [];
  const origin = new URL(baseURL!).origin;

  try {
    for (const context of [vendorContext, customerContext]) {
      await context.route('**/*', route => new URL(route.request().url()).origin === origin ? route.continue() : route.abort());
    }
    const customer = await customerContext.newPage();
    const vendor = await vendorContext.newPage();
    for (const page of [customer, vendor]) {
      page.on('pageerror', error => errors.push(error.message));
      page.on('console', message => {
        if (/expression error|failed to parse parameters/i.test(message.text())) errors.push(message.text());
      });
      page.on('response', response => {
        if (response.status() >= 500) errors.push(new URL(response.url()).pathname + ': ' + response.status());
      });
    }

    await login(customer, fixture.customer);
    await customer.goto('/vendor/' + fixture.slug + '/request-quote');
    await customer.locator('#quote-event-name').fill(title);
    await customer.locator('#quote-event-date').fill(fixture.date);
    await customer.locator('#quote-guests').fill('120');
    await customer.getByRole('button', { name: 'Send Quote Request' }).click();
    await expect(customer.getByRole('heading', { name: 'Request Sent!' })).toBeVisible();

    await login(vendor, fixture.vendor);
    await vendor.goto('/vendor/quotes');
    const quote = vendor.locator('article').filter({ hasText: title });
    await quote.getByRole('button', { name: 'Submit quotation' }).click();
    const dialog = vendor.getByRole('dialog', { name: 'Submit Quotation' });
    await dialog.getByLabel('Bid amount (PKR)').fill('180000');
    await dialog.getByLabel('Proposal details').fill(proposal);
    await dialog.getByRole('button', { name: 'Submit Quotation' }).click();
    await expect(vendor.getByText('Quotation submitted successfully.')).toBeVisible();

    await customer.goto('/customer/dashboard');
    await customer.getByRole('button', { name: /My Quotes & Services/ }).click();
    await expect(customer.getByText(proposal, { exact: true })).toBeVisible();
    await customer.getByRole('button', { name: 'Accept This Quote' }).click();
    await expect(customer.getByText('Quotation accepted — your service booking has been created.')).toBeVisible();

    await vendor.goto('/vendor/bookings');
    const booking = vendor.locator('article').filter({ has: vendor.getByRole('heading', { name: title, exact: true }) });
    await expect(booking.getByText('ACCEPTED', { exact: true })).toBeVisible();
    for (const [action, state] of [
      ['Confirm booking', 'CONFIRMED'], ['Start event', 'IN_PROGRESS'], ['Mark completed', 'COMPLETED'],
    ]) {
      await booking.getByRole('button', { name: action, exact: true }).click();
      await expect(booking.getByText(state, { exact: true })).toBeVisible();
      await vendor.reload();
      await expect(booking.getByText(state, { exact: true })).toBeVisible();
    }
    expect(errors).toEqual([]);
  } finally {
    await customerContext.close();
    await vendorContext.close();
  }
});
