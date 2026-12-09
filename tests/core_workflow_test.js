const env = require('./test_env');
const { chromium } = require('playwright');

const baseUrl = env.base;
const comment = 'I confirmed the adapter disconnects and am testing the driver update.';
const title = `Office Wi-Fi disconnects during video calls - rehearsal ${Date.now()}`;

function assert(condition, message) {
  if (!condition) {
    throw new Error(message);
  }
}

async function login(page, email, password, destination) {
  await page.goto(`${baseUrl}/auth/login.php`, { waitUntil: 'networkidle' });
  await page.fill('[name="email"]', email);
  await page.fill('[name="password"]', password);
  await Promise.all([
    page.waitForURL(destination),
    page.click('button[type="submit"]'),
  ]);
}

async function logout(page) {
  await Promise.all([
    page.waitForURL(/auth\/login\.php/),
    page.click('.topbar-logout'),
  ]);
}

async function pageText(page) {
  return page.locator('body').innerText();
}

(async () => {
  const browser = await chromium.launch({ headless: true });
  const page = await browser.newPage({ viewport: { width: 1440, height: 900 } });

  try {
    await login(page, 'requester@example.com', env.password('REQUESTER'), /requester\/dashboard\.php/);
    await page.goto(`${baseUrl}/requester/submit_ticket.php`, { waitUntil: 'networkidle' });
    await page.fill('[name="title"]', title);
    await page.fill('[name="description"]', 'The front office laptop loses Wi-Fi during video meetings. Other devices remain connected.');
    await page.selectOption('[name="category_id"]', { label: 'Network Issue' });
    await page.selectOption('[name="priority_id"]', { label: 'Medium' });
    await page.selectOption('[name="impact"]', 'Medium');
    await page.selectOption('[name="urgency"]', 'Medium');
    await page.fill('[name="due_date"]', new Date(Date.now() + 2 * 24 * 60 * 60 * 1000).toISOString().slice(0, 10));
    await Promise.all([
      page.waitForURL(/requester\/ticket_detail\.php\?id=\d+/),
      page.click('button[type="submit"]'),
    ]);
    const ticketId = new URL(page.url()).searchParams.get('id');
    assert(ticketId, 'Ticket creation did not return a ticket id.');
    assert((await pageText(page)).includes('Submitted'), 'Requester does not see the submitted ticket status.');
    await page.goto(`${baseUrl}/requester/dashboard.php`, { waitUntil: 'networkidle' });
    assert((await pageText(page)).includes(title), 'New ticket is missing from the requester queue.');
    await page.goto(`${baseUrl}/admin/dashboard.php`, { waitUntil: 'networkidle' });
    assert(/auth\/login\.php$/.test(new URL(page.url()).pathname), 'Requester can access the administrator dashboard.');
    await page.goto(`${baseUrl}/requester/dashboard.php`, { waitUntil: 'networkidle' });
    await logout(page);

    await login(page, 'admin@example.com', env.password('ADMIN'), /admin\/dashboard\.php/);
    assert((await pageText(page)).includes(title), 'New ticket is missing from the administrator queue.');
    await page.goto(`${baseUrl}/admin/assign_ticket.php?id=${ticketId}`, { waitUntil: 'networkidle' });
    await page.selectOption('[name="assigned_to"]', { label: 'Taylor Technician' });
    await Promise.all([
      page.waitForURL(new RegExp(`admin/ticket_detail\\.php\\?id=${ticketId}`)),
      page.click('button[type="submit"]'),
    ]);
    assert((await pageText(page)).includes('Ticket assigned successfully.'), 'Administrator assignment confirmation is missing.');
    await logout(page);

    await login(page, 'technician@example.com', env.password('TECH'), /technician\/dashboard\.php/);
    assert((await pageText(page)).includes(title), 'Assigned ticket is missing from the technician queue.');
    await page.goto(`${baseUrl}/technician/ticket_detail.php?id=${ticketId}`, { waitUntil: 'networkidle' });
    const statusForm = page.locator('form').filter({ has: page.locator('input[name="action"][value="status"]') });
    await statusForm.locator('[name="status"]').selectOption('In Progress');
    await Promise.all([
      page.waitForURL(new RegExp(`technician/ticket_detail\\.php\\?id=${ticketId}`)),
      statusForm.locator('button[type="submit"]').click(),
    ]);
    assert((await pageText(page)).includes('In Progress'), 'Technician status update to In Progress failed.');
    const commentForm = page.locator('form').filter({ has: page.locator('input[name="action"][value="comment"]') });
    await commentForm.locator('[name="comment_text"]').fill(comment);
    await Promise.all([
      page.waitForURL(new RegExp(`technician/ticket_detail\\.php\\?id=${ticketId}`)),
      commentForm.locator('button[type="submit"]').click(),
    ]);
    assert((await pageText(page)).includes(comment), 'Technician comment was not saved.');
    await page.getByText('Complete ticket', { exact: true }).click();
    const resolveForm = page.locator('.ticket-completion form');
    await resolveForm.locator('[name="resolution_note"]').fill('Verified connectivity after restarting the network adapter.');
    await Promise.all([
      page.waitForURL(new RegExp(`technician/ticket_detail\\.php\\?id=${ticketId}`)),
      resolveForm.locator('button[type="submit"]').click(),
    ]);
    assert((await pageText(page)).includes('Resolved'), 'Technician status update to Resolved failed.');
    assert(await page.locator('.ticket-completion').count() === 0, 'Completed ticket still offers completion.');
    await page.goto(`${baseUrl}/admin/reports.php`, { waitUntil: 'networkidle' });
    assert(/auth\/login\.php$/.test(new URL(page.url()).pathname), 'Technician can access administrator reports.');
    await page.goto(`${baseUrl}/technician/dashboard.php`, { waitUntil: 'networkidle' });
    await logout(page);

    await login(page, 'requester@example.com', env.password('REQUESTER'), /requester\/dashboard\.php/);
    await page.goto(`${baseUrl}/requester/ticket_detail.php?id=${ticketId}`, { waitUntil: 'networkidle' });
    assert((await pageText(page)).includes('Resolved'), 'Requester cannot see the resolved status.');
    await Promise.all([
      page.waitForURL(new RegExp(`requester/ticket_detail\\.php\\?id=${ticketId}`)),
      page.locator('input[name="action"][value="close"]').locator('..').locator('button[type="submit"]').click(),
    ]);
    assert((await pageText(page)).includes('Closed'), 'Requester closure failed.');

    console.log(`PASS: requester-to-admin-to-technician-to-requester workflow completed for ticket #${ticketId}.`);
  } finally {
    await browser.close();
  }
})().catch((error) => {
  console.error(`FAIL: ${error.message}`);
  process.exit(1);
});
