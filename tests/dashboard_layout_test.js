const env = require('./test_env');
const { chromium } = require('playwright');

async function assertVisible(page, selector, label) {
  const element = page.locator(selector).first();
  if (!(await element.isVisible())) {
    throw new Error(`${label} is not visible: ${selector}`);
  }
}

(async () => {
  const browser = await chromium.launch({ headless: true });
  const page = await browser.newPage({ viewport: { width: 1440, height: 900 } });

  try {
    await page.goto(env.base + '/auth/login.php', { waitUntil: 'networkidle' });
    await page.fill('[name="email"]', 'admin@example.com');
    await page.fill('[name="password"]', env.password('ADMIN'));
    await page.click('button[type="submit"]');
    await page.waitForURL(/admin\/dashboard\.php/);

    await assertVisible(page, '.dashboard-sidebar', 'Dashboard sidebar');
    await assertVisible(page, '.dashboard-topbar', 'Dashboard top bar');
    await assertVisible(page, '.topbar-search', 'Working ticket search');
    await assertVisible(page, '.overview-grid', 'Ticket status and workload summary');

    const headingText = (await page.locator('.ticket-table-panel thead').innerText()).toLowerCase();
    const columns = ['ID', 'Ticket', 'Requester', 'Priority', 'Status', 'Technician', 'Due', 'SLA', 'Action'];
    for (const column of columns) {
      if (!headingText.includes(column.toLowerCase())) {
        throw new Error(`Ticket queue is missing the ${column} column.`);
      }
    }

    const overflow = await page.evaluate(() => document.documentElement.scrollWidth > window.innerWidth);
    if (overflow) {
      throw new Error('Dashboard has page-level horizontal overflow at 1440px.');
    }

    await page.goto(env.base + '/admin/reports.php', { waitUntil: 'networkidle' });
    await assertVisible(page, '.dashboard-sidebar', 'Reports sidebar');
    await assertVisible(page, '.dashboard-topbar', 'Reports top bar');
    await assertVisible(page, '.executive-summary', 'Reports executive summary');
    await assertVisible(page, '.reports-insights', 'Reports insight cards');

    console.log('PASS: dashboard and reports admin shell render at 1440px');
  } finally {
    await browser.close();
  }
})().catch((error) => {
  console.error(`FAIL: ${error.message}`);
  process.exit(1);
});
