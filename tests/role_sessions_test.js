const env = require('./test_env');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const { chromium } = require('playwright');

const base = env.base;
const accounts = {
  requester: ['requester@example.com', env.password('REQUESTER'), 'Riley Requester - Requester', 'REQUESTERSESSID'],
  admin: ['admin@example.com', env.password('ADMIN'), 'Alex Admin - Administrator', 'ADMINSESSID'],
  technician: ['technician@example.com', env.password('TECH'), 'Taylor Technician - Technician', 'TECHSESSID'],
};

async function login(page, role, suffix = '') {
  await page.goto(`${base}/auth/login.php${suffix}`);
  assert.ok(page.url().includes('/auth/login.php'), 'Login must remain available when another role is signed in');
  await page.fill('[name="email"]', accounts[role][0]);
  await page.fill('[name="password"]', accounts[role][1]);
  await Promise.all([
    page.waitForNavigation({ waitUntil: 'networkidle' }),
    page.click('button[type="submit"]'),
  ]);
  assert.equal(new URL(page.url()).pathname, `/it_support_system/${role}/dashboard.php`);
}

async function identity(page, role) {
  await page.reload({ waitUntil: 'networkidle' });
  assert.equal(await page.locator('.topbar-user').innerText(), accounts[role][2]);
}

async function logoutToken(page) {
  return page.locator('.logout-form [name=csrf_token]').inputValue();
}

async function denied(page, route) {
  await page.goto(`${base}${route}`, { waitUntil: 'networkidle' });
  assert.ok(['/it_support_system/auth/login.php', '/it_support_system/index.php'].includes(new URL(page.url()).pathname), `Unauthorized route was accessible: ${route}`);
}

(async () => {
  // One persistent browser profile, one cookie jar, three normal tabs. No per-role contexts.
  const profile = fs.mkdtempSync(path.join(__dirname, '.session-browser-'));
  let browser;
  try {
    browser = await chromium.launchPersistentContext(profile, { headless: true, viewport: { width: 1440, height: 900 } });
    const requester = await browser.newPage();
    const admin = await browser.newPage();
    const technician = await browser.newPage();
    await login(requester, 'requester', '?role=Administrator');
    const requesterToken = await logoutToken(requester);
    await denied(admin, '/admin/dashboard.php?role=Requester');
    await denied(admin, '/admin/reports.php');
    await login(admin, 'admin');
    const adminToken = await logoutToken(admin);
    await identity(requester, 'requester');
    await login(technician, 'technician');
    await identity(admin, 'admin');
    await identity(technician, 'technician');
    await identity(requester, 'requester');
    assert.equal(await logoutToken(requester), requesterToken, 'Other logins must preserve requester form tokens');
    assert.equal(await logoutToken(admin), adminToken, 'Technician login must preserve admin form tokens');
    assert.equal(new Set([requesterToken, adminToken, await logoutToken(technician)]).size, 3);
    const cookies = await browser.cookies(`${base}/`);
    for (const account of Object.values(accounts)) {
      const cookie = cookies.find(c => c.name === account[3]);
      assert.ok(cookie, `Missing ${account[3]}`);
      assert.equal(cookie.httpOnly, true);
      assert.equal(cookie.sameSite, 'Lax');
    }
    assert.equal(new Set(cookies.filter(c => Object.values(accounts).some(a => a[3] === c.name)).map(c => c.value)).size, 3);
    console.log('PASS: three normal tabs share one profile and retain three distinct authenticated sessions after refresh');

    const probe = await browser.newPage();
    const technicianDetail = await technician.locator('tbody a[href*="ticket_detail.php"]').first().getAttribute('href');
    await technician.goto(new URL(technicianDetail, base).href);
    const statusForm = technician.locator('form').filter({ has: technician.locator('input[name="action"][value="status"]') });
    const statusToken = await statusForm.locator('[name="csrf_token"]').inputValue();
    const sameStatus = await technician.locator('.workflow-tracker .active').innerText();
    const wrongTokenPost = await browser.request.post(technician.url(), { form: { action: 'status', status: sameStatus, csrf_token: requesterToken } });
    assert.ok((await wrongTokenPost.text()).includes('Invalid form token'), 'Requester token must not authorize a technician POST');
    const sameStatusPost = await browser.request.post(technician.url(), { form: { action: 'status', status: sameStatus, csrf_token: statusToken } });
    assert.ok((await sameStatusPost.text()).includes('Ticket status updated.'), 'Valid technician token must still authorize existing forms');
    const oldAdminId = (await browser.cookies(`${base}/`)).find(c => c.name === 'ADMINSESSID').value;
    await login(probe, 'admin');
    assert.notEqual((await browser.cookies(`${base}/`)).find(c => c.name === 'ADMINSESSID').value, oldAdminId);
    await identity(admin, 'admin');
    await identity(technician, 'technician');
    await identity(requester, 'requester');
    assert.equal(await logoutToken(requester), requesterToken);
    console.log('PASS: per-role CSRF tokens survive other logins; valid technician POST works without changing ticket status; admin re-login rotates only its session');
    await probe.goto(`${base}/auth/login.php`);
    await probe.fill('[name="email"]', accounts.admin[0]);
    await probe.fill('[name="password"]', 'incorrect-password');
    await Promise.all([probe.waitForNavigation(), probe.click('button[type="submit"]')]);
    assert.ok((await probe.locator('body').innerText()).includes('Email or password is incorrect.'));
    await identity(admin, 'admin');
    const endpoint = base + '/auth/logout.php';
    assert.equal((await browser.request.get(endpoint)).status(),405);
    const invalidLogout = await browser.request.post(endpoint,{form:{role:'Administrator',csrf_token:await logoutToken(technician)}});
    assert.equal(invalidLogout.status(), 403, 'A technician logout token must not log out Administrator');
    const missingRole = await browser.request.post(endpoint);
    assert.equal(missingRole.status(), 400, 'Logout without a role must not guess which session to destroy');
    await identity(admin, 'admin');
    await identity(requester, 'requester');

    const beforeLogout = await browser.cookies(`${base}/`);
    const oldTechCookie = beforeLogout.find(c => c.name === 'TECHSESSID');
    await Promise.all([technician.waitForNavigation(), technician.locator('.topbar-logout').click()]);
    assert.ok(technician.url().includes('/auth/login.php'));
    const afterLogout = await browser.cookies(`${base}/`);
    assert.ok(!afterLogout.some(c => c.name === 'TECHSESSID'), 'Technician cookie must be expired');
    for (const name of ['ADMINSESSID', 'REQUESTERSESSID']) {
      assert.equal(afterLogout.find(c => c.name === name).value, beforeLogout.find(c => c.name === name).value);
    }
    await identity(admin, 'admin');
    await identity(requester, 'requester');
    await denied(technician, '/technician/dashboard.php');
    await browser.addCookies([oldTechCookie]);
    await denied(technician, '/technician/dashboard.php');
    console.log('PASS: technician-only logout expires its cookie and server session; admin/requester sessions remain unchanged');

    // Remove only this disposable test profile's cookies to verify each role in isolation.
    for (const role of ['requester', 'technician']) {
      await browser.clearCookies();
      await login(probe, role);
      for (const route of ['/admin/dashboard.php', '/admin/reports.php', '/admin/assign_ticket.php?id=14', '/admin/ticket_detail.php?id=14']) {
        await denied(admin, route);
      }
      const roleCookie = (await browser.cookies(`${base}/`)).find(c => c.name === accounts[role][3]);
      await browser.addCookies([{ ...roleCookie, name: 'ADMINSESSID' }]);
      await denied(admin, '/admin/dashboard.php');
    }
    await browser.clearCookies();
    await login(admin, 'admin');
    await identity(admin, 'admin');
    console.log('PASS: role hints and renamed session cookies cannot grant admin access; real admin authentication still works');
  } finally {
    if (browser) await browser.close();
    fs.rmSync(profile, { recursive: true, force: true });
  }
})().catch(error => { console.error(error); process.exitCode = 1; });
