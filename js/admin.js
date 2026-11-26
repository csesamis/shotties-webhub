// Approve / Reject without reloading the page. Without JavaScript the buttons still work as normal forms.
(function () {
    'use strict';
    if (window.adminStatusBound) { return; }
    window.adminStatusBound = true;

    document.addEventListener('submit', async function (event) {
        const form = event.target;
        if (!(form instanceof HTMLFormElement) || !form.classList.contains('js-status')) { return; }
        event.preventDefault();

        const row = form.closest('tr');
        const live = document.getElementById('admin-live');
        const buttons = row.querySelectorAll('.row-actions button');
        buttons.forEach(function (b) { b.disabled = true; });

        try {
            const response = await fetch(location.href, {
                method: 'POST',
                body: new FormData(form),
                headers: { 'X-Requested-With': 'fetch' }
            });
            const data = await response.json();
            if (!response.ok || !data.ok) { throw new Error('Request failed'); }

            row.querySelector('.status-cell').innerHTML = data.badge;
            row.querySelector('[data-action="approve"]').disabled = data.status === 'approved';
            row.querySelector('[data-action="reject"]').disabled = data.status === 'rejected';
            if (live) { live.textContent = data.message; }
        } catch (error) {
            // Fall back to a normal form post so the action still happens.
            form.submit();
        }
    });
})();
