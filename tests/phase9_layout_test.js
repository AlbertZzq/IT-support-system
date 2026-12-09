const env = require('./test_env');
const { chromium }=require('playwright');
const assert=require('node:assert/strict');
const fs=require('node:fs'), path=require('node:path');
const base=env.base + '/';
const groups=[
 ['public',null,null,['index.php','auth/login.php','auth/register.php']],
 ['admin','admin@example.com',env.password('ADMIN'),['admin/dashboard.php','admin/reports.php','admin/assets.php','admin/asset_detail.php?id=1','admin/ticket_detail.php?id=1','admin/assign_ticket.php?id=1','admin/automation.php','admin/audit.php','admin/users.php?create=1','admin/security.php','admin/settings.php','admin/permissions.php','knowledge_base.php?role=Administrator','notifications.php?role=Administrator']],
 ['technician','technician@example.com',env.password('TECH'),['technician/dashboard.php','technician/ticket_detail.php?id=1','notifications.php?role=Technician']],
 ['requester','requester@example.com',env.password('REQUESTER'),['requester/dashboard.php','requester/submit_ticket.php','requester/ticket_detail.php?id=1','knowledge_base.php?role=Requester','notifications.php?role=Requester']]
];
(async()=>{
 const browser=await chromium.launch({channel: process.env.IT_TEST_BROWSER_CHANNEL || undefined}), issues=[];
 const dir=path.join(__dirname,'artifacts','phase9');fs.mkdirSync(dir,{recursive:true});
 try {
  for(const [role,email,password,routes] of groups) {
   const page=await browser.newPage();
   page.on('pageerror',e=>issues.push(e.message));
   if(email) {
    await page.goto(base+'auth/login.php'); await page.fill('[name=email]',email); await page.fill('[name=password]',password);
    await Promise.all([page.waitForNavigation(),page.click('button[type=submit]')]);
   }
   for(const route of routes) {
    const r=await page.goto(base+route);
    if(r.status()!==200 || new URL(page.url()).pathname!==new URL(base+route).pathname) issues.push(route+' wrong response');
    for(const width of [1440,1024,768,390]) {
     await page.setViewportSize({width,height:900});
     const size=await page.evaluate(()=>document.documentElement.scrollWidth);
     if(size>width+1) issues.push(route+' at '+width+' overflows to '+size);
     if(width===1440 && route.endsWith('dashboard.php')) {
      console.log(role+' queue rows: '+await page.locator('.ticket-table-panel tbody tr').count());
      await page.screenshot({path:path.join(dir,role+'-dashboard.png')});
     }
     if(width===390 && route==='requester/submit_ticket.php') await page.screenshot({path:path.join(dir,'mobile-create.png')});
    }
   }
   if(role==='admin') {
    await page.goto(base+'admin/dashboard.php');
    await page.locator('.profile-menu summary').click();
    assert(await page.locator('.profile-menu').getByRole('link',{name:'My dashboard'}).isVisible());
    await page.keyboard.press('Escape'); assert.equal(await page.locator('.profile-menu[open]').count(),0);
    const countUrl=base+'notifications.php?role=Administrator&preview=count';
    assert.deepEqual(Object.keys(await (await page.request.get(countUrl)).json()),['unread']);
    const preview=page.locator('.inbox-tools summary');
    await page.route('**/notifications.php?*preview=1',route=>route.abort());
    await preview.click(); await page.getByText('Updates unavailable.',{exact:false}).waitFor();
    await preview.click(); await page.unroute('**/notifications.php?*preview=1');
    await preview.click(); await page.locator('[data-recent] a').first().waitFor(); await preview.click();
    await page.locator('[data-sidebar-toggle]').click();
    await page.locator('.sidebar-nav a[href$="#ticket-queue"]').click();
    assert.equal(await page.locator('body.sidebar-open').count(),0);
    assert.equal(await page.locator('[data-sidebar-toggle]').getAttribute('aria-expanded'),'false');
    await page.goto(base+'admin/ticket_detail.php?id=1');
    const edit=page.locator('form[data-existing-owner]');
    if(await edit.getAttribute('data-existing-owner')) {
     await edit.locator('[name=assigned_to]').selectOption('');
     const confirm=page.waitForEvent('dialog').then(async d=>{assert.equal(d.type(),'confirm');await d.dismiss();});
     await Promise.all([confirm,edit.getByRole('button',{name:'Save changes'}).click()]);
     assert.notEqual(await edit.getAttribute('aria-busy'),'true');
    }
   }
   if(role==='technician') {
    await page.goto(base+'technician/dashboard.php');
    await page.locator('[name=sort]').selectOption('updated');
    await Promise.all([page.waitForNavigation(),page.getByRole('button',{name:'Filter tickets'}).click()]);
    const dates=await page.locator('.due-cell .triage-time').allTextContents();
    assert(dates.length>0); assert.deepEqual(dates,[...dates].sort().reverse());
   }
   if(role==='requester') {
    await page.goto(base+'requester/dashboard.php');
    const ids=()=>page.locator('#ticket-list tbody tr td:first-child').allTextContents();
    const first=await ids(); assert(first.length<=15);
    const next=page.locator('.queue-pages').getByRole('link',{name:'Next'});
    if(await next.count()) { await next.click(); assert((await ids()).every(id=>!first.includes(id))); }
    await page.getByRole('link',{name:/Ready to confirm/}).click();
    const statuses=await page.locator('#ticket-list tbody tr td:nth-child(4)').allTextContents();
    assert(statuses.every(s=>s.trim()==='Resolved'));
    await page.route('**/requester/article_suggestions.php',r=>r.abort());
    await page.goto(base+'requester/submit_ticket.php');
    await page.locator('[name=title]').fill('Cannot connect');
    await page.getByText('Suggestions are unavailable. You can still submit your ticket.').waitFor();
    assert(await page.getByRole('button',{name:'Submit Ticket'}).isEnabled());
   }
   await page.close();
  }
  assert.deepEqual(issues,[]); console.log('PASS: '+groups.reduce((n,g)=>n+g[3].length,0)+' route views across four widths; navigation, notification failure/recovery and canceled ownership changes.');
 }finally{await browser.close();}
})().catch(e=>{console.error(e);process.exitCode=1;});
