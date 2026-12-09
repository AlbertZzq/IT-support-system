(() => {
  const box=document.querySelector('[data-preview]');
  if (!box) return;
  const badge=box.querySelector('[data-unread]'), list=box.querySelector('[data-recent]');
  const disclosure=box.querySelector('details');
  let last=0, pending;
  async function refresh(force=false) {
    if (document.hidden || (!force && (pending || Date.now()-last<55000))) return;
    pending?.abort();
    const controller=new AbortController();
    pending=controller; last=Date.now();
    const url=new URL(box.dataset.preview,location.href);
    if (!disclosure.open) url.searchParams.set('preview','count');
    try {
      const r=await fetch(url,{cache:'no-store',signal:controller.signal});
      if (r.redirected && new URL(r.url).pathname.endsWith('/auth/login.php')) {
        badge.hidden=true; list.textContent='Session expired. Open the inbox to sign in again.'; return;
      }
      if (!r.ok) throw Error();
      const data=await r.json();
      if (controller.signal.aborted) return;
      badge.textContent=data.unread; badge.hidden=!data.unread;
      box.querySelector('a').title=data.unread+' unread notifications';
      if (!data.recent) return;
      list.replaceChildren();
      for (const row of data.recent) {
        const a=document.createElement('a'), sub=document.createElement('small');
        a.href=row.url; a.textContent=(+row.is_read?'Read: ':'Unread: ')+row.title+' · #'+row.ticket_id;
        sub.textContent=row.message+' · '+row.created_at;
        a.append(sub); list.append(a);
      }
      if (!data.recent.length) list.textContent='No notifications yet.';
    } catch { if(!controller.signal.aborted) list.textContent='Updates unavailable. Open the inbox or try again shortly.'; }
    finally { if(pending===controller) pending=null; }
  }
  disclosure.addEventListener('toggle',()=>{ if(disclosure.open) { list.textContent='Loading updates...'; refresh(true); } });
  refresh(); setInterval(refresh,60000); document.addEventListener('visibilitychange',()=>refresh());
})();
