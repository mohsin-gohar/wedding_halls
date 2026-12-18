import { expect, test } from '@playwright/test';

test('public typography is local and a missing stock photo has a branded fallback', async ({ page }) => {
  const fonts: URL[] = [];
  const remoteFontRequests: URL[] = [];
  page.on('request', request => {
    const url = new URL(request.url());
    if (request.resourceType() === 'font') fonts.push(url);
    if (['fonts.googleapis.com', 'fonts.gstatic.com'].includes(url.hostname)) remoteFontRequests.push(url);
  });
  await page.route('https://images.unsplash.com/**', route => route.abort('failed'));

  await page.goto('/', { waitUntil: 'domcontentloaded' });
  expect(await page.evaluate(async () => {
    const faces = await document.fonts.load('italic 500 18px "Playfair Display Variable"');
    return faces.some(face => face.status === 'loaded');
  })).toBe(true);
  expect(fonts.some(url => url.origin === new URL(page.url()).origin && /\.woff2$/.test(url.pathname))).toBe(true);
  expect(remoteFontRequests).toEqual([]);

  await page.goto('/venues', { waitUntil: 'domcontentloaded' });
  const fallback = page.locator('img[data-venue-image-fallback="applied"]').first();
  await expect(fallback).toBeAttached();
  await expect.poll(() => fallback.evaluate((image: HTMLImageElement) => image.naturalWidth)).toBeGreaterThan(0);
  await expect(fallback).toHaveAttribute('src', /venue-image-unavailable/);
});
