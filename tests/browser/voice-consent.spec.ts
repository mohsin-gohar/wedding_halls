import { expect, test } from '@playwright/test';
import { execFileSync } from 'node:child_process';
import { fileURLToPath } from 'node:url';

test.use({
  permissions: ['microphone'],
  launchOptions: { args: ['--use-fake-device-for-media-stream', '--use-fake-ui-for-media-stream'] },
});

function snapshot(): { voiceRows: number; temporaryFiles: number; privateVoiceFiles: number; publicVoiceFiles: number } {
  return JSON.parse(execFileSync('php', [fileURLToPath(new URL('./fixtures/voice-qa-snapshot.php', import.meta.url))], { encoding: 'utf8' }));
}

test('synthetic microphone Cancel sends nothing; explicit Send stores private audio only', async ({ page, browser, baseURL }) => {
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

  await page.goto('/concierge');
  await page.getByRole('link', { name: /Back to Venue/i }).click();
  const widget = page.locator('#venue-concierge-chat-widget');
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
  await expect(audio).toHaveCount(1);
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
