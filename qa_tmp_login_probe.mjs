import { chromium } from '@playwright/test';

const browser = await chromium.launch({ headless: true });
const ctx = await browser.newContext({ viewport: { width: 1440, height: 900 } });
const page = await ctx.newPage();
const errs = [];
page.on('console', m => { if (m.type() === 'error') errs.push('console: ' + m.text().slice(0, 300)); });
page.on('pageerror', e => errs.push('pageerror: ' + String(e).slice(0, 300)));
page.on('requestfailed', r => errs.push('reqfail: ' + r.url().slice(0, 200) + ' ' + r.failure()?.errorText));

for (const url of ['/', '/login', '/customer/login']) {
  const resp = await page.goto('http://127.0.0.1:8000' + url, { waitUntil: 'networkidle' });
  console.log('\n=== ' + url + ' STATUS=' + resp?.status() + ' TITLE=' + (await page.title()));
  const inputs = await page.locator('input,select,textarea,button').evaluateAll(els => els.map(e => ({
    tag: e.tagName, type: e.getAttribute('type'), name: e.getAttribute('name'),
    id: e.id, placeholder: e.getAttribute('placeholder'), wire: e.getAttribute('wire:model'),
    text: (e.innerText || e.value || '').trim().slice(0, 80),
  })));
  console.log(JSON.stringify(inputs, null, 1));
  const links = await page.locator('a[href]').evaluateAll(els => els.map(e => (e.innerText || '').trim().replace(/\s+/g,' ').slice(0,40) + ' -> ' + e.getAttribute('href')));
  console.log('LINKS=' + JSON.stringify(links.slice(0, 60)));
}
console.log('\nERRS=' + JSON.stringify(errs.slice(0, 40), null, 1));
await browser.close();
