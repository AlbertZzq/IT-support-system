const env = require('./test_env');
const assert = require('node:assert/strict');
const { chromium } = require('playwright');
const base = env.base;
async function login(page, email, password) {
  await page.goto(`${base}/auth/login.php`);
  await page.fill('[name="email"]', email);
  await page.fill('[name="password"]', password);
  await Promise.all([page.waitForNavigation(), page.click('button[type="submit"]')]);
}
async function submit(page, locator) {
  await Promise.all([page.waitForNavigation(), locator.click()]);
}
(async () => {
  const browser = await chromium.launch();
  const context = await browser.newContext({ viewport: { width: 1440, height: 900 } });
  try {
    const admin = await context.newPage();
    await login(admin, 'admin@example.com', env.password('ADMIN'));
    const search = admin.locator('.topbar-search input');
    await search.fill('Office Wi-Fi');
    await Promise.all([admin.waitForNavigation(), search.press('Enter')]);
    assert.equal(new URL(admin.url()).searchParams.get('keyword'), 'Office Wi-Fi');
    assert.ok((await admin.locator('.ticket-table-panel tbody').innerText()).includes('Office Wi-Fi'));
    const filterCases = [
      ['status', 'Resolved', '.badge[data-label="Resolved"]'],
      ['priority', 'High', '.badge[data-label="High"]'],
      ['sla', 'Overdue', '.badge[data-label="Overdue"]'],
      ['category', { label: 'Network Issue' }, '.ticket-title small'],
      ['technician', { label: 'Taylor Technician' }, '.person'],
    ];
    for (const [field, value, selector] of filterCases) {
      await admin.goto(`${base}/admin/dashboard.php`);
      await admin.locator(`.filter-toolbar [name="${field}"]`).selectOption(value);
      await submit(admin, admin.locator('.filter-toolbar button'));
      const rows = admin.locator('.ticket-table-panel tbody tr').filter({ has: admin.locator('a[href*="ticket_detail"]') });
      assert.ok(await rows.count(), `No fixture rows for ${field}`);
      const expected = typeof value === 'string' ? value : value.label;
      for (let i = 0; i < await rows.count(); i++) assert.ok((await rows.nth(i).locator(selector).innerText()).includes(expected));
    }
    await admin.locator('.filter-toolbar [name="keyword"]').fill('no-ticket-matches-ui-check');
    await submit(admin, admin.locator('.filter-toolbar button'));
    assert.ok((await admin.locator('td[colspan]').innerText()).includes('No tickets match'));
    await admin.getByRole('link', { name: 'Clear filters', exact: true }).click();
    assert.equal(new URL(admin.url()).search, '');
    await admin.goto(`${base}/admin/dashboard.php?keyword=Helpdesk%20workspace%20verification`);
    const testHref = await admin.locator('.ticket-title a').first().getAttribute('href');
    await admin.goto(new URL(testHref, base).href);
    const workflowForm = admin.locator('form').filter({ has: admin.locator('[name="action"][value="update"]') });
    const beforeStatus = await workflowForm.locator('[name="status"]').inputValue();
    await submit(admin, workflowForm.getByRole('button', { name: 'Save changes', exact: true }));
    assert.ok((await admin.locator('.flash-success').innerText()).includes('Ticket updated successfully'));
    assert.equal(await admin.locator('.workflow-tracker .active').innerText(), beforeStatus);
    assert.equal(await admin.locator('.sidebar-nav [aria-current="page"]').innerText(), 'Ticket Queue');
    await admin.goto(`${base}/admin/assets.php`);
    await admin.selectOption('[name="type"]', 'Laptop');
    await submit(admin, admin.getByRole('button', { name: 'Filter assets', exact: true }));
    const assetRows = await admin.locator('tbody tr').allTextContents();
    assert.ok(assetRows.length && assetRows.every(row => row.includes('Laptop')));
    console.log('PASS: header ticket search, all six queue filters, empty/reset states, no-op admin save and asset type filter');

    const tech = await context.newPage();
    await login(tech, 'technician@example.com', env.password('TECH'));
    await tech.selectOption('.filters [name="status"]', 'In Progress');
    await submit(tech, tech.getByRole('button', { name: 'Filter tickets', exact: true }));
    const techRows = tech.locator('tbody tr');
    for (let i = 0; i < await techRows.count(); i++) assert.equal(await techRows.nth(i).locator('.badge[data-label="In Progress"]').count(), 1);
    await tech.locator('tbody .ticket-title a').first().click();
    const statusForm = tech.locator('form').filter({ has: tech.locator('[name="action"][value="status"]') });
    await statusForm.locator('[name="status"]').selectOption(await tech.locator('.workflow-tracker .active').innerText());
    await submit(tech, statusForm.getByRole('button', { name: 'Update status', exact: true }));
    assert.ok((await tech.locator('.flash-success').innerText()).includes('Ticket status updated'));

    const requester = await context.newPage();
    await login(requester, 'requester@example.com', env.password('REQUESTER'));
    const helpSearch = requester.locator('.topbar-search input[name="q"]');
    await helpSearch.fill('VPN');
    await Promise.all([requester.waitForNavigation(), helpSearch.press('Enter')]);
    assert.ok((await requester.locator('body').innerText()).includes('VPN connection checklist'));
    await requester.locator('.topbar-actions a[aria-label="Notifications"]').click();
    assert.ok(requester.url().includes('notifications.php?role=Requester'));
    await requester.goto(`${base}/requester/submit_ticket.php`);
    await requester.getByRole('link', { name: 'Cancel', exact: true }).click();
    assert.ok(requester.url().endsWith('/requester/dashboard.php'));
    console.log('PASS: technician filter/status form, requester knowledge search, notifications and create-ticket Cancel');

    for (const page of [admin, tech, requester]) {
      await page.setViewportSize({ width: 390, height: 844 });
      assert.ok(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth));
      const toggle = page.locator('[data-sidebar-toggle]');
      assert.equal(await toggle.getAttribute('aria-expanded'), 'false');
      await toggle.click();
      assert.ok(await page.locator('.dashboard-sidebar').isVisible());
      await page.keyboard.press('Escape');
      assert.equal(await toggle.getAttribute('aria-expanded'), 'false');
    }
    console.log('PASS: 390px page containment, mobile navigation and Escape-key dismissal');
  } finally { await browser.close(); }
})().catch(error => { console.error(error); process.exitCode = 1; });
