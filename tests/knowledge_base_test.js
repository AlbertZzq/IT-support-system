const env = require('./test_env');
const assert = require('node:assert/strict');
const { chromium } = require('playwright');
const { execFileSync } = require('node:child_process');
const base = env.base;
const kb = (role, params = '') => base + '/knowledge_base.php?role=' + role + params;
const sql = q => execFileSync((process.env.IT_MYSQL_BIN || 'mysql'), ['-u','root','-N','-B',env.database,'-e', q], { encoding: 'utf8' }).trim();
async function submit(page, button) { await Promise.all([page.waitForNavigation(), button.click()]); }
async function login(page, email, password) {
  await page.goto(base + '/auth/login.php');
  await page.fill('[name=email]', email);
  await page.fill('[name=password]', password);
  await submit(page,page.locator('button[type=submit]'));
}
(async () => {
  const browser = await chromium.launch();
  try {
    const ctx = await browser.newContext({viewport:{width:1440,height:900}});
    const admin = await ctx.newPage(), req = await ctx.newPage(), tech = await ctx.newPage();
    await login(req,'requester@example.com',env.password('REQUESTER'));
    await login(admin,'admin@example.com',env.password('ADMIN'));
    await login(tech,'technician@example.com',env.password('TECH'));
    const key = 'kbtest'+Date.now(), name = 'Reconnect a printer '+key;
    await admin.goto(kb('Administrator'));
    const edit = admin.locator('#article-editor'), save = edit.getByRole('button',{name:'Save article'});
    await edit.locator('summary').click();
    await edit.locator('[name=title]').fill(name);
    await edit.locator('[name=category_id]').selectOption({label:'Printer Issue'});
    await edit.locator('[name=problem_description]').fill('Printer is online but jobs stall.');
    await edit.locator('[name=solution_text]').fill('Open settings.\nConfirm the printer name.\nSend one test page.');
    await submit(admin,save);
    const id = Number(new URL(admin.url()).searchParams.get('id'));
    assert(id>0);
    for (const [page,role] of [[req,'Requester'],[tech,'Technician']]) {
      assert.equal((await page.goto(kb(role,'&id='+id))).status(),404);
      await page.goto(kb(role,'&state=Draft&q='+key));
      assert(!(await page.content()).includes(name));
      assert.equal(await page.locator('#article-editor').count(),0);
    }
    async function changeState(state) {
      await admin.goto(kb('Administrator','&id='+id));
      await edit.locator('summary').click();
      if (state==='Published') await edit.locator('[name=title]').fill(name+' guide');
      await edit.locator('[name=status]').selectOption(state);
      await submit(admin,save);
    }
    await changeState('Published');
    await req.goto(kb('Requester','&q='+key));
    await req.getByRole('link',{name:name+' guide',exact:true}).click();
    assert.equal(await req.locator('.kb-article ol li').count(),3);
    assert(await req.locator('.kb-links a').count()>0);
    assert.equal((await tech.goto(kb('Technician','&id='+id))).status(),200);
    const token = await tech.locator('#main-content [name=csrf_token]').inputValue();
    assert.equal((await ctx.request.post(tech.url(),{form:{csrf_token:token,action:'save',title:'Not allowed'}})).status(),403);
    for (const choice of ['No','Yes']) await submit(req,req.getByRole('button',{name:choice,exact:true}));
    assert.equal(await req.getByRole('button',{name:'Yes',exact:true}).getAttribute('aria-pressed'),'true');
    await req.getByRole('link',{name:'I still need support'}).click();
    const form = req.locator('#ticket-draft');
    assert.equal(await form.locator('[name=category_id] option:checked').innerText(),'Printer Issue');
    const title = 'Knowledge workflow verification '+key, description='My test printer needs review. '+key;
    await form.locator('[name=title]').fill(title);
    await form.locator('[name=description]').fill(description);
    await form.locator('[name=priority_id]').selectOption({label:'High'});
    await form.locator('[name=attachment]').setInputFiles({name:'kb-test.txt',mimeType:'text/plain',buffer:Buffer.from('Knowledge article workflow test.')});
    const link = req.locator('#suggestion-results a').filter({hasText:key});
    await link.waitFor();
    assert(await req.locator('#suggestion-results a').count()<=3);
    const count = sql('SELECT COUNT(*) FROM tickets');
    await link.click();
    const reader = req.frameLocator('#guide-dialog iframe');
    await reader.getByRole('button',{name:'This solved my problem'}).click();
    await reader.getByText('Resolution recorded. No ticket was created.').waitFor();
    assert.equal(sql('SELECT COUNT(*) FROM tickets'),count);
    assert.equal(sql('SELECT COUNT(*),SUM(helpful=1),COUNT(solved_at) FROM kb_feedback WHERE kb_id='+id),'1\t1\t1');
    await reader.getByRole('link',{name:'I still need support'}).click();
    await req.locator('#guide-dialog').waitFor({state:'hidden'});
    assert.equal(await form.locator('[name=title]').inputValue(),title);
    assert.equal(await form.locator('[name=description]').inputValue(),description);
    assert.equal(await form.locator('[name=priority_id] option:checked').innerText(),'High');
    assert.equal(await form.locator('[name=attachment]').evaluate(el=>el.files[0].name),'kb-test.txt');
    await admin.reload();
    assert((await admin.locator('main').innerText()).includes('1 helpful · 0 not helpful · 1 self-service resolutions'));
    await tech.goto(kb('Technician'));
    assert((await tech.locator('.kb-discover').innerText()).includes(name));
    for (const width of [390,768,1440]) {
      await tech.setViewportSize({width,height:900});
      assert(await tech.evaluate(()=>document.documentElement.scrollWidth<=innerWidth));
    }
    await changeState('Archived');
    assert.equal((await tech.goto(kb('Technician','&id='+id))).status(),404);
    assert.equal((await ctx.request.get(kb('Requester','&id='+id))).status(),404);
    await form.locator('[name=title]').fill(key);
    await form.locator('[name=description]').fill(key);
    await req.getByText('No matching guides. You can still submit your ticket.').waitFor();
    await req.route('**/requester/article_suggestions.php', route=>route.fulfill({status:503,body:'Unavailable'}));
    await form.locator('[name=title]').fill(title);
    await req.getByText('Suggestions are unavailable. You can still submit your ticket.').waitFor();
    await req.unroute('**/requester/article_suggestions.php');
    await submit(req,form.getByRole('button',{name:'Submit Ticket'}));
    const ticketId=Number(new URL(req.url()).searchParams.get('id'));
    assert(ticketId>0);
    await admin.goto(base+'/admin/dashboard.php');
    assert((await admin.locator('.smart-triage-table').innerText()).includes(title));
    await admin.goto(base+'/admin/assign_ticket.php?id='+ticketId);
    await admin.selectOption('[name=assigned_to]',{label:'Taylor Technician'});
    await submit(admin,admin.getByRole('button',{name:'Assign ticket',exact:true}));
    await tech.goto(base+'/technician/ticket_detail.php?id='+ticketId);
    const status=tech.locator('form').filter({has:tech.locator('[name=action][value=status]')});
    for (const value of ['In Progress','Resolved']) {
      await status.locator('[name=status]').selectOption(value);
      if(value==='Resolved') await status.locator('[name=resolution_note]').fill('Verified the test printer can complete a job.');
      await submit(tech,status.locator('button[type=submit]'));
    }
    await req.reload();
    await submit(req,req.getByRole('button',{name:'Close ticket',exact:true}));
    assert.equal(await req.locator('.workflow-tracker .active').innerText(),'Closed');
    console.log('PASS: Article #'+id+' drafted, edited, published and archived; role isolation, related articles, vote replacement, confirmed resolution without ticket, mobile directory.');
    console.log('PASS: Published-only suggestions, original form and file retained; ticket #'+ticketId+' created, triaged, assigned, resolved and closed.');
  } finally { await browser.close(); }
})().catch(error=>{console.error(error);process.exitCode=1;});
