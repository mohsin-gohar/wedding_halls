import { expect, test } from '@playwright/test';
import { readFileSync } from 'node:fs';

test('optional Turnstile widget synchronizes native and Livewire tokens and resets', async ({ page }) => {
  await page.setContent('<div wire:id="test-component"><form><div data-turnstile data-sitekey="public-fixture" data-action="login"><div data-turnstile-widget></div><input type="hidden" name="turnstile_token" data-turnstile-token></div><button>Submit</button></form></div>');
  await page.evaluate(() => {
    window.mockCalls = [];
    window.Livewire = { find: id => ({
      $set: (field, value, live) => window.mockCalls.push([id, field, value, live])
    }) };
    window.turnstile = {
      render: (element, options) => { window.mockOptions = options; return 'test-id'; },
      reset: id => window.mockCalls.push(['reset', id]),
      remove: id => window.mockCalls.push(['remove', id]),
    };
  });
  await page.addScriptTag({ content: readFileSync('public/js/turnstile.js', 'utf8') });
  await expect.poll(() => page.evaluate(() => window.mockOptions?.action)).toBe('login');
  await page.evaluate(() => window.mockOptions.callback('synthetic-token'));
  await expect(page.locator('[data-turnstile-token]')).toHaveValue('synthetic-token');
  expect(await page.evaluate(() => window.mockCalls.at(-1))).toEqual(['test-component', 'turnstileToken', 'synthetic-token', false]);
  await page.evaluate(() => window.mockOptions['expired-callback']());
  await expect(page.locator('[data-turnstile-token]')).toHaveValue('');
  await page.evaluate(() => window.mockOptions.callback('new-synthetic-token'));
  await page.evaluate(() => document.querySelector('[wire\\:id]').dispatchEvent(new CustomEvent('turnstile-reset', { bubbles: true })));
  await expect(page.locator('[data-turnstile-token]')).toHaveValue('');
  expect(await page.evaluate(() => window.mockCalls.at(-1))).toEqual(['reset', 'test-id']);
});
