import type { Page } from '@playwright/test';
import { fileURLToPath } from 'node:url';

// Only legacy demo seed image URLs are substituted. Tests for real image
// errors use deliberate missing same-origin URLs and are not routed here.
export async function keepDemoPhotosLocal(page: Page) {
  const fixture = fileURLToPath(new URL('../../../public/images/riwaj-home-hero-640.webp', import.meta.url));
  await page.route('https://images.unsplash.com/**', route => route.fulfill({ path: fixture, contentType: 'image/webp' }));
}
