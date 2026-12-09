if (!process.env.IT_TEST_ADMIN_PASSWORD) throw new Error('Set IT_TEST_ADMIN_PASSWORD before capturing screenshots.');
const { chromium } = require('playwright');
const path = require('path');
const fs = require('fs');

const baseUrl = (process.env.IT_TEST_BASE_URL || 'http://localhost/it_support_system').replace(/\/$/, '');
const outputDir = path.resolve(__dirname, '..', 'screenshots');

async function preparePage(page) {
  await page.addStyleTag({
    content: `
      html, body { scrollbar-width: none; }
      ::-webkit-scrollbar { width: 0 !important; height: 0 !important; }
      .site-footer { display: none !important; }
    `,
  });
}

async function saveViewport(page, fileName) {
  await page.waitForLoadState('networkidle');
  await page.waitForTimeout(400);
  await preparePage(page);
  await page.screenshot({
    path: path.join(outputDir, fileName),
    fullPage: false,
    animations: 'disabled',
  });
}

async function main() {
  fs.mkdirSync(outputDir, { recursive: true });

  const browser = await chromium.launch({ headless: true });
  const context = await browser.newContext({
    viewport: { width: 1440, height: 900 },
    deviceScaleFactor: 1,
  });
  const page = await context.newPage();

  await page.goto(`${baseUrl}/index.php`, { waitUntil: 'networkidle' });
  await saveViewport(page, 'home-page.png');

  await page.goto(`${baseUrl}/auth/login.php`, { waitUntil: 'networkidle' });
  await page.fill('input[name="email"]', 'admin@example.com');
  await page.fill('input[name="password"]', process.env.IT_TEST_ADMIN_PASSWORD);
  await Promise.all([
    page.waitForNavigation({ waitUntil: 'networkidle' }),
    page.click('button[type="submit"]'),
  ]);

  await page.goto(`${baseUrl}/admin/dashboard.php`, { waitUntil: 'networkidle' });
  await saveViewport(page, 'admin-dashboard.png');

  const ticketTable = page.locator('.ticket-table-panel').first();
  await ticketTable.scrollIntoViewIfNeeded();
  await page.waitForTimeout(300);
  await preparePage(page);
  await ticketTable.screenshot({
    path: path.join(outputDir, 'ticket-table.png'),
    animations: 'disabled',
  });

  await page.goto(`${baseUrl}/admin/reports.php`, { waitUntil: 'networkidle' });
  await saveViewport(page, 'reports-page.png');

  await browser.close();
  console.log(`Saved screenshots to ${outputDir}`);
}

main().catch((error) => {
  console.error(error);
  process.exit(1);
});
