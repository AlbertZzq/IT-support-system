(() => {
  const form = document.querySelector('#ticket-draft');
  const list = document.querySelector('#suggestion-results');
  const message = document.querySelector('#suggestion-status');
  const dialog = document.querySelector('#guide-dialog');
  const reader = dialog.querySelector('iframe');
  let timer, controller;
  function suggest() {
    clearTimeout(timer);
    controller?.abort();
    list.replaceChildren();
    const { title, description, category_id, csrf_token } = form.elements;
    if (!title.value.trim() && !description.value.trim() && !category_id.value) {
      message.textContent = 'Enter a title, describe the problem or choose a category to find relevant guides.';
      return;
    }
    const data = new URLSearchParams({ title: title.value, description: description.value.slice(0, 4000),
      category_id: category_id.value, csrf_token: csrf_token.value });
    controller = new AbortController();
    const { signal } = controller;
    message.textContent = 'Looking for relevant guides...';
    timer = setTimeout(async () => {
      try {
        const response = await fetch(form.dataset.suggestions, { method: 'POST', body: data, signal });
        if (!response.ok) throw new Error('Search unavailable');
        const articles = await response.json();
        if (signal.aborted) return;
        for (const article of articles) {
          const item = document.createElement('li');
          const link = document.createElement('a');
          link.textContent = article.title;
          link.href = article.url;
          link.target = '_blank';
          link.rel = 'noopener';
          link.dataset.openGuide = '';
          item.append(link);
          list.append(item);
        }
        message.textContent = articles.length ? 'Read a guide without leaving your unfinished ticket.' : 'No matching guides. You can still submit your ticket.';
      } catch {
        if (!signal.aborted) message.textContent = 'Suggestions are unavailable. You can still submit your ticket.';
      }
    }, 300);
  }
  form.elements.title.addEventListener('input', suggest);
  form.elements.description.addEventListener('input', suggest);
  form.elements.category_id.addEventListener('change', suggest);
  suggest();

  document.addEventListener('click', event => {
    const link = event.target.closest('[data-open-guide]');
    if (!link || !dialog.showModal || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return;
    event.preventDefault();
    const url = new URL(link.href);
    url.searchParams.set('embedded', '1');
    reader.src = url.href;
    dialog.showModal();
  });
  document.querySelector('#close-guide').addEventListener('click', () => dialog.close());
  dialog.addEventListener('close', () => { reader.src = 'about:blank'; });
  window.addEventListener('message', event => {
    if (dialog.open && event.origin === location.origin && event.source === reader.contentWindow && event.data === 'kb:resume-ticket') dialog.close();
  });
})();
