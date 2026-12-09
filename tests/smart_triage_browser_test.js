const env = require('./test_env');
const { chromium } = require('playwright');
const { execFileSync } = require('node:child_process');
const fs = require('node:fs');
const path = require('node:path');
const assert = require('node:assert/strict');

const base = env.base;
const sql = (query) => execFileSync((process.env.IT_MYSQL_BIN || 'mysql'),
  ['-u', 'root', '-N', '-B', env.database, '-e', query], { encoding: 'utf8' }).replace(/\r\n/g, '\n').trim();
const workloadSql = `SELECT u.user_id, COUNT(t.ticket_id), COALESCE(SUM(
  CASE WHEN t.ticket_id IS NULL THEN 0 ELSE
  CASE WHEN t.status = 'In Progress' THEN 2 ELSE 1 END
  + CASE p.priority_name WHEN 'High' THEN 1 WHEN 'Critical' THEN 2 ELSE 0 END
  + CASE WHEN t.due_date < CURDATE() THEN 1 ELSE 0 END END),0)
  FROM users u JOIN roles r ON r.role_id=u.role_id
  LEFT JOIN tickets t ON t.assigned_to=u.user_id AND t.status IN ('Submitted','Assigned','In Progress')
  LEFT JOIN priorities p ON p.priority_id=t.priority_id WHERE r.role_name='Technician' AND u.active=1
  GROUP BY u.user_id ORDER BY 3,2,1`;
function expectedWorkload() {
  return sql(workloadSql).split('\n').map(line => {
    const [id, active, score] = line.split('\t').map(Number);
    return { id, active, score };
  }).sort((a, b) => a.score - b.score || a.active - b.active || a.id - b.id);
}

async function visit(page, route) {
  const response = await page.goto(base + route, { waitUntil: 'networkidle' });
  assert(response.status() < 400, `HTTP error: ${route}`);
  assert(!/Fatal error:|Warning:|Notice:/.test(await page.locator('body').innerText()), `PHP error: ${route}`);
}
async function login(page, role, email, password) {
  await visit(page, '/auth/login.php');
  await page.fill('[name="email"]', email);
  await page.fill('[name="password"]', password);
  await Promise.all([page.waitForURL(`**/${role}/dashboard.php`), page.click('button[type="submit"]')]);
}
async function submit(form, page) {
  await Promise.all([page.waitForNavigation({ waitUntil: 'networkidle' }), form.locator('button[type="submit"]').click()]);
}
async function verifyWorkload(page) {
  const actual = await page.locator('.technician-recommendation tr[data-technician-id]').evaluateAll(rows => rows.map(row => ({
    id: +row.dataset.technicianId, active: +row.dataset.activeCount, score: +row.dataset.workloadScore,
  })));
  assert.deepEqual(actual, expectedWorkload(), 'Recommendation must match independent SQL workload');
  return actual;
}
const score = async locator => Number(await locator.locator('[data-score]').getAttribute('data-score'));
const risk = async locator => locator.locator('[data-sla-risk]').first().getAttribute('data-sla-risk');
const counts = async page => page.locator('[data-risk-level]').evaluateAll(nodes => nodes.map(n => [n.dataset.riskLevel, +n.dataset.riskCount]));

(async () => {
  const browser = await chromium.launch({ headless: true });
  const context = await browser.newContext({ viewport: { width: 1440, height: 1000 } });
  const requester = await context.newPage();
  const admin = await context.newPage();
  const technician = await context.newPage();
  let ticketId;
  try {
    await login(requester, 'requester', 'requester@example.com', env.password('REQUESTER'));
    await visit(requester, '/admin/assign_ticket.php?id=14');
    assert(requester.url().includes('/auth/login.php'), 'Requester-only session must not access recommendations');
    if (process.env.TRIAGE_TEST_TICKET_ID) {
      ticketId = Number(process.env.TRIAGE_TEST_TICKET_ID);
      assert(Number.isInteger(ticketId) && ticketId > 0);
      assert(sql(`SELECT title,status FROM tickets WHERE ticket_id=${ticketId}`).match(/^Smart Triage workflow verification \d+\tSubmitted$/), 'Resume only this test\'s unassigned fixture');
      await visit(requester, `/requester/ticket_detail.php?id=${ticketId}`);
    } else {
      await visit(requester,'/knowledge_base.php?role=Requester&q=VPN');
      await requester.getByRole('link',{name:'VPN connection checklist',exact:true}).first().click();
      assert(await requester.locator('.kb-article').isVisible());
      await visit(requester, '/requester/submit_ticket.php');
      await requester.fill('[name="title"]', `Smart Triage workflow verification ${Date.now()}`);
      await requester.fill('[name="description"]', 'Automated Smart Triage regression; complete through the existing workflow.');
      await requester.selectOption('[name="category_id"]', { label: 'Network Issue' });
      await requester.selectOption('[name="priority_id"]', { label: 'High' });
      await requester.fill('[name="due_date"]', sql('SELECT CURDATE()'));
      const replay=await requester.locator('#ticket-draft').evaluate(form=>Object.fromEntries([...new FormData(form)].filter(([,v])=>typeof v==='string')));
      const invalid=await context.request.post(requester.url(),{form:{...replay,due_date:'2026-02-31'}});
      assert.match(await invalid.text(),/Enter a valid due date/);
      await submit(requester.locator('form').filter({ has: requester.locator('[name="title"]') }), requester);
      ticketId = Number(new URL(requester.url()).searchParams.get('id'));
      const repeated=await context.request.post(base+'/requester/submit_ticket.php',{form:replay});
      assert.equal(Number(new URL(repeated.url()).searchParams.get('id')),ticketId,'Same form must return the original ticket');
    }
    assert(ticketId > 0, 'Created ticket ID');
    assert.equal(await requester.locator('[data-score], .technician-recommendation').count(), 0, 'No internal scoring for Requester');

    await login(admin, 'admin', 'admin@example.com', env.password('ADMIN'));
    const row = admin.locator(`.smart-triage-table tr[data-ticket-id="${ticketId}"]`);
    const initialScore = await score(row);
    const initialRisk = await risk(row);
    const seconds = Number(sql('SELECT UNIX_TIMESTAMP(DATE_ADD(CURDATE(),INTERVAL 1 DAY))-UNIX_TIMESTAMP()'));
    assert.equal(initialScore, 25 + (seconds <= 14400 ? 30 : 20) + 10);
    assert.equal(initialRisk, seconds <= 14400 ? 'Urgent' : 'At Risk');
    await row.locator('summary').click();
    const points = await row.locator('.score-breakdown li strong').allTextContents();
    assert.equal(points.reduce((sum, value) => sum + Number(value), 0), initialScore);
    assert((await row.innerText()).includes('High'), 'Original priority still High');
    const orderedScores = await admin.locator('.smart-triage-table [data-score]').evaluateAll(nodes => nodes.map(n => +n.dataset.score));
    assert.deepEqual(orderedScores, [...orderedScores].sort((a, b) => b - a));
    const inactiveIds = sql("SELECT ticket_id FROM tickets WHERE status IN ('Resolved','Closed')").split('\n');
    for (const id of inactiveIds) assert.equal(await admin.locator(`.smart-triage-table tr[data-ticket-id="${id}"]`).count(), 0);
    for (const filter of ['high', 'risk', 'overdue', 'unassigned']) {
      await visit(admin, `/admin/dashboard.php?triage=${filter}`);
      for (const entry of await admin.locator('.smart-triage-table tr[data-ticket-id]').all()) {
        if (filter === 'high') assert(await score(entry) >= 70);
        if (filter === 'risk') assert(['At Risk', 'Urgent'].includes(await risk(entry)));
        if (filter === 'overdue') assert.equal(await risk(entry), 'Overdue');
        if (filter === 'unassigned') assert((await entry.innerText()).includes('Unassigned'));
      }
    }
    await visit(admin, `/admin/ticket_detail.php?id=${ticketId}`);
    assert.equal(await score(admin), initialScore);
    assert.equal(await risk(admin), initialRisk);
    const beforeHistory = sql(`SELECT COUNT(*) FROM ticket_history WHERE ticket_id=${ticketId}`);
    const stale=await admin.locator('form[data-existing-owner]').evaluate(f=>Object.fromEntries(new FormData(f)));
    await visit(admin, `/admin/assign_ticket.php?id=${ticketId}`);
    const baseline = await verifyWorkload(admin);
    assert.equal(sql(`SELECT status,COALESCE(assigned_to,0) FROM tickets WHERE ticket_id=${ticketId}`), 'Submitted\t0');
    assert.equal(sql(`SELECT COUNT(*) FROM ticket_history WHERE ticket_id=${ticketId}`), beforeHistory, 'GET must not assign or add history');
    const token = await admin.locator('#main-content [name="csrf_token"]').inputValue();
    await context.request.post(admin.url(), { form: { ticket_id: ticketId, assigned_to: 3, csrf_token: token } });
    const badCsrf = await context.request.post(admin.url(), { form: { ticket_id: ticketId, assigned_to: 2, csrf_token: 'invalid' } });
    assert((await badCsrf.text()).includes('Invalid form token'));
    assert.equal(sql(`SELECT COALESCE(assigned_to,0) FROM tickets WHERE ticket_id=${ticketId}`), '0');
    assert.equal(sql(`SELECT COUNT(*) FROM ticket_history WHERE ticket_id=${ticketId}`), beforeHistory);
    await visit(admin, `/admin/assign_ticket.php?id=${ticketId}`);
    // Choose an alternative rather than automatically accepting the recommendation.
    const chosen = baseline.find(item => item.id !== baseline[0].id);
    assert(chosen, 'At least two demo technicians are required for the manual override test');
    const emails = { 2: 'technician@example.com', 6: 'sam.tech@example.com', 7: 'casey.tech@example.com' };
    assert(emails[chosen.id], 'Known demo technician credentials required');
    await admin.selectOption('[name="assigned_to"]', String(chosen.id));
    await submit(admin.locator('form').filter({ has: admin.locator('[name="assigned_to"]') }), admin);
    assert.equal(await score(admin), initialScore - 10, 'Assignment removes only the unassigned bonus');
    const conflict=await context.request.post(admin.url(),{form:stale});
    assert.match(await conflict.text(),/changed since you opened it/);
    assert.equal(sql(`SELECT status,assigned_to FROM tickets WHERE ticket_id=${ticketId}`), `Assigned\t${chosen.id}`);
    await visit(admin, `/admin/assign_ticket.php?id=${ticketId}`);
    let ranked = await verifyWorkload(admin);
    assert.equal(ranked.find(item => item.id === chosen.id).score, chosen.score + 2);

    await login(technician, 'technician', emails[chosen.id], process.env['IT_TEST_TECH_' + chosen.id + '_PASSWORD'] || env.password('TECH'));
    await visit(technician,'/notifications.php?role=Technician&type=Ticket+Assigned');
    assert(await technician.locator('[data-event-key]').filter({hasText:'Ticket #'+ticketId}).count());
    await visit(technician,'/technician/dashboard.php');
    const technicianRow = technician.locator(`tr[data-ticket-id="${ticketId}"]`);
    assert.equal(await score(technicianRow), initialScore - 10);
    assert.equal(await risk(technicianRow), initialRisk);
    const visibleIds=[];
    for (;;) {
      visibleIds.push(...await technician.locator('tr[data-ticket-id]').evaluateAll(rows=>rows.map(r=>+r.dataset.ticketId)));
      const next=technician.locator('.queue-pages').getByRole('link',{name:'Next'});
      if (!await next.count()) break;
      await Promise.all([technician.waitForNavigation(),next.click()]);
    }
    visibleIds.sort((a,b)=>a-b);
    const assignedIds = sql(`SELECT ticket_id FROM tickets WHERE assigned_to=${chosen.id} AND (status NOT IN ('Resolved','Closed') OR resolved_at IS NULL OR resolved_at >= NOW()-INTERVAL 7 DAY) AND (due_date IS NULL OR due_date >= CURDATE()-INTERVAL 1 YEAR) AND NOT EXISTS (SELECT 1 FROM ticket_archives a WHERE a.ticket_id=tickets.ticket_id AND a.user_id=tickets.assigned_to) ORDER BY ticket_id`).split('\n').map(Number);
    assert.deepEqual(visibleIds, assignedIds, 'Technician sees only assigned tickets');
    await visit(technician, `/technician/ticket_detail.php?id=${ticketId}`);
    const statusForm = technician.locator('form').filter({ has: technician.locator('[name="action"][value="status"]') });
    await statusForm.locator('[name="status"]').selectOption('In Progress');
    await submit(statusForm, technician);
    await admin.reload({ waitUntil: 'networkidle' });
    ranked = await verifyWorkload(admin);
    assert.equal(ranked.find(item => item.id === chosen.id).score, chosen.score + 3);
    const commentForm = technician.locator('form').filter({ has: technician.locator('[name="action"][value="comment"]') });
    await commentForm.locator('[name="comment_text"]').fill('Smart Triage verification: investigation completed.');
    await submit(commentForm, technician);
    await visit(requester,'/notifications.php?role=Requester&type=New+Ticket+Comment');
    assert(await requester.locator('[data-event-key]').filter({hasText:'Ticket #'+ticketId}).count());
    await statusForm.locator('[name="status"]').selectOption('Resolved');
    await statusForm.locator('[name="resolution_note"]').fill('Confirmed the reported issue is resolved during Smart Triage regression.');
    await submit(statusForm, technician);
    await admin.reload({ waitUntil: 'networkidle' });
    assert.deepEqual(await verifyWorkload(admin), baseline, 'Resolved work removed from workload');
    await visit(requester, `/requester/ticket_detail.php?id=${ticketId}`);
    assert.equal(await risk(requester), 'Completed');
    const closeForm = requester.locator('form').filter({ has: requester.locator('[name="action"][value="close"]') });
    await submit(closeForm, requester);
    assert.equal(sql(`SELECT status FROM tickets WHERE ticket_id=${ticketId}`), 'Closed');
    assert.equal(sql(`SELECT p.priority_name FROM tickets t JOIN priorities p USING(priority_id) WHERE ticket_id=${ticketId}`), 'High');
    const history = sql(`SELECT action_type,COALESCE(new_value,'') FROM ticket_history WHERE ticket_id=${ticketId} ORDER BY history_id`);
    for (const item of ['Ticket Created', 'Ticket Assigned', 'Assigned', 'In Progress', 'Comment Added', 'Resolved', 'Closed']) assert(history.includes(item), `History missing ${item}`);
    await visit(admin, '/admin/dashboard.php');
    assert.equal(await admin.locator(`.smart-triage-table tr[data-ticket-id="${ticketId}"]`).count(), 0);
    // Report cohorts retain active risks even when the corresponding rows have aged out of the queue.
    const expectedRisks = new Map(sql(`SELECT CASE WHEN due_date<CURDATE() THEN 'Overdue'
      WHEN UNIX_TIMESTAMP(due_date+INTERVAL 1 DAY)-UNIX_TIMESTAMP()<=14400 THEN 'Urgent'
      WHEN UNIX_TIMESTAMP(due_date+INTERVAL 1 DAY)-UNIX_TIMESTAMP()<=86400 THEN 'At Risk' ELSE 'On Track' END label, COUNT(*)
      FROM tickets WHERE status IN ('Submitted','Assigned','In Progress') AND due_date IS NOT NULL
      AND created_at BETWEEN CURDATE()-INTERVAL 29 DAY AND NOW() GROUP BY label`).split('\n').map(s=>s.split('\t')));
    const adminCounts = (await counts(admin)).map(([risk]) => [risk, Number(expectedRisks.get(risk) || 0)]);
    fs.mkdirSync(path.join(__dirname, 'artifacts', 'triage'), { recursive: true });
    await admin.locator('#smart-triage').screenshot({ path: path.join(__dirname, 'artifacts', 'triage', 'smart-triage.png') });
    await admin.setViewportSize({ width: 1366, height: 900 });
    await admin.locator('.smart-triage-table summary').first().click();
    assert(await admin.evaluate(() => document.documentElement.scrollWidth <= innerWidth), 'Expanded explanation causes page overflow');
    await visit(admin, '/admin/reports.php');
    assert.deepEqual(await counts(admin), adminCounts, 'Reports and dashboard risk counts disagree');
    const closedExport=await context.request.get(base+'/admin/reports.php?range=7&status=Closed&export=tickets');
    assert.match(await closedExport.text(),new RegExp('^'+ticketId+',.*Closed','m'));
    await visit(admin,'/admin/audit.php?action=Ticket+Closed&q='+ticketId);
    assert(await admin.locator('tbody tr').filter({hasText:'Ticket '+ticketId}).count());
    await visit(admin, `/admin/assign_ticket.php?id=${ticketId}`);
    await admin.locator('.assignment-layout').screenshot({ path: path.join(__dirname, 'artifacts', 'triage', 'technician-recommendation.png') });
    await requester.reload({ waitUntil: 'networkidle' });
    assert.equal(await requester.locator('[data-score], .technician-recommendation').count(), 0);
    assert((await requester.locator('.topbar-user').innerText()).includes('Requester'));
    assert((await admin.locator('.topbar-user').innerText()).includes('Administrator'));
    assert((await technician.locator('.topbar-user').innerText()).includes('Technician'));
    console.log(`PASS: Smart Triage filters, scoring, risk, real workload, manual override, CSRF, shared-role tabs and full workflow; ticket #${ticketId} Closed.`);
  } finally {
    await browser.close();
  }
})().catch(error => { console.error(error); process.exitCode = 1; });
