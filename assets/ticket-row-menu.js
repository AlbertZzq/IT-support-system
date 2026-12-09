(() => {
    const menu = document.getElementById('ticket-row-menu');
    const button = menu.querySelector('button');
    let origin;
    function close(returnFocus = false) {
        menu.hidden = true;
        if (returnFocus && origin) origin.focus({preventScroll:true});
    }
    function open(row, x, y) {
        const id = row.dataset.ticketId;
        origin = row.querySelector('a');
        menu.elements.ticket_id.value = id;
        button.textContent = 'Delete #' + id + ' from my queue';
        menu.hidden = false;
        menu.style.left = Math.max(0, Math.min(x, innerWidth - menu.offsetWidth)) + 'px';
        menu.style.top = Math.max(0, Math.min(y, innerHeight - menu.offsetHeight)) + 'px';
        button.focus({preventScroll:true});
    }
    document.addEventListener('contextmenu', event => {
        const row = event.target.closest('tr[data-ticket-id]');
        if (!row || button.disabled) return;
        event.preventDefault();
        open(row, event.clientX, event.clientY);
    });
    document.addEventListener('keydown', event => {
        if (event.key === 'Escape' && !menu.hidden) close(true);
        if (event.key === 'ContextMenu' || (event.shiftKey && event.key === 'F10')) {
            const row = event.target.closest('tr[data-ticket-id]');
            if (!row || button.disabled) return;
            event.preventDefault();
            const box = event.target.getBoundingClientRect();
            open(row, box.left, box.bottom);
        }
    });
    document.addEventListener('pointerdown', event => { if (!menu.contains(event.target)) close(); });
    menu.addEventListener('focusout', event => { if (!menu.contains(event.relatedTarget)) close(); });
    window.addEventListener('resize', () => close());
    document.addEventListener('scroll', () => close(), true);
    menu.addEventListener('submit', async event => {
        event.preventDefault();
        if (button.disabled) return;
        button.disabled = true;
        try {
            const response = await fetch(menu.getAttribute('action'), {method:'POST', body:new FormData(menu), redirect:'error'});
            if (response.status !== 204) throw new Error();
            window.location.reload();
        } catch {
            button.disabled = false;
            close(true);
            window.alert('Could not confirm deletion. Refresh the queue and check your sign-in before retrying.');
        }
    });
})();
