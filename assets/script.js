document.addEventListener('DOMContentLoaded', () => {
  document.querySelectorAll('input[type="file"]').forEach(input => {
    const picker = document.createElement('span');
    picker.className = 'attachment-picker';
    const button = document.createElement('span');
    button.className = 'button small secondary';
    button.textContent = 'Choose file';
    const filename = document.createElement('span');
    const sync = () => {
      filename.textContent = input.files[0]?.name || 'No file selected';
    };
    input.before(picker);
    picker.append(button, filename, input);
    input.title = 'Choose a file';
    // The native input remains clickable, focusable and part of the original form.
    input.addEventListener('change', sync);
    input.form?.addEventListener('reset', () => requestAnimationFrame(sync));
    window.addEventListener('pageshow', sync);
    sync();
  });
  document.querySelectorAll('.admin-controls form').forEach(form => {
    const feedback = document.createElement('output');
    feedback.className = 'muted';
    form.append(feedback);
    form.addEventListener('submit', () => {
      feedback.textContent = form.method === 'post' ? 'Saving changes...' : 'Loading results...';
    });
    window.addEventListener('pageshow', () => { feedback.textContent = ''; });
  });
  const impact = document.querySelector('[data-impact]');
  const urgency = document.querySelector('[data-urgency]');
  const prioritySelect = document.querySelector('[data-priority-select]');
  const prioritySuggestion = document.querySelector('[data-priority-suggestion]');
  if (impact && urgency && prioritySelect && prioritySuggestion) {
    const scores = { Low: 1, Medium: 2, High: 3 };
    const suggestPriority = (apply = true) => {
      const total = scores[impact.value] + scores[urgency.value];
      let priority = 'Low';
      if (total >= 6) priority = 'Critical';
      else if (total >= 5) priority = 'High';
      else if (total >= 3) priority = 'Medium';
      prioritySuggestion.textContent = `${priority} priority recommended from ${impact.value} impact and ${urgency.value} urgency.`;
      Array.from(prioritySelect.options).forEach((option) => {
        if (apply && option.dataset.priorityName === priority) {
          option.selected = true;
        }
      });
    };

    impact.addEventListener('change', suggestPriority);
    urgency.addEventListener('change', suggestPriority);
    suggestPriority(false);
  }

  document.querySelector('[data-sidebar-toggle]')?.addEventListener('click', () => {
    const mobile = window.matchMedia('(max-width:980px)').matches;
    document.body.classList.toggle(mobile ? 'sidebar-open' : 'sidebar-collapsed');
    document.querySelector('[data-sidebar-toggle]').setAttribute('aria-expanded', String(mobile ? document.body.classList.contains('sidebar-open') : !document.body.classList.contains('sidebar-collapsed')));
  });

  const updateNavigation = () => {
    const links = [...document.querySelectorAll('.sidebar-nav a')];
    const matches = links.filter(link => new URL(link.href).pathname === location.pathname);
    links.forEach(link => link.removeAttribute('aria-current'));
    let current = matches.find(link => new URL(link.href).hash === location.hash) || matches.find(link => !new URL(link.href).hash);
    if (!current && /\/(ticket_detail|assign_ticket)\.php$/.test(location.pathname)) {
      current = links.find(link => ['#ticket-queue', '#ticket-list'].includes(new URL(link.href).hash));
    }
    if (!current && location.pathname.endsWith('/asset_detail.php')) {
      current = links.find(link => new URL(link.href).pathname.endsWith('/assets.php'));
    }
    current?.setAttribute('aria-current', 'page');
  };
  updateNavigation();
  document.querySelector('a[href="#activity"]')?.addEventListener('click', () => {
    const timeline=document.getElementById('activity');
    if(timeline) timeline.open=true;
  });
  window.addEventListener('hashchange', updateNavigation);
  const mobileLayout = window.matchMedia('(max-width:980px)');
  const syncMenu = () => {
    document.body.classList.remove(mobileLayout.matches ? 'sidebar-collapsed' : 'sidebar-open');
    document.querySelector('[data-sidebar-toggle]')?.setAttribute('aria-expanded', String(mobileLayout.matches ? document.body.classList.contains('sidebar-open') : !document.body.classList.contains('sidebar-collapsed')));
  };
  syncMenu();
  const popups=[...document.querySelectorAll('.topbar-actions details')];
  for(const popup of popups) popup.addEventListener('toggle',()=>{
    if(popup.open) for(const other of popups) if(other!==popup) other.open=false;
  });
  document.addEventListener('click',event=>{
    for(const popup of popups) if(popup.open && !popup.contains(event.target)) popup.open=false;
  });
  document.addEventListener('keydown',event=>{
    const popup=popups.find(item=>item.open);
    if(event.key==='Escape' && popup) { popup.open=false; popup.querySelector('summary').focus(); }
  });
  mobileLayout.addEventListener('change', syncMenu);
  document.querySelector('.sidebar-nav')?.addEventListener('click', event => {
    const link=event.target.closest('a');
    if (link && mobileLayout.matches && link.pathname===location.pathname && link.hash) {
      document.body.classList.remove('sidebar-open');
      syncMenu();
      const section=document.getElementById(link.hash.slice(1));
      if (section) { section.tabIndex=-1; section.focus(); }
    }
  });
  document.querySelectorAll('.badge').forEach(badge => { badge.dataset.label = badge.textContent.trim(); });
  document.querySelectorAll('form').forEach(form => {
    form.addEventListener('submit', event => {
      if (event.defaultPrevented) return;
      if (form.method==='post' && form.getAttribute('aria-busy')==='true') { event.preventDefault(); return; }
      if (form.dataset.existingOwner && form.elements.assigned_to.value!==form.dataset.existingOwner &&
          !window.confirm('Change the technician responsible for this ticket?')) { event.preventDefault(); return; }
      form.setAttribute('aria-busy','true');
    });
  });
  document.querySelectorAll('.ticket-table-panel table').forEach(table => {
    const labels=Array.from(table.tHead?.rows[0]?.cells??[],th=>th.textContent.trim());
    for(const row of table.tBodies[0]?.rows??[]) {
      if(row.cells.length===labels.length) Array.from(row.cells).forEach((td,i)=>{td.dataset.column=labels[i];});
    }
    table.classList.add('queue-cards');
  });
  window.addEventListener('pageshow', () => {
    document.querySelectorAll('form[aria-busy]').forEach(form => form.removeAttribute('aria-busy'));
  });
  document.addEventListener('keydown', event => {
    if (event.key === 'Escape' && document.body.classList.contains('sidebar-open')) {
      document.body.classList.remove('sidebar-open');
      document.querySelector('[data-sidebar-toggle]')?.setAttribute('aria-expanded', 'false');
      document.querySelector('[data-sidebar-toggle]')?.focus();
    }
  });

  document.querySelector('[data-page-refresh]')?.addEventListener('click', () => {
    window.location.reload();
  });
});
