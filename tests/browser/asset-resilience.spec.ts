import { expect, test } from '@playwright/test';

test('public typography is local and a failed listing image uses the local fallback once', async ({ page }) => {
  const fonts: URL[] = [];
  const remoteFontRequests: URL[] = [];
  page.on('request', request => {
    const url = new URL(request.url());
    if (request.resourceType() === 'font') fonts.push(url);
    if (['fonts.googleapis.com', 'fonts.gstatic.com'].includes(url.hostname)) remoteFontRequests.push(url);
  });

  const attempts: string[] = [];
  await page.route('**/qa-missing-listing-photo.png', route => {
    attempts.push(route.request().url());
    return route.fulfill({ status: 404 });
  });
  await page.route('https://images.unsplash.com/**', route => route.abort('failed'));
  await page.setViewportSize({ width: 390, height: 844 });
  await page.goto('/', { waitUntil: 'domcontentloaded' });
  expect(await page.evaluate(async () => {
    const faces = await document.fonts.load('italic 500 18px "Playfair Display Variable"');
    return faces.some(face => face.status === 'loaded');
  })).toBe(true);
  expect(fonts.some(url => url.origin === new URL(page.url()).origin && /\.woff2$/.test(url.pathname))).toBe(true);
  expect(remoteFontRequests).toEqual([]);

  // Inject fixture bytes after the asset bundle initializes. A deliberately
  // missing same-origin image tests the listing fallback without a CDN.
  await page.evaluate(() => {
    const image = document.createElement('img');
    image.id = 'broken-listing-fixture';
    image.setAttribute('data-use-venue-image-fallback', '');
    image.alt = 'Synthetic venue photo';
    image.src = '/qa-missing-listing-photo.png';
    document.body.append(image);
  });
  const fallback = page.locator('#broken-listing-fixture');
  await expect(fallback).toHaveAttribute('data-venue-image-fallback', 'applied');
  await expect(fallback).toHaveAttribute('alt', 'Photo unavailable');
  await expect(fallback).toHaveAttribute('src', /venue-image-unavailable/);
  await expect.poll(() => fallback.evaluate((image: HTMLImageElement) => image.naturalWidth)).toBeGreaterThan(0);
  expect(attempts).toHaveLength(1);
});
