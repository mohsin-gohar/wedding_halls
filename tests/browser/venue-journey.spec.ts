import { test, expect } from '@playwright/test';

test.describe('Public venue journeys', () => {
  test('mobile home directs visitors to venue search without hidden defaults', async ({ page }) => {
    await page.setViewportSize({ width: 390, height: 844 });
    await page.emulateMedia({ reducedMotion: 'reduce' });
    await page.goto('/', { waitUntil: 'domcontentloaded' });

    await expect(page.getByRole('heading', { level: 1 })).toContainText('worthy of your wedding');
    const heroImage = page.locator('section[aria-labelledby="riwaj-home-heading"] img');
    await expect(heroImage).toHaveCount(1);
    await expect.poll(() => heroImage.evaluate((img: HTMLImageElement) => img.naturalWidth)).toBeGreaterThan(0);
    await expect(page.getByRole('link', { name: 'Browse event vendors' })).toHaveAttribute('href', /\/vendors$/);
    await page.getByRole('link', { name: 'Find a venue', exact: true }).click();

    const venueSearch = page.getByRole('region', { name: 'Search wedding venues' });
    await expect(venueSearch.getByLabel('City', { exact: true })).toHaveValue('All');
    await expect(venueSearch.getByLabel('Event Date')).toHaveValue('');
    await expect(venueSearch.getByLabel('Guest Count')).toHaveValue('');
    await venueSearch.getByLabel('City', { exact: true }).selectOption('Karachi');
    await venueSearch.getByLabel('Guest Count').selectOption('250');
    await venueSearch.getByRole('button', { name: 'Search Halls' }).click();

    await expect(page).toHaveURL(url => url.pathname === '/venues'
      && url.searchParams.get('city') === 'Karachi'
      && url.searchParams.get('guests') === '250');
    await expect(page.locator('main')).toBeVisible();
  });

  test('global notice starts closed and supports keyboard dismissal', async ({ page }) => {
    await page.goto('/', { waitUntil: 'domcontentloaded' });
    const notice = page.getByRole('dialog', { name: 'Availability notice' });
    await page.waitForFunction(() => typeof (window as any).luxuryAlert === 'function');
    await expect(page.getByRole('dialog')).toHaveCount(0);
    const trigger = page.getByRole('link', { name: 'Find a venue', exact: true });
    await trigger.focus();
    await page.evaluate(() => {
      // A slow first paint must not race the transfer of keyboard focus.
      const raf = window.requestAnimationFrame.bind(window);
      window.requestAnimationFrame = (callback) => window.setTimeout(() => raf(callback), 100);
      window.dispatchEvent(new CustomEvent('luxury-alert', { detail: {
        title: 'Availability notice', message: 'Please choose another date.', confirmText: 'Choose date',
        showCancel: true,
      } }));
      window.setTimeout(() => { window.requestAnimationFrame = raf; }, 150);
    });
    await expect(notice).toBeVisible();
    await expect(notice.getByText('Please choose another date.')).toBeVisible();
    await expect(notice.getByRole('button', { name: 'Choose date' })).toBeFocused();
    await expect(notice.getByRole('button', { name: 'Cancel' })).toBeVisible();
    await page.keyboard.press('Tab');
    await expect(notice.getByRole('button', { name: 'Cancel' })).toBeFocused();
    await page.keyboard.press('Escape');
    await expect(notice).toBeHidden();
    await expect(trigger).toBeFocused();
  });

  test('a mobile reservation retains its current draft but starts fresh after reopen', async ({ page }) => {
    await page.setViewportSize({ width: 390, height: 720 });
    await page.goto('/check-availability', { waitUntil: 'domcontentloaded' });
    const reserve = page.getByRole('button', { name: /Available.*Reserve/i })
      .and(page.locator('button[onclick*="AFTERNOON"]')).first();
    const source = await reserve.getAttribute('onclick');
    const date = source?.match(/event_date:\s*['"]([0-9-]+)['"]/)?.[1];
    const hall = source?.match(/hall_id:\s*['"]([0-9a-f-]+)['"]/i)?.[1];
    expect(date).toBeTruthy();
    expect(hall).toBeTruthy();
    await reserve.click();

    const wizard = page.getByRole('dialog', { name: 'Walk-in Reservation Wizard' });
    await expect(wizard).toBeVisible();
    await expect(wizard.getByLabel('Event Date')).toHaveValue(date!);
    await expect(wizard.getByLabel('Select Banquet Hall')).toHaveValue(hall!);
    await expect(wizard.getByRole('radio', { name: /^Afternoon/i })).toBeChecked();
    await wizard.getByRole('button', { name: /Next: Host Details/ }).click();
    const name = wizard.getByPlaceholder('Chaudhry Muhammad Tariq');
    const phone = wizard.getByPlaceholder('03001234567', { exact: true });
    const email = wizard.getByPlaceholder('client@example.com');
    await name.fill('Synthetic Draft Guest');
    await phone.fill('03000000000');
    await email.fill('draft@example.test');

    await wizard.getByRole('button', { name: /Next: Catering/ }).click();
    await expect(wizard.getByText('Catering Package', { exact: true })).toBeVisible();
    await wizard.getByRole('button', { name: /Back/ }).click();
    await expect(email).toHaveValue('draft@example.test');

    await wizard.getByRole('button', { name: 'Close reservation wizard' }).click();
    await expect(wizard).toBeHidden();
    await reserve.click();
    await expect(wizard.getByLabel('Event Date')).toHaveValue(date!);
    await expect(wizard.getByLabel('Select Banquet Hall')).toHaveValue(hall!);
    await expect(wizard.getByRole('radio', { name: /^Afternoon/i })).toBeChecked();
    await wizard.getByRole('button', { name: /Next: Host Details/ }).click();
    await expect(name).toHaveValue('');
    await expect(phone).toHaveValue('');
    await expect(email).toHaveValue('');
    await wizard.getByRole('button', { name: 'Close reservation wizard' }).click();
    await expect(wizard).toBeHidden();
  });
});
