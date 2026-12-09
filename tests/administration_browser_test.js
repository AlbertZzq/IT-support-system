const env = require('./test_env');
const assert=require('node:assert/strict');
const {chromium}=require('playwright');
const base=env.base + '/';
async function login(page,email,password) {
  await page.goto(base+'auth/login.php');
  await page.locator('[name=email]').fill(email);
  await page.locator('[name=password]').fill(password);
  await Promise.all([page.waitForNavigation(),page.locator('button[type=submit]').click()]);
}
async function getToken(page) { return page.locator('input[name=csrf_token]').first().inputValue(); }
(async()=>{
  const browser=await chromium.launch();
  const admin=await browser.newPage(), outsider=await browser.newPage(), member=await browser.newPage();
  const name='Phase 8 access check', email='phase8-'+Date.now()+'@example.test', password='Demo-'+Date.now();
  let id, original;
  async function edit(role,active) {
    await admin.goto(base+'admin/users.php?edit='+id);
    const res=await admin.request.post(admin.url(),{form:{csrf_token:await getToken(admin),action:'edit',id,full_name:name,email,role,active}});
    assert(!(await res.text()).includes('role="alert"'),'Account update failed');
  }
  async function writeSettings(form) {
    await admin.goto(base+'admin/settings.php');
    const res=await admin.request.post(admin.url(),{form:{...form,csrf_token:await getToken(admin)}});
    assert.equal(res.status(),200);
  }
  try {
    for(const [email,pw] of [['requester@example.com',env.password('REQUESTER')],['technician@example.com',env.password('TECH')]]) {
      await login(outsider,email,pw);
      for(const route of ['audit.php','audit.php?export=csv','security.php','users.php','permissions.php','settings.php']) {
        const r=await outsider.request.get(base+'admin/'+route); assert(r.url().endsWith('/auth/login.php'));
      }
      assert((await outsider.request.post(base+'admin/settings.php',{form:{display_name:'Denied'}})).url().endsWith('/auth/login.php'));
    }
    await login(member,email,password); assert(member.url().endsWith('auth/login.php'));
    await login(admin,'admin@example.com',env.password('ADMIN'));
    for(const route of ['audit','security','permissions','users','settings']) {
      const r=await admin.goto(base+'admin/'+route+'.php'); assert.equal(r.status(),200);
      assert(!/Fatal error|Warning:|Notice:/.test(await admin.locator('body').innerText()));
    }
    await admin.goto(base+'admin/users.php?create=1');
    await admin.request.post(admin.url(),{form:{csrf_token:await getToken(admin),action:'create',full_name:name,email,password,role:'Technician'}});
    await admin.goto(base+'admin/users.php?q='+encodeURIComponent(email)+'&role=Technician');
    const href=await admin.getByRole('link',{name:'Edit',exact:true}).getAttribute('href');
    id=new URL(href,admin.url()).searchParams.get('edit');
    await login(member,email,password); assert(member.url().includes('/technician/dashboard.php'));
    await edit('Technician','0');
    assert((await member.request.get(base+'technician/dashboard.php')).url().endsWith('/auth/login.php'));
    await login(member,email,password); assert(member.url().endsWith('auth/login.php'));
    await edit('Technician','1');
    assert((await member.request.get(base+'technician/dashboard.php')).url().endsWith('/auth/login.php'));
    await login(member,email,password);
    await edit('Requester','1');
    assert((await member.request.get(base+'technician/dashboard.php')).url().endsWith('/auth/login.php'));
    await login(member,email,password); assert(member.url().includes('/requester/dashboard.php'));
    await admin.goto(base+'admin/settings.php');
    original={};
    for(const k of ['display_name','default_priority','default_category']) original[k]=await admin.locator('[name='+k+']').inputValue();
    const priority=await admin.locator('[name=default_priority] option').last().getAttribute('value');
    const category=await admin.locator('[name=default_category] option').last().getAttribute('value');
    await writeSettings({display_name:'Phase 8 verification',default_priority:priority,default_category:category});
    await member.goto(base+'requester/submit_ticket.php');
    assert((await member.title()).includes('Phase 8 verification'));
    assert.equal(await member.locator('[name=priority_id]').inputValue(),priority);
    assert.equal(await member.locator('[name=category_id]').inputValue(),category);
    const log=base+'admin/audit.php';
    await admin.goto(log+'?action=Role+Changed&q='+id+'&result=Success');
    assert.match(await admin.locator('tbody').innerText(),/Role Changed/);
    const hrefCSV=await admin.getByRole('link',{name:/Export CSV/}).getAttribute('href');
    const csv=await admin.request.get(new URL(hrefCSV,admin.url()).href);
    const data=await csv.text(); assert(csv.headers()['content-disposition'].includes('audit-log.csv'));
    assert(data.includes('Role Changed')&&!data.includes('Login Failed')&&!data.includes(password));
    await admin.goto(log+'?action=Login+Failed&result=Failure'); assert.match(await admin.locator('tbody').innerText(),/Failure/);
    await admin.goto(log+'?from=1990-01-01&to=1990-01-02'); assert.match(await admin.locator('body').innerText(),/No matching events/);
    await admin.goto(log); const first=await admin.locator('tbody summary').first().innerText();
    const pages=admin.getByRole('link',{name:'Next',exact:true});
    if(await pages.count()) { await pages.click(); assert.notEqual(first,await admin.locator('tbody summary').first().innerText()); }
    assert.equal((await admin.request.post(log,{form:{action:'edit'}})).status(),405);
    for (const width of [390,1440]) {
      await admin.setViewportSize({width,height:850});
      for (const route of ['audit','security','users','permissions','settings']) {
        await admin.goto(base+'admin/'+route+'.php');
        assert(await admin.evaluate(()=>document.documentElement.scrollWidth<=innerWidth),route+' overflow at '+width);
      }
    }
    console.log('PASS: role-restricted admin routes, persisted defaults and form behavior, audit filters/CSV/read-only route, role changes and active-session revocation. Test account #'+id+'.');
  } finally {
    try { if(original) await writeSettings(original); if(id) await edit('Requester','0'); }
    finally { await browser.close(); }
  }
})().catch(e=>{console.error(e);process.exitCode=1;});
