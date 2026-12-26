import { expect, test } from '@playwright/test';
import { execFileSync } from 'node:child_process';
import { fileURLToPath } from 'node:url';

test.use({
  permissions: ['microphone'],
  serviceWorkers: 'block',
  launchOptions: { executablePath: process.env.RIWAJ_QA_CHROMIUM_EXECUTABLE, args: ['--use-fake-device-for-media-stream', '--use-fake-ui-for-media-stream', '--no-sandbox'] },
});

function snapshot(): { voiceRows: number; temporaryFiles: number; privateVoiceFiles: number; publicVoiceFiles: number } {
  return JSON.parse(execFileSync('php', [fileURLToPath(new URL('./fixtures/voice-qa-snapshot.php', import.meta.url))], { encoding: 'utf8' }));
}

const expectScannerRejection = process.env.RIWAJ_QA_EXPECT_SCAN_REJECTION === '1';

test(expectScannerRejection ? 'synthetic microphone Send is visibly rejected with no retained media when scanner is disabled' : 'synthetic microphone Cancel sends nothing; explicit Send stores private audio only', async ({ page, browser, baseURL }) => {
  const origin = new URL(baseURL!);
  expect(['127.0.0.1', 'localhost', '[::1]']).toContain(origin.hostname);
  const before = snapshot(); // also refuses a non-isolated database or unsafe temp disk
  await page.context().route('**/*', route => new URL(route.request().url()).origin === origin.origin ? route.continue() : route.abort());
  let uploads = 0;
  const errors: string[] = [];
  page.on('request', request => {
    if (request.method() === 'POST' && /\/upload-file$/.test(new URL(request.url()).pathname)) uploads++;
  });
  page.on('pageerror', error => errors.push(error.message));
  page.on('dialog', async dialog => {
    errors.push(dialog.message());
    await dialog.dismiss();
  });

  // The platform concierge is intentionally independent of venue inventory.
  await page.goto('/concierge');
  await expect(page).toHaveURL(/\/contact\?chat=1$/);
  // Voice consent belongs to the specific seeded venue, not the platform chat.
  await page.goto('/venues/the-royal-ballroom/chat');
  await page.getByRole('link', { name: /Back to Venue/i }).click();
  await expect(page).toHaveURL(/\/hall\/the-royal-ballroom$/);
  const widget = page.locator('#venue-concierge-chat-widget');
  await page.waitForFunction(() => {
    const id = document.getElementById('venue-concierge-chat-widget')?.getAttribute('wire:id');
    return Boolean(id && (window as any).Livewire?.find(id));
  });
  await widget.getByRole('button', { name: /Ask .* Concierge/i }).click();
  const record = widget.getByRole('button', { name: 'Record voice note' });
  const cancel = widget.getByRole('button', { name: 'Cancel', exact: true });
  const send = widget.getByRole('button', { name: /Send Voice/i });

  await record.click();
  await expect(cancel).toBeVisible();
  await expect(widget.getByText('00:01', { exact: true })).toBeVisible();
  await cancel.click();
  await expect(record).toBeVisible();
  // A late MediaRecorder onstop must not release final chunks.
  await page.waitForTimeout(300);
  expect(uploads).toBe(0);
  expect(snapshot()).toEqual(before);

  await record.click();
  await expect(send).toBeVisible();
  await expect(widget.getByText('00:01', { exact: true })).toBeVisible();
  await send.click();
  const audio = widget.locator('audio');
  if (expectScannerRejection) {
    await expect(widget.getByRole('alert')).toContainText('File scanning is temporarily unavailable.');
    await expect(record).toBeVisible();
    expect(uploads).toBe(1);
    expect(snapshot()).toEqual(before);
    expect(errors).toEqual([]);
    return;
  }
  try {
    await expect(audio).toHaveCount(1);
  } catch (error) {
    const alerts = await widget.getByRole('alert').allTextContents();
    throw new Error(`Synthetic voice Send failed: uploads=${uploads}; alerts=${JSON.stringify(alerts)}; browserErrors=${JSON.stringify(errors)}`, { cause: error });
  }
  await expect(record).toBeVisible();
  expect(uploads).toBe(1);
  expect(snapshot()).toEqual({ ...before, voiceRows: before.voiceRows + 1, privateVoiceFiles: before.privateVoiceFiles + 1 });
  const source = await audio.getAttribute('src');
  expect(source).toMatch(/\/hall-chat\/voice\/[\w-]+$/);
  const accepted = await page.request.get(source!);
  expect(accepted.status()).toBe(200);
  expect(accepted.headers()['content-type']).toMatch(/^audio\//);
  expect(accepted.headers()['cache-control']).toContain('no-store');
  const stranger = await browser.newContext({ baseURL });
  try {
    expect((await stranger.request.get(source!)).status()).toBe(404);
  } finally {
    await stranger.close();
  }
  expect(errors).toEqual([]);
});
