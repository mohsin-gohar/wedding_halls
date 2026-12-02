import { chromium } from '@playwright/test';
import fs from 'fs';
import path from 'path';

const BASE = 'http://127.0.0.1:8000';
const OUT = path.join(process.env.LOCALAPPDATA || 'C:\\Users\\mohsi\\AppData\\Local', 'Temp', 'opencode');
const ids = JSON.parse(fs.readFileSync(path.join(OUT, 'qa_ids.json'), 'utf8').replace(/^\uFEFF/, ''));
const SHOTS = path.join(process.cwd(), 'test-results', 'qa-shots');
fs.mkdirSync(SHOTS, { recursive: true });

const PUBLIC = [
  '/', '/venues', '/marketplace', '/vendors', '/services', '/about', '/contact',
  '/faqs', '/gallery', '/menus', '/packages', '/check-availability', '/availability',
  '/rsvp', '/concierge', '/policies/terms', '/policies/privacy', '/policies/cancellation',
  '/privacy', '/terms', '/cancellation', '/refund', '/login', '/register',
  '/customer/login', '/customer/register', '/password/forgot', '/password/reset',
  '/verify/email', `/vendor/lens-and-lantern-studio`, `/vendor/lens-and-lantern-studio/book`,
  `/vendor/lens-and-lantern-studio/request-quote`, `/site/lens-and-lantern-studio`,
  `/venues/${ids.venueA}`, `/hall/${ids.hallA}`, `/hall/${ids.hallA}/chat`,
  '/ready', '/robots.txt', '/sitemap.xml',
];

const CORE = ['/dashboard', '/calendar', '/notifications', '/account/support'];
const OWNER = [...CORE, '/catering-packages', '/hall/media', '/inventory', '/kitchen-kots',
  '/utility-fuel', '/expenses', '/seating-planner', '/staff', '/staff/attendance',
  '/staff/attendance/calendar', '/staff/payroll', '/whatsapp-rsvps',
  '/documents/agreement/' + ids.bookingA, '/documents/invoice/' + ids.bookingA,
  '/documents/quotation/' + ids.bookingA, '/documents/kot/' + ids.bookingA,
  '/documents/receipt/' + ids.paymentA,
  '/reports/bookings.csv', '/reports/payments.csv'];
const ADMIN = ['/admin', '/admin/dashboard', '/admin/categories', '/admin/vendor-payouts',
  '/dashboard', '/notifications', '/account/support', '/account/api-tokens',
  '/documents/invoice/' + ids.bookingA, '/reports/bookings.csv'];
const MANAGER = [...CORE, '/catering-packages', '/hall/media', '/inventory', '/kitchen-kots',
  '/seating-planner', '/staff', '/staff/attendance', '/whatsapp-rsvps',
  '/documents/agreement/' + ids.bookingA];
const ACCOUNTANT = [...CORE, '/expenses', '/staff/payroll', '/reports/bookings.csv',
  '/reports/payments.csv', '/documents/invoice/' + ids.bookingA,
  '/documents/receipt/' + ids.paymentA, '/vendor/finance'];
const HR = [...CORE, '/staff', '/staff/attendance', '/staff/attendance/calendar',
  '/staff/payroll', '/documents/salary-slip/' + ids.paymentA];
const STAFF = [...CORE, '/kitchen-kots', '/seating-planner', '/hall/media', '/staff/attendance'];
const CHEF = [...CORE, '/kitchen-kots', '/inventory', '/utility-fuel', '/hall/media'];
const FRONTDESK = [...CORE, '/catering-packages', '/hall/media', '/seating-planner',
  '/whatsapp-rsvps', '/documents/agreement/' + ids.bookingA];
const VENDOR = [...CORE, '/vendor/dashboard', '/vendor/dashboard/photography',
  '/vendor/dashboard/catering', '/vendor/dashboard/decoration',
  '/vendor/dashboard/beauty-bridal', '/vendor/dashboard/wedding-planners',
  '/vendor/bookings', '/vendor/finance', '/vendor/locations', '/vendor/portfolio',
  '/vendor/quotes', '/vendor/services'];
const CUSTOMER = ['/customer/dashboard', '/customer/bookings', '/customer/events',
  '/notifications', '/account/support', '/account/api-tokens'];
const PROBES = ['/admin', '/admin/vendor-payouts', '/staff/payroll',
  '/documents/invoice/' + ids.bookingA, '/reports/payments.csv', '/vendor/finance'];

const PERSONAS = {
  guest:      { email: null, password: null, routes: PUBLIC },
  superadmin: { email: 'admin@riwajgrand.pk', password: 'admin1235', routes: [...ADMIN, ...PROBES] },
  ownerA:     { email: 'owner@riwajgrand.pk', password: 'password', routes: [...OWNER, ...PROBES] },
  managerA:   { email: 'manager@riwajgrand.pk', password: 'password', routes: [...MANAGER, ...PROBES] },
  accountantA:{ email: 'accountant@riwajgrand.pk', password: 'password', routes: [...ACCOUNTANT, ...PROBES] },
  hrA:        { email: 'hr@riwajgrand.pk', password: 'password', routes: [...HR, ...PROBES] },
  staffA:     { email: 'staff@riwajgrand.pk', password: 'password', routes: [...STAFF, ...PROBES] },
  chef:       { email: 'chef@riwajgrand.pk', password: 'password', routes: [...CHEF, ...PROBES] },
  frontdesk:  { email: 'reception@riwajgrand.pk', password: 'password', routes: [...FRONTDESK, ...PROBES] },
  vendorA:    { email: 'photographer@riwajgrand.pk', password: 'password', routes: [...VENDOR, ...PROBES] },
  customer:   { email: 'customer@example.com', password: 'password', routes: [...CUSTOMER, ...PROBES] },
  ownerB:     { email: 'owner@noorbanquet.pk', password: 'password', routes: [...PROBES, '/documents/invoice/' + ids.bookingB] },
  pending:    { email: 'pending@riwajgrand.pk', password: 'password', routes: ['/login', '/dashboard'] },
  suspended:  { email: 'suspended@riwajgrand.pk', password: 'password', routes: ['/login', '/dashboard'] },
  blocked:    { email: 'blocked@riwajgrand.pk', password: 'password', routes: ['/login', '/dashboard'] },
};

const role = process.argv[2] || 'guest';
const persona = PERSONAS[role];
if (!persona) { console.error('Unknown role ' + role); process.exit(1); }

const browser = await chromium.launch({ headless: true });
const ctx = await browser.newContext({ viewport: { width: 1440, height: 900 }, ignoreHTTPSErrors: true });
const page = await ctx.newPage();
let seqErrors = [];
page.on('console', m => { if (m.type() === 'error') seqErrors.push('CONSOLE ' + m.text().slice(0, 400)); });
page.on('pageerror', e => seqErrors.push('PAGEERROR ' + String(e).slice(0, 400)));
page.on('response', r => { if (r.status() >= 400) seqErrors.push('HTTP' + r.status() + ' ' + r.url().slice(0, 220)); });
page.on('requestfailed', r => seqErrors.push('REQFAIL ' + r.url().slice(0, 180) + ' :: ' + (r.failure()?.errorText || '')));

let loginInfo = { ok: false, note: '' };
if (persona.email) {
  await page.goto(BASE + '/login', { waitUntil: 'domcontentloaded', timeout: 25000 }).catch(() => {});
  await page.fill('input[name=email]', persona.email);
  await page.fill('input[name=password]', persona.password);
  await Promise.all([
    page.waitForURL(u => !u.toString().endsWith('/login'), { timeout: 15000 }).catch(() => null),
    page.click('button:has-text("SIGN IN")'),
  ]);
  await page.waitForTimeout(1200);
  loginInfo.finalUrl = page.url();
  loginInfo.ok = !page.url().endsWith('/login');
  loginInfo.note = (await page.locator('body').innerText()).replace(/\s+/g,' ').slice(0, 200);
}

const results = [];
for (const route of persona.routes) {
  seqErrors = [];
  let rec = { route, status: null, finalUrl: '', title: '', h1: '', textLen: 0, overflow: null,
              buttons: 0, links: 0, inputs: 0, errors: [], shot: null };
  try {
    const isDownload = /\.(csv|pdf)$/i.test(route) || route.includes('/reports/');
    if (isDownload) {
      const [dl] = await Promise.all([
        page.waitForEvent('download', { timeout: 15000 }).catch(() => null),
        page.goto(BASE + route, { waitUntil: 'commit', timeout: 25000 }).catch(e => e),
      ]);
      if (dl) {
        rec.status = 200;
        rec.finalUrl = BASE + route;
        rec.title = await dl.suggestedFilename();
        rec.h1 = '[DOWNLOAD]';
        rec.textLen = 0;
      } else {
        rec.status = null;
        rec.finalUrl = page.url();
        rec.h1 = '[NO DOWNLOAD]';
        rec.textLen = (await page.locator('body').innerText().catch(()=>'')).length;
      }
    } else {
      const resp = await page.goto(BASE + route, { waitUntil: 'domcontentloaded', timeout: 25000 });
      rec.status = resp?.status() ?? null;
      await page.waitForTimeout(900);
      rec.finalUrl = page.url();
      rec.title = await page.title();
      rec.h1 = (await page.locator('h1').first().innerText().catch(() => '')).replace(/\s+/g, ' ').slice(0, 120);
      rec.textLen = (await page.locator('body').innerText()).length;
      rec.overflow = await page.evaluate(() => document.documentElement.scrollWidth - document.documentElement.clientWidth);
      rec.buttons = await page.locator('button').count();
      rec.links = await page.locator('a[href]').count();
      rec.inputs = await page.locator('input,select,textarea').count();
      const slug = route.replace(/[^a-zA-Z0-9]+/g, '_').replace(/^_|_$/g, '').slice(0, 70);
      const shotPath = path.join(SHOTS, role + '__' + slug + '.png');
      await page.screenshot({ path: shotPath, fullPage: true, animations: 'disabled', timeout: 20000 }).catch(() => {});
      rec.shot = path.relative(process.cwd(), shotPath);
    }
    rec.errors = [...seqErrors];
  } catch (e) {
    rec.errors = [...seqErrors, 'NAVFAIL ' + String(e).slice(0, 300)];
  }
  results.push(rec);
  console.log(`${role.padEnd(12)} ${String(rec.status).padEnd(4)} ov=${String(rec.overflow).padEnd(4)} btn=${String(rec.buttons).padEnd(3)} err=${rec.errors.length} ${route} -> ${rec.finalUrl.replace(BASE,'')} | ${rec.h1.slice(0,45)}`);
}

const outFile = path.join(OUT, `qa_walk_${role}.json`);
fs.writeFileSync(outFile, JSON.stringify({ role, loginInfo, results }, null, 2));
console.log(`\nSAVED ${outFile} | LOGIN=${JSON.stringify(loginInfo)}`);
await browser.close();
