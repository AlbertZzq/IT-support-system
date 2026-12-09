const assert = require('node:assert/strict');
const { chromium } = require('playwright');
const env = require('./test_env');

// Use an untouched classroom fixture: ticket 1 belongs to Riley and is assigned to Taylor.
(async () => {
  const browser = await chromium.launch();
  try {
    const accounts = [['Administrator','admin','admin','ADMIN'], ['Technician','technician','technician','TECH'], ['Requester','requester','requester','REQUESTER']];
    const roles = [];
    for (const [role, folder, email, key] of accounts) {
      const page = await browser.newPage();
      await page.goto(env.base+'/auth/login.php');
      await page.fill('[name=email]',email+'@example.com');
      await page.fill('[name=password]',env.password(key));
      await Promise.all([page.waitForURL('**/'+folder+'/dashboard.php'),page.getByRole('button',{name:'Log in'}).click()]);
      await page.getByRole('link',{name:'Ticket Library',exact:true}).click();
      roles.push({page,folder,url:page.url()});
    }
    const row = p => p.locator('#library tbody tr').filter({has:p.getByRole('link',{name:/^#1 /})});
    for (const {page,folder,url} of roles) {
      await page.goto(url+'&q=%231');
      await row(page).getByRole('button',{name:'Delete from my queue'}).click();
      assert.match(page.url(),/view=archived/);
      await row(page).getByRole('link').click();
      assert.match(await page.locator('body').innerText(),/Office Wi-Fi disconnects frequently/);
      await page.goto(env.base+'/'+folder+'/dashboard.php');
      assert.equal(await page.locator('.ticket-table-panel tbody a[href$="ticket_detail.php?id=1"]').count(),0);
      for (const other of roles.filter(r=>r.page!==page)) {
        await other.page.goto(other.url+'&view=archived&q=%231');
        assert.equal(await row(other.page).count(),0);
        await other.page.goto(other.url+'&q=%231');
        assert.equal(await row(other.page).getByRole('button',{name:'Delete from my queue'}).count(),1);
      }
      await page.goto(url+'&view=archived&q=%231');
      await row(page).getByRole('button',{name:'Restore to my queue'}).click();
      await page.goto(env.base+'/'+folder+'/dashboard.php');
      assert.ok(await page.locator('.ticket-table-panel tbody a[href$="ticket_detail.php?id=1"]').count());
    }
    for (const {page,folder,url} of roles) {
      const selector = folder==='admin' ? '.smart-triage-table' : '.ticket-table-panel';
      await page.goto(env.base+'/'+folder+'/dashboard.php');
      const total=async()=>Number(await page.locator('.cards .card').first().locator('span').last().innerText());
      const before=await total();
      const target=page.locator(selector+' tr[data-ticket-id="1"] td').first();
      await target.click({button:'right'});
      const remove=page.getByRole('button',{name:'Delete #1 from my queue',exact:true});
      await remove.waitFor();
      await page.keyboard.press('Escape');
      assert.equal(await remove.count(),0);
      await target.click({button:'right'});
      await Promise.all([page.waitForNavigation(),remove.click()]);
      assert.ok(page.url().includes('/'+folder+'/dashboard.php'));
      assert.equal(await page.locator('tr[data-ticket-id="1"]').count(),0);
      assert.equal(await total(),before-1,'Archiving must also update the dashboard total');
      await page.goto(url+'&view=archived&q=%231');
      await row(page).getByRole('button',{name:'Restore to my queue'}).click();
      await page.goto(env.base+'/'+folder+'/dashboard.php');
      assert.ok(await target.isVisible());
      assert.equal(await total(),before,'Restoring must also restore the dashboard total');
    }
    for (const {page,url} of roles.slice(1)) {
      await page.goto(url+'&q=%235');
      assert.equal(await page.getByRole('link',{name:/^#5 /}).count(),0);
      const csrf=await page.locator('.logout-form [name=csrf_token]').inputValue();
      assert.equal((await page.request.post(url,{form:{action:'archive',ticket_id:'5',csrf_token:csrf}})).status(),404);
    }
    console.log('PASS: three role libraries, archive/restore, detail history access, queue and user isolation.');
  } finally { await browser.close(); }
})().catch(e=>{console.error(e);process.exitCode=1});
