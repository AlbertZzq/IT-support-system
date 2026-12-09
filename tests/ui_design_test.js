const env = require('./test_env');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const { chromium } = require('playwright');
const base = env.base;
const accounts = {
  admin: ['admin@example.com', env.password('ADMIN'), 'Administrator'],
  technician: ['technician@example.com', env.password('TECH'), 'Technician'],
  requester: ['requester@example.com', env.password('REQUESTER'), 'Requester'],
};
const routes = {
  admin: ['admin/dashboard.php', 'admin/reports.php', 'admin/assets.php', 'admin/asset_detail.php?id=1', 'admin/ticket_detail.php?id=1', 'admin/assign_ticket.php?id=1'],
  technician: ['technician/dashboard.php', 'technician/ticket_detail.php?id=1'],
  requester: ['requester/dashboard.php', 'requester/ticket_detail.php?id=1', 'requester/submit_ticket.php'],
};
(async () => {
  const browser = await chromium.launch({ headless: true });
  const context = await browser.newContext();
  const artifacts = path.join(__dirname, 'artifacts', 'ui');
  fs.mkdirSync(artifacts, { recursive: true });
  try {
    for (const role of process.argv[2] ? [process.argv[2]] : Object.keys(accounts)) {
      const page = await context.newPage();
      const errors = [];
      page.on('pageerror', error => errors.push(error.message));
      await page.goto(`${base}/auth/login.php`);
      await page.fill('[name="email"]', accounts[role][0]);
      await page.fill('[name="password"]', accounts[role][1]);
      await Promise.all([page.waitForNavigation(), page.click('button[type="submit"]')]);
      const pages = process.argv[3] ? [process.argv[3]] : [...routes[role], `knowledge_base.php?role=${accounts[role][2]}`, `notifications.php?role=${accounts[role][2]}`];
      for (const route of pages) {
        for (const [width, height] of [[1366, 768], [1440, 900], [1920, 1080]]) {
          await page.setViewportSize({ width, height });
          const response = await page.goto(`${base}/${route}`);
          assert.equal(response.status(), 200, route);
          assert.ok(!(await page.content()).match(/Fatal error|Warning:|Parse error/), `PHP error: ${route}`);
          assert.ok(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth), `Page overflow: ${route} at ${width}`);
          const overflow = await page.locator('.table-wrap').evaluateAll(elements => elements.some(element => element.scrollWidth > element.clientWidth + 1));
          assert.equal(overflow, false, `Table requires scrolling: ${route} at ${width}`);
          if (width === 1440) await page.screenshot({ path: path.join(artifacts, `${role}-${route.replace(/[^a-z0-9]/gi, '-')}.png`) });
        }
      }
      await page.goto(`${base}/${role}/dashboard.php`);
      assert.ok((await page.locator('.topbar-user').innerText()).includes(accounts[role][2]));
      assert.equal(await page.locator('.sidebar-nav [aria-current="page"]').count(), 1);
      if (role !== 'admin') assert.equal(await page.locator('.sidebar-nav a[href*="/admin/"]').count(), 0);
      await page.locator('[data-sidebar-toggle]').click();
      assert.ok(await page.locator('body').evaluate(element => element.classList.contains('sidebar-collapsed')));
      await page.locator('[data-sidebar-toggle]').click();
      assert.equal(errors.length, 0, errors.join('\n'));
      console.log(`PASS: ${role} pages at 1366, 1440 and 1920; no PHP/JS errors or overflowing tables; role navigation and desktop menu`);
      await page.close();
    }
  } finally { await browser.close(); }
})().catch(error => { console.error(error); process.exitCode = 1; });
