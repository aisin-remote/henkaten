(function () {
    'use strict';
    const kinds = { incident: 'Alert abnormality', progress: 'Hasil penanganan', approval: 'Hasil approval' };
    function text(tag, value, className) {
        const element = document.createElement(tag);
        element.textContent = value;
        if (className) element.className = className;
        return element;
    }
    async function load(modal) {
        const panels = Array.from(modal.querySelectorAll('[data-wa-monitor]'));
        if (!panels.length) return;
        const refreshButtons = panels.flatMap(panel => Array.from(panel.querySelectorAll('[data-wa-refresh]')));
        refreshButtons.forEach(button => button.disabled = true);
        try {
            const response = await fetch(panels[0].dataset.waUrl, { cache: 'no-store', headers: { Accept: 'application/json' } });
            if (!response.ok || response.redirected) throw new Error();
            const data = await response.json();
            panels.forEach(panel => {
                const list = panel.querySelector('[data-wa-list]');
                list.replaceChildren();
                const deliveries = data.deliveries.filter(delivery => panel.dataset.waKind.split(',').includes(delivery.kind));
                if (!deliveries.length) list.append(text('p', 'Belum ada catatan pengiriman untuk kejadian ini.', 'text-muted small mb-2'));
                deliveries.forEach(delivery => {
                    const row = document.createElement('div');
                    row.className = 'border-top py-2';
                    const heading = document.createElement('div');
                    heading.className = 'd-flex flex-wrap align-items-center gap-2';
                    heading.append(text('b', kinds[delivery.kind] || 'Notifikasi'));
                    const color = delivery.status === 'accepted' ? 'success' : delivery.status === 'failed' ? 'danger' : 'warning';
                    heading.append(text('span', delivery.label, 'badge bg-light-' + color));
                    row.append(heading, text('small', delivery.time + ' · ' + delivery.attempts + ' percobaan', 'text-muted'));
                    if (delivery.error) row.append(text('p', delivery.error, 'text-muted small my-1'));
                    if (delivery.retry_url) {
                        const button = text('button', 'Kirim ulang', 'btn btn-light btn-sm mt-2');
                        button.type = 'button';
                        button.addEventListener('click', async function () {
                            button.disabled = true;
                            try {
                                const result = await fetch(delivery.retry_url, {
                                    method: 'POST', headers: { Accept: 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content },
                                });
                                const payload = await result.json();
                                if (!result.ok) throw new Error(payload.message || 'Pengiriman belum dapat diulang.');
                                window.appToast?.('success', payload.message);
                                await load(modal);
                            } catch (error) {
                                window.appToast?.('error', error.message || 'Tidak dapat menghubungi server.');
                                button.disabled = false;
                            }
                        });
                        row.append(button);
                    }
                    list.append(row);
                });
            });
        } catch (_) {
            panels.forEach(panel => panel.querySelector('[data-wa-list]').replaceChildren(text('p', 'Status belum dapat dimuat. Coba Segarkan.', 'text-muted small mb-2')));
        } finally { refreshButtons.forEach(button => button.disabled = false); }
    }
    document.addEventListener('shown.bs.modal', event => load(event.target));
    document.addEventListener('click', event => {
        const button = event.target.closest('[data-wa-refresh]');
        if (button) load(button.closest('.modal'));
    });
})();
