'use strict';
// Opens the demo site in Chromium at phone, tablet and desktop widths and fails when something
// reaches past the edge, an accessibility rule is broken, a page has an error, or a menu or dialog misbehaves.
// It saves nothing. How to run it: docs/testing.md.
const { chromium } = require('playwright');
const { source: axe } = require('axe-core');

const base = process.env.UGG_URL || 'http://localhost:8080';
const password = process.env.UGG_PASSWORD;
const widths = [[320, 700], [390, 844], [820, 1100], [1024, 768], [1440, 900]];
const roles = ['chairman', 'treasurer', 'secretary', 'auditor', 'member'];
const problems = new Set();
let checked = 0;
if (!password) {
  console.error('Set UGG_PASSWORD to the demo password.');
  process.exit(2);
}

/** Everything wider than the window or than its own box. Runs in the page. */
function tooWide() {
  const width = document.documentElement.clientWidth;
  const found = document.documentElement.scrollWidth > width ? ['the page scrolls sideways'] : [];
  for (const e of document.querySelectorAll('body *')) {
    const box = e.getBoundingClientRect();
    if (!box.width || e.closest('svg, .visually-hidden, .skip, .user-name, .brand-name') || ['INPUT', 'SELECT', 'TEXTAREA'].includes(e.tagName)) continue;
    const name = `${e.tagName.toLowerCase()}.${e.className}`;
    if (box.right > width + 1) found.push(`${name} passes the edge`);
    if (getComputedStyle(e).display !== 'inline' && e.scrollWidth > e.clientWidth + 2) found.push(`${name} is too narrow for its content`);
  }
  return [...new Set(found)].slice(0, 3);
}

async function signIn(browser, role) {
  // Lets axe run in the page although the site's own policy blocks added scripts.
  const context = await browser.newContext({ bypassCSP: true, reducedMotion: 'reduce' });
  const page = await context.newPage();
  await page.goto(`${base}/login.php`);
  await page.fill('[name=login_identifier]', `demo.${role}`);
  await page.fill('[name=password]', password);
  await page.click('main button');
  await page.waitForURL(/dashboard/);
  return page;
}

const links = (page, selector) => page.$$eval(selector, (all) => all.map((a) => a.getAttribute('href')));

async function pagesFor(page) {
  await page.goto(`${base}/more.php`);
  const places = await links(page, '.menu-page a');
  const found = new Set(['/dashboard.php', '/more.php', '/notifications.php', '/search.php?q=nothing', '/account/index.php', '/account/password.php', ...places]);
  for (const place of places) {
    await page.goto(base + place);
    const kinds = new Set();
    for (const link of await links(page, 'main .data tbody a, main .page-actions a, .link-card')) {
      const kind = link.includes('report=') ? link : link.split('?')[0]; // One record of each kind is enough.
      if (!link.includes('format=') && !kinds.has(kind)) {
        kinds.add(kind);
        found.add(link);
      }
    }
  }
  return found;
}

async function layout(browser, role) {
  const page = await signIn(browser, role);
  page.on('pageerror', (e) => problems.add(`${role} ${page.url()}: ${e.message}`));
  page.on('console', (m) => m.type() === 'error' && problems.add(`${role} ${page.url()}: ${m.text()}`));
  for (const url of await pagesFor(page)) {
    const response = await page.goto(base + url);
    if (response.status() !== 200) {
      problems.add(`${role} ${url}: status ${response.status()}`);
      continue;
    }
    checked++;
    for (const [width, height] of widths) {
      await page.setViewportSize({ width, height });
      for (const problem of await page.evaluate(tooWide)) problems.add(`${width} px, ${role} ${url}: ${problem}`);
      if (width === 390 || width === 1440) {
        await page.evaluate(axe);
        const broken = await page.evaluate(() => window.axe.run({ runOnly: ['wcag2a', 'wcag2aa', 'wcag21aa', 'wcag22aa', 'best-practice'] })
          .then((r) => r.violations.map((v) => `${v.id}, ${v.nodes[0].html.slice(0, 100)}`)));
        broken.forEach((b) => problems.add(`${width} px, ${role} ${url}: ${b}`));
      }
    }
  }
}

const expect = (ok, what) => ok || problems.add(what);

async function behaviour(browser) {
  const page = await signIn(browser, 'chairman');
  await page.setViewportSize({ width: 390, height: 844 });
  await page.goto(`${base}/treasury/index.php`);
  await page.keyboard.press('Tab');
  expect(await page.evaluate(() => document.activeElement.className === 'skip' && document.activeElement.getBoundingClientRect().left >= 0), 'The first Tab does not show "Skip to content".');
  expect(!(await page.isVisible('#filters')), 'Filters are not folded on a phone.');
  await page.click('.filter-toggle');
  expect(await page.isVisible('#filters') && await page.getAttribute('.filter-toggle', 'aria-expanded') === 'true', 'The filter button does not open the filters.');
  for (const menu of ['.page-picker', '.user-menu']) {
    await page.focus(`${menu} summary`);
    await page.keyboard.press('Enter');
    expect(await page.$eval(menu, (m) => m.open), `${menu} does not open with the keyboard.`);
    expect((await page.evaluate(tooWide)).length === 0, `${menu} does not fit a phone.`);
    await page.keyboard.press('Escape');
    expect(await page.$eval(menu, (m) => !m.open && m.contains(document.activeElement)), `${menu} does not close with Escape.`);
  }
  await page.goto(`${base}/dashboard.php`);
  const waiting = await links(page, '.card-attention a');
  expect(waiting.length > 0, 'The demo data has nothing waiting for the chairman, so the dialog was not tried.');
  if (waiting.length) {
    await page.goto(base + waiting[0]);
    const form = 'form[data-confirm]:has([value=approve])';
    await page.focus(`${form} button`);
    await page.keyboard.press('Enter');
    expect(await page.isVisible('dialog[open]'), 'Approve does not ask first.');
    const box = await page.locator('dialog').boundingBox();
    expect(box.x >= 0 && box.x + box.width <= 390, 'The dialog does not fit a phone.');
    await page.evaluate(axe);
    const broken = await page.evaluate(() => window.axe.run('dialog').then((r) => r.violations.map((v) => v.id)));
    expect(!broken.length, `The dialog breaks ${broken}.`);
    await page.keyboard.press('Escape');
    expect(await page.locator('dialog').count() === 0 && await page.$eval(`${form} button`, (b) => b === document.activeElement), 'Escape does not return from the dialog to the button.');
    expect(await page.isVisible(form), 'The record changed although the dialog was cancelled.');
  }
}

(async () => {
  const browser = await chromium.launch();
  await Promise.all([...roles.map((role) => layout(browser, role)), behaviour(browser)]);
  await browser.close();
  problems.forEach((p) => console.log(p));
  console.log(`${checked} pages at ${widths.length} widths, ${problems.size} problems.`);
  process.exit(problems.size ? 1 : 0);
})();
