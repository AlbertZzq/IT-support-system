const env = require('./test_env');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const { chromium } = require('playwright');

const base = env.base;
const stamp = Date.now();
const title = `Helpdesk workspace verification ${stamp}`;
const publicComment = `Public evidence ${stamp}`;
const privateNote = `Staff-only investigation ${stamp}`;
const resolution = 'Updated printer driver and verified the test page.';
const reason = 'The issue returned after restarting the computer.';
const file = { name: 'diagnostic.log', mimeType: 'text/plain', buffer: Buffer.from('Printer timeout after restart.\n') };
let ticketId;

async function login(page, email, password) {
  await page.goto(`${base}/auth/login.php`);
  await page.fill('[name="email"]', email);
  await page.fill('[name="password"]', password);
  await Promise.all([page.waitForNavigation(), page.click('button[type="submit"]')]);
}
async function open(page, route) { await page.goto(`${base}/${route}`); }
async function token(page) {
  return page.locator('.logout-form [name=csrf_token]').inputValue();
}
async function post(page, values, multipart = false) {
  const data = { csrf_token: await token(page), ...values };
  const response = await page.context().request.post(page.url(), multipart ? { multipart: data } : { form: data });
  return { status: response.status(), text: await response.text() };
}
async function submit(page, action) {
  const form = page.locator('form').filter({ has: page.locator(`input[name="action"][value="${action}"]`) });
  await Promise.all([page.waitForNavigation(), form.locator('button[type="submit"]').click()]);
}
async function status(page, expected) {
  await page.reload();
  assert.equal(await page.locator('.workflow-tracker .active').innerText(), expected);
}
async function notices(page, role, message) {
  await open(page, `notifications.php?role=${role}`);
  const item = page.locator('[data-event-key]').filter({ hasText: `Ticket #${ticketId}` }).filter({ hasText: message }).first();
  assert.equal(await item.count(), 1, `Missing ${role} notification: ${message}`);
  return item;
}

(async () => {
  const profile = fs.mkdtempSync(path.join(__dirname, '.helpdesk-browser-'));
  let context;
  let isolated;
  try {
    context = await chromium.launchPersistentContext(profile, { headless: true, viewport: { width: 1440, height: 900 } });
    const requester = await context.newPage();
    const admin = await context.newPage();
    const technician = await context.newPage();
    await login(requester, 'requester@example.com', env.password('REQUESTER'));
    await login(admin, 'admin@example.com', env.password('ADMIN'));
    await login(technician, 'technician@example.com', env.password('TECH'));
    await open(requester, 'requester/submit_ticket.php');
    assert.equal(await requester.locator('[name="category_id"] option').count(), 6, 'Multiple KB articles must not duplicate categories');
    await requester.fill('[name="title"]', title);
    await requester.fill('[name="description"]', 'Automated helpdesk workspace verification. Safe to keep as a demonstration ticket.');
    await requester.selectOption('[name="category_id"]', { label: 'Printer Issue' });
    await requester.selectOption('[name="impact"]', 'High');
    await requester.selectOption('[name="urgency"]', 'High');
    await requester.selectOption('[name="priority_id"]', { label: 'Critical' });
    await requester.fill('[name="due_date"]', '2020-01-01');
    await requester.setInputFiles('[name="attachment"]', file);
    await Promise.all([requester.waitForNavigation(), requester.click('button[type="submit"]')]);
    ticketId = new URL(requester.url()).searchParams.get('id');
    assert.ok(ticketId, await requester.locator('body').innerText());
    const requesterRoute = `requester/ticket_detail.php?id=${ticketId}`;
    const techRoute = `technician/ticket_detail.php?id=${ticketId}`;
    const adminRoute = `admin/ticket_detail.php?id=${ticketId}`;
    const download = new URL(await requester.getByText('Download ticket attachment', { exact: true }).getAttribute('href'), base).href;
    const downloaded = await context.request.get(download);
    assert.equal(downloaded.status(), 200);
    assert.equal(await downloaded.text(), file.buffer.toString());
    assert.equal(downloaded.headers()['x-content-type-options'], 'nosniff');
    const savedName = downloaded.headers()['content-disposition'].match(/[a-f0-9]{32}\.log/)[0];
    assert.equal((await context.request.get(`${base}/uploads/${savedName}`)).status(), 403);
    const beforeAssignment = await context.request.get(download.replace('role=Requester', 'role=Technician'));
    assert.equal(beforeAssignment.status(), 403);
    assert.equal((await context.request.get(download + '&comment_id=99999999')).status(), 404);
    isolated = await chromium.launch({ headless: true });
    const stranger = await isolated.newPage();
    await stranger.goto(download);
    assert.ok(stranger.url().includes('/auth/login.php'));
    await login(stranger, 'jordan@example.com', process.env.IT_TEST_JORDAN_PASSWORD || env.password('REQUESTER'));
    assert.equal((await stranger.context().request.get(download)).status(), 403);
    assert.equal((await stranger.context().request.get(base + '/' + requesterRoute)).status(), 403);
    assert.equal((await context.request.get(base + '/' + techRoute)).status(), 403);
    assert.equal((await context.request.get(base + '/admin/ticket_detail.php?id=0')).status(), 404);
    assert.ok((await requester.locator('.case-file').innerText()).includes(file.buffer.length + ' bytes'));
    assert.equal(await requester.locator('.case-file small').last().innerText(), 'Riley Requester · ' + await requester.locator('.ticket-byline time').innerText());
    console.log('PASS: creation attachment downloads; direct, anonymous, other-requester and unassigned-technician access denied');

    const attacks = [
      { name: 'shell.php', mimeType: 'application/x-php', buffer: Buffer.from('<?php echo 1; ?>') },
      { name: 'fake.png', mimeType: 'image/png', buffer: Buffer.from('This is not an image.') },
      { name: 'huge.txt', mimeType: 'text/plain', buffer: Buffer.alloc(5 * 1024 * 1024 + 1, 65) },
    ];
    for (const attachment of attacks) {
      const result = await post(requester, { action: 'comment', comment_text: 'Rejected upload must not be saved', attachment }, true);
      assert.match(result.text, /Unsupported attachment type|upload failed|5 MB limit/i);
    }
    const forbiddenNote = await post(requester, { action: 'internal_note', internal_note: privateNote });
    assert.match(forbiddenNote.text, /action is not allowed/);
    await requester.reload();
    assert.ok(!(await requester.locator('body').innerText()).includes('Rejected upload must not be saved'));
    console.log('PASS: executable, spoofed image and oversize uploads rejected atomically; requester cannot post internal notes');

    await notices(admin, 'Administrator', 'Critical ticket created');
    await notices(admin, 'Administrator', 'Ticket overdue');
    await open(admin, adminRoute);
    const update = admin.locator('form').filter({ has: admin.locator('[name="action"][value="update"]') });
    assert(!(await update.locator('[name="status"] option').allTextContents()).includes('Closed'));
    const fields = await update.evaluate(form => Object.fromEntries(new FormData(form)));
    assert.match((await post(admin, { ...fields, status: 'Closed' })).text, /transition is not allowed/);
    const recommendation = await admin.locator('.case-recommendation').innerText();
    await admin.getByRole('link', { name: 'Review workloads' }).click();
    const firstCandidate = await admin.locator('[data-technician-id]').first().locator('td').first().innerText();
    assert.ok(recommendation.includes(firstCandidate));
    await admin.selectOption('[name="assigned_to"]', { label: 'Sam Technician' });
    await Promise.all([admin.waitForNavigation(), admin.click('button[type="submit"]')]);
    await status(admin, 'Assigned');
    assert.equal((await context.request.get(base + '/' + techRoute)).status(), 403);
    await admin.getByRole('link', { name: 'Reassign technician', exact: true }).click();
    await admin.selectOption('[name="assigned_to"]', { label: 'Taylor Technician' });
    await Promise.all([admin.waitForNavigation(), admin.click('button[type="submit"]')]);
    await notices(technician, 'Technician', 'A ticket was assigned to you');
    let assignedNotice = await notices(requester, 'Requester', 'Ticket assigned to');
    const eventKey = await assignedNotice.getAttribute('data-event-key');
    await Promise.all([requester.waitForNavigation(), assignedNotice.getByRole('button', { name: 'Mark read', exact: true }).click()]);
    await requester.reload();
    assert.equal(await requester.locator(`[data-event-key="${eventKey}"] .badge`).innerText(), 'Read');
    await Promise.all([requester.waitForNavigation(), requester.locator(`[data-event-key="${eventKey}"]`).getByRole('button', { name: 'Mark unread', exact: true }).click()]);
    assert.equal(await requester.locator(`[data-event-key="${eventKey}"] .badge`).innerText(), 'Unread');
    await open(stranger, 'notifications.php?role=Requester');
    assert.equal((await post(stranger, { action: 'read', event_key: eventKey })).status, 403);

    await open(technician, techRoute);
    assert.match((await post(technician, { action: 'update', priority_id: 1 })).text, /action is not allowed/);
    assert.match((await post(technician, { action: 'comment', comment_text: '   ' })).text, /empty/i);
    await post(technician, { action: 'status', status: 'In Progress' });
    await status(technician, 'In Progress');
    await post(technician, { action: 'internal_note', internal_note: privateNote });
    await technician.reload();
    assert.ok((await technician.locator('.staff-panel').innerText()).includes(privateNote));
    const conversation = technician.locator('form').filter({ has: technician.locator('[name="action"][value="comment"]') });
    assert.equal(await conversation.getAttribute('enctype'), 'multipart/form-data');
    await conversation.locator('[name="comment_text"]').fill(publicComment);
    await conversation.locator('[name="attachment"]').setInputFiles(file);
    await submit(technician, 'comment');
    await open(admin, adminRoute);
    assert.ok((await admin.locator('.staff-panel').innerText()).includes(privateNote));
    await open(requester, requesterRoute);
    const requesterHtml = await requester.content();
    await requester.locator('a[href="#activity"]').click();
    assert.ok(!requesterHtml.includes('Smart Support Insights') && !requesterHtml.includes('Review workloads'));
    assert.ok((await requester.locator('.history-entry').allInnerTexts()).some(s => s.includes('Technician changed') && s.includes('Sam Technician') && s.includes('Taylor Technician')));
    assert.ok(requesterHtml.includes(publicComment));
    assert.ok(!requesterHtml.includes(privateNote));
    assert.ok(!requesterHtml.includes('Internal note added'));
    assert.equal(await requester.locator('.staff-panel').count(), 0);
    const commentDownload = new URL(await requester.getByText('Download comment attachment', { exact: true }).getAttribute('href'), base).href;
    assert.equal(await (await context.request.get(commentDownload)).text(), file.buffer.toString());
    assert.equal((await stranger.context().request.get(commentDownload)).status(), 403);
    await notices(requester, 'Requester', 'added a public comment');
    await open(requester, requesterRoute);
    await post(requester, { action: 'comment', comment_text: 'Thanks, I will test the printer.' });
    await notices(technician, 'Technician', 'Requester added a public comment');
    console.log('PASS: public comments and comment attachments shared correctly; internal notes only visible to assigned technician/admin; role notifications and read/unread isolation');

    await open(technician, techRoute);
    assert.match((await post(technician, { action: 'status', status: 'Resolved' })).text, /Resolution note is required/);
    await status(technician, 'In Progress');
    await post(technician, { action: 'status', status: 'Resolved', resolution_note: resolution });
    await status(technician, 'Resolved');
    await notices(requester, 'Requester', 'Ticket resolved');
    await open(requester, requesterRoute);
    assert.ok((await requester.locator('body').innerText()).includes(resolution));
    assert.match((await post(requester, { action: 'reopen' })).text, /Reopen reason is required/);
    await status(requester, 'Resolved');
    await post(requester, { action: 'reopen', reopen_reason: reason });
    await status(requester, 'In Progress');
    assert.equal(await requester.locator('#resolution').count(), 0);
    await notices(technician, 'Technician', 'Ticket reopened');
    await open(technician, techRoute);
    await post(technician, { action: 'status', status: 'Resolved', resolution_note: resolution + ' Retested after reboot.' });
    await open(requester, requesterRoute);
    await submit(requester, 'close');
    await status(requester, 'Closed');
    assert.match((await post(requester, { action: 'reopen' })).text, /Reopen reason is required/);
    await status(requester, 'Closed');
    await post(requester, { action: 'reopen', reopen_reason: reason + ' Follow-up after closure.' });
    await status(requester, 'In Progress');
    await open(technician, techRoute);
    await post(technician, { action: 'status', status: 'Resolved', resolution_note: 'Replaced the cable and confirmed reliable printing.' });
    await open(requester, requesterRoute);
    await submit(requester, 'close');
    await status(requester, 'Closed');
    await requester.locator('a[href="#activity"]').click();
    const events = await requester.locator('.history-entry').evaluateAll(nodes => nodes.map(node => ({ id: Number(node.dataset.historyId), time: node.querySelector('time').dateTime, text: node.innerText })));
    assert.equal(new Set(events.map(event => event.id)).size, events.length);
    const finalOutcome = await requester.locator('#resolution').innerText();
    assert.ok(finalOutcome.includes('Taylor Technician') && finalOutcome.includes('Riley Requester'));
    assert.ok(finalOutcome.includes('Replaced the cable') && !finalOutcome.includes('Retested after reboot'));
    await open(technician, techRoute);
    assert.equal(await technician.locator('[name="action"][value="status"]').count(), 0);
    assert.match(await technician.locator('.support-insights').innerText(), /Completed/);
    await open(admin, adminRoute);
    assert.equal(await admin.locator('.case-recommendation').count(), 0);
    assert.equal(await admin.locator('.support-insights [data-score]').count(), 0);
    for (const page of [requester, technician, admin]) {
      for (const width of [768, 390]) {
        await page.setViewportSize({ width, height: 900 });
        assert.ok(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth));
        assert.ok(await page.locator('#public-reply').isVisible());
      }
      await page.setViewportSize({ width: 1440, height: 900 });
    }
    for (let i = 1; i < events.length; i++) {
      assert.ok(events[i].time > events[i - 1].time || (events[i].time === events[i - 1].time && events[i].id > events[i - 1].id));
    }
    for (const label of ['Ticket created', 'Ticket assigned', 'Status changed', 'Comment added', 'Ticket resolved', 'Ticket closed', 'Ticket reopened', 'Resolution note', 'Reopen reason', 'Attachment added']) {
      assert.ok(events.some(event => event.text.includes(label)), `Missing timeline event ${label}`);
    }
    console.log('PASS: resolution required, saved and shared; resolved/closed reopen requires reason; chronological timeline; full workflow ends Closed');

    await open(admin, adminRoute);
    await post(admin, { action: 'escalate', escalation_reason: 'Verification escalation for manager review' });
    await notices(admin, 'Administrator', 'Ticket escalated');
    await open(admin, adminRoute);
    await post(admin, { action: 'clear_escalation' });
    await open(requester, 'knowledge_base.php?role=Requester&q=VPN');
    assert.ok((await requester.locator('body').innerText()).includes('VPN connection checklist'));
    await requester.getByRole('link', { name: 'VPN connection checklist', exact: true }).click();
    assert.ok((await requester.locator('body').innerText()).includes('complete MFA'));
    const kbId = new URL(requester.url()).searchParams.get('id');
    assert.equal((await post(requester, { title: 'Not allowed', solution_text: 'Forbidden', category_id: '1' })).status, 403);
    await open(technician, `knowledge_base.php?role=Technician&id=${kbId}`);
    assert.equal((await post(technician, { title: 'Not allowed', solution_text: 'Forbidden', category_id: '1' })).status, 403);
    await open(admin, `knowledge_base.php?role=Administrator&id=${kbId}`);
    await admin.getByText('Edit article', { exact: true }).click();
    const existingTitle = await admin.locator('[name="title"]').inputValue();
    await Promise.all([admin.waitForNavigation(), admin.getByRole('button', { name: 'Save article', exact: true }).click()]);
    assert.ok((await admin.locator('body').innerText()).includes('Article saved.'));
    assert.equal(await admin.locator('article h2').innerText(), existingTitle);
    await open(requester, 'knowledge_base.php?role=Requester&q=MFA');
    assert.ok((await requester.locator('body').innerText()).includes('VPN connection checklist'));
    await open(requester, 'knowledge_base.php?role=Requester&q=no-such-article-99999');
    assert.ok((await requester.locator('body').innerText()).includes('No matching articles'));
    console.log('PASS: KB title/body search and article view; admin editing; requester/technician writes rejected');

    await open(requester, requesterRoute);
    fs.mkdirSync(path.join(__dirname, 'artifacts'), { recursive: true });
    await requester.screenshot({ path: path.join(__dirname, 'artifacts', 'helpdesk-requester.png'), fullPage: true });
    await requester.setViewportSize({ width: 390, height: 844 });
    assert.ok(await requester.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth), 'Ticket workspace overflows on mobile');
    await requester.screenshot({ path: path.join(__dirname, 'artifacts', 'helpdesk-mobile.png'), fullPage: true });
    await open(admin, 'admin/reports.php');
    assert.ok(!(await admin.content()).includes('Fatal error'));
    console.log(`PASS: 1440px and 390px workspace, reports and three-role sessions preserved. Test ticket #${ticketId} retained Closed.`);
  } finally {
    if (isolated) await isolated.close();
    if (context) await context.close();
    if (path.dirname(path.resolve(profile)) === path.resolve(__dirname) && path.basename(profile).startsWith('.helpdesk-browser-')) {
      fs.rmSync(profile, { recursive: true, force: true });
    }
  }
})().catch(error => { console.error(error); process.exitCode = 1; });
