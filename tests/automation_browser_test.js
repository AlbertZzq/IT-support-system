const env = require('./test_env');
const {chromium}=require('playwright');
const assert=require('node:assert/strict');
const base=env.base + '/';
async function login(page,email,password) {
  await page.goto(base+'auth/login.php');
  await page.locator('[name=email]').fill(email);
  await page.locator('[name=password]').fill(password);
  await Promise.all([page.waitForURL('**/dashboard.php'),page.locator('button[type=submit]').click()]);
}
async function submit(page,button) {
  await Promise.all([page.waitForNavigation(),button.click()]);
}
(async()=>{
  const browser=await chromium.launch();
  const admin=await browser.newPage(), req=await browser.newPage();
  let restore=false;
  try {
    await login(req,'requester@example.com',env.password('REQUESTER'));
    await req.goto(base+'admin/automation.php');
    assert.match(req.url(),/auth\/login/);
    await login(admin,'admin@example.com',env.password('ADMIN'));
    await admin.goto(base+'admin/automation.php');
    const enable=admin.getByRole('button',{name:'Enable Auto Assign New Tickets',exact:true});
    if (await enable.count()) { await submit(admin,enable); restore=true; }
    await req.goto(base+'requester/submit_ticket.php');
    await req.locator('[name=title]').fill('Phase 7 automatic routing verification '+Date.now());
    await req.locator('[name=description]').fill('Verify event delivery and automatic ownership.');
    await req.locator('[name=category_id]').selectOption({label:'Network Issue'});
    await req.locator('[name=priority_id]').selectOption({label:'Medium'});
    await submit(req,req.locator('#ticket-draft button[type=submit]'));
    const id=new URL(req.url()).searchParams.get('id');
    assert.ok(Number(id)>0);
    assert.match(await req.locator('.workflow-tracker .active').innerText(),/Assigned/);
    assert.match(await req.locator('#activity').innerText(),/Workflow automation/);
    await admin.goto(base+'admin/automation.php?rule=auto_assign');
    const job=admin.locator('#history tr').filter({has:admin.getByRole('link',{name:'#'+id,exact:true})});
    assert.match(await job.innerText(),/Success/);
    const endpoint=base+'notifications.php?role=Requester';
    const preview=await (await req.request.get(endpoint+'&preview=1')).json();
    assert.ok(preview.unread>0 && preview.recent.some(n=>Number(n.ticket_id)===Number(id)));
    const adminCount=async()=> (await (await admin.request.get(base+'notifications.php?role=Administrator&preview=count')).json()).unread;
    const before=await adminCount();
    await req.goto(endpoint);
    await submit(req,req.getByRole('button',{name:'Mark all as read'}));
    assert.equal((await (await req.request.get(endpoint+'&preview=count')).json()).unread,0);
    assert.equal(await adminCount(),before);
    await req.goto(endpoint+'&type=Ticket+Assigned');
    assert.ok(await req.locator('[data-event-key]').filter({hasText:'Ticket #'+id}).count());
    const forbidden=await req.request.post(base+'admin/automation.php',{form:{rule:'auto_assign',enabled:'0'},maxRedirects:0});
    assert.equal(forbidden.status(),302);
    await admin.goto(base+'admin/ticket_detail.php?id='+id);
    for (const status of ['In Progress','Resolved']) {
      const form=admin.locator('form').filter({has:admin.locator('input[value=update]')});
      await form.locator('[name=status]').selectOption(status);
      if (status==='Resolved') await form.locator('[name=resolution_note]').fill('Automatic routing and notices verified.');
      await submit(admin,form.locator('button[type=submit]'));
    }
    await req.goto(base+'requester/ticket_detail.php?id='+id);
    await submit(req,req.locator('form').filter({has:req.locator('input[value=close]')}).locator('button'));
    assert.match(await req.locator('.workflow-tracker .active').innerText(),/Closed/);
    console.log('PASS: admin toggle and execution history; real requester ticket #'+id+' automatically assigned, notified, resolved and closed; personal preview/filter and admin route protection.');
  } finally {
    try {
      if (restore) {
        await admin.goto(base+'admin/automation.php');
        await submit(admin,admin.getByRole('button',{name:'Disable Auto Assign New Tickets',exact:true}));
      }
    } finally { await browser.close(); }
  }
})().catch(e=>{console.error(e);process.exitCode=1;});
