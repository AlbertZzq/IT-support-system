const env = require('./test_env');
const assert = require('node:assert/strict');
const {execFileSync} = require('node:child_process');
const {chromium} = require('playwright');
const base=env.base;
const url=base+'/admin/reports.php';
const sql=q=>execFileSync((process.env.IT_MYSQL_BIN || 'mysql'),['-u','root','-N','-B',env.database,'-e',q],{encoding:'utf8'}).trim();
const csv=s=>JSON.parse(execFileSync((process.env.IT_PHP_BIN || 'php'),['-r',
  'while(($row=fgetcsv(STDIN,0,",",chr(34),""))!==false){$rows[]=$row;}echo json_encode($rows);'],{encoding:'utf8',input:s}));
async function login(p,email,password) {
  await p.goto(base+'/auth/login.php');
  await p.fill('[name=email]',email); await p.fill('[name=password]',password);
  await Promise.all([p.waitForNavigation(),p.click('button[type=submit]')]);
}
(async()=>{
  const browser=await chromium.launch();
  try {
    const ctx=await browser.newContext({viewport:{width:1440,height:900}});
    const page=await ctx.newPage(), errors=[];
    page.on('pageerror',err=>errors.push(err.message));
    for(const user of [null,['requester@example.com',env.password('REQUESTER')],['technician@example.com',env.password('TECH')]]) {
      if(user) await login(page,...user);
      for(const suffix of ['','?export=tickets','?export=sla','?export=technicians']) {
        const r=await ctx.request.get(url+suffix);
        assert(r.url().includes('/auth/login.php')); assert(!r.headers()['content-disposition']);
      }
    }
    await login(page,'admin@example.com',env.password('ADMIN'));
    assert.equal((await page.goto(url)).status(),200);
    assert.equal(await page.locator('[name=range]').inputValue(),'30');
    const actual=Number(await page.locator('[data-metric=total] span').innerText());
    assert.equal(actual,Number(sql('SELECT COUNT(*) FROM tickets WHERE created_at>=CURDATE()-INTERVAL 29 DAY AND created_at<=NOW()')));
    for(const bad of ['range=custom&start=2026-12-30&end=2026-12-01','status[]=x','group=hour','priority=999999','export=unknown','start=%00','start=0','foo=1']) {
      assert.equal((await ctx.request.get(url+'?'+bad)).status(),400);
    }
    const dates=sql('SELECT MIN(DATE(created_at)),MAX(DATE(created_at)) FROM tickets').split('\t');
    // Select an actual assigned ticket's cohort day so tests do not depend on today's demo data.
    const [owner,date]=sql('SELECT assigned_to,DATE(created_at) FROM tickets WHERE assigned_to IS NOT NULL ORDER BY ticket_id DESC LIMIT 1').split('\t');
    const filter=new URLSearchParams({range:'custom',start:date,end:date,technician:owner,group:'day'});
    assert.equal((await page.goto(url+'?'+filter)).status(),200);
    const ids=sql("SELECT ticket_id FROM tickets WHERE DATE(created_at)='"+date+"' AND assigned_to="+Number(owner)+" ORDER BY ticket_id").split('\n').map(Number);
    assert.equal(Number(await page.locator('[data-metric=total] span').innerText()),ids.length);
    const series=JSON.parse(await page.locator('#analytics-series').textContent());
    assert.equal(series.length,1); assert.equal(series[0].created,ids.length);
    const priorityChart=page.locator('.an-bars').filter({has:page.getByRole('heading',{name:'Priority distribution',exact:true})});
    const counts=sql("SELECT priority_name,COUNT(*),priority_id FROM tickets JOIN priorities USING(priority_id) WHERE DATE(created_at)='"+date+"' AND assigned_to="+Number(owner)+" GROUP BY priority_id ORDER BY priority_id").split(/\r?\n/).map(x=>x.split('\t'));
    for(const [priority,n] of counts) {
      const bar=priorityChart.locator('.an-bar').filter({has:page.getByRole('link',{name:priority,exact:true})});
      assert.equal(await bar.locator('strong').innerText(),n);
    }
    const drill=await priorityChart.locator('a').first().getAttribute('href');
    const check=await ctx.newPage(); await check.goto(new URL(drill,url).href);
    let queueCount=0;
    for (;;) {
      queueCount+=await check.locator('.ticket-table-panel tr[data-ticket-id]').count();
      const next=check.locator('.queue-pages').getByRole('link',{name:'Next'});
      if (!await next.count()) break;
      await Promise.all([check.waitForNavigation(),next.click()]);
    }
    const priorityId=Number(counts[0][2]);
    const visible=sql("SELECT COUNT(*) FROM tickets t WHERE DATE(t.created_at)='"+date+"' AND t.assigned_to="+Number(owner)+" AND t.priority_id="+priorityId+
      " AND (t.status NOT IN ('Resolved','Closed') OR t.resolved_at IS NULL OR t.resolved_at>=NOW()-INTERVAL 7 DAY)"+
      " AND (t.due_date IS NULL OR t.due_date>=CURDATE()-INTERVAL 1 YEAR)"+
      " AND NOT EXISTS(SELECT 1 FROM ticket_archives a JOIN users u USING(user_id) WHERE a.ticket_id=t.ticket_id AND u.email='admin@example.com')");
    assert.equal(queueCount,Number(visible));
    await check.close();
    for(const kind of ['tickets','sla','technicians']) {
      const r=await ctx.request.get(url+'?'+filter+'&export='+kind);
      assert.equal(r.status(),200); assert(r.headers()['content-type'].includes('text/csv'));
      assert(r.headers()['content-disposition'].includes(date));
      const [header,...rows]=csv(await r.text());
      assert(header.includes('Generated (DB time)') && !header.includes('Description'));
      assert(rows.every(row=>row.length===header.length && row[header.indexOf('Created from')]===date));
      if(kind!=='technicians') assert.deepEqual(rows.map(row=>Number(row[0])),ids);
      else assert.equal(rows.length,await page.locator('.an-team tbody tr').count());
    }
    await page.locator('#find-tech').fill('no such technician name');
    assert(await page.locator('#no-tech').isVisible()); await page.locator('#find-tech').fill('');
    await page.locator('[data-sort=active]').click(); await page.locator('[data-sort=active]').click();
    assert.equal(await page.locator('[data-sort=active]').locator('..').getAttribute('aria-sort'),'descending');
    assert(await page.locator('.an-plot .an-visual').first().isVisible());
    const box=page.locator('.an-legend input').first(); await box.uncheck(); await box.check();
    for(const width of [390,768,1366,1440,1920]) {
      await page.setViewportSize({width,height:900});
      assert(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth),'Report overflow at '+width);
    }
    for(const g of ['week','month']) {
      filter.set('group',g); await page.goto(url+'?'+filter);
      const s=JSON.parse(await page.locator('#analytics-series').textContent());
      assert.equal(s.length,1); assert.equal(s[0].created,ids.length);
    }
    await page.goto(url+'?range=custom&start=1990-01-01&end=1990-01-01');
    assert.equal(await page.locator('[data-metric=total] span').innerText(),'0');
    assert.equal(await page.locator('[data-metric=compliance] span').innerText(),'N/A');
    assert.equal(csv(await (await ctx.request.get(page.url()+'&export=tickets')).text()).length,1);
    assert.deepEqual(errors,[]);
    console.log('PASS: Admin-only report and three CSVs; real KPI, priority and drill-down counts; filtered exports, date/group/owner filters, sorting/search, chart controls, empty and invalid requests, 390-1920px. Dataset dates: '+dates.join(' to '));
  } finally {await browser.close();}
})().catch(err=>{console.error(err);process.exitCode=1;});
