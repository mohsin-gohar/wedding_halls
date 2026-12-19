import { expect, test } from '@playwright/test';

test('mobile shoppers can select, compare and revise their vendor shortlist', async ({ page }) => {
  await page.setViewportSize({ width: 390, height: 844 });
  await page.route('https://images.unsplash.com/**', route => route.abort());
  await page.goto('/vendors', { waitUntil: 'domcontentloaded' });

  const toggles = page.getByRole('button', { name: /^Compare / });
  const first = toggles.nth(0);
  const second = toggles.nth(1);
  const firstName = (await first.getAttribute('aria-label'))!.replace(/^Compare /, '');
  const secondName = (await second.getAttribute('aria-label'))!.replace(/^Compare /, '');

  await first.click();
  await expect(first).toHaveAttribute('aria-pressed', 'true');
  await expect(page.getByText('Select one more vendor to compare.')).toBeVisible();
  await second.click();
  await expect(second).toHaveAttribute('aria-pressed', 'true');
  await expect(page.getByText('2 of 4 vendors selected')).toBeVisible();
  await page.getByRole('link', { name: 'Compare selected' }).click();

  await expect(page.getByRole('heading', { name: 'Compare Vendors' })).toBeVisible();
  await expect(page.getByRole('columnheader').getByRole('link', { name: firstName, exact: true })).toBeVisible();
  await expect(page.getByRole('columnheader').getByRole('link', { name: secondName, exact: true })).toBeVisible();
  expect(await page.evaluate(() => document.documentElement.scrollWidth)).toBeLessThanOrEqual(390);

  await page.getByRole('link', { name: 'Change selected vendors' }).click();
  await expect(page.getByText('2 of 4 vendors selected')).toBeVisible();
  await page.getByRole('link', { name: 'Clear selection' }).click();
  await expect(page.getByRole('link', { name: 'Compare selected' })).toHaveCount(0);
});
