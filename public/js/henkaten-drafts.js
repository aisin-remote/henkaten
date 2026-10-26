(function () {
    'use strict';
    const prefix = 'hk-draft:' + document.body.dataset.userId + ':';
    const cleared = document.body.dataset.clearedDraft;
    try { if (cleared && cleared.startsWith(prefix)) localStorage.removeItem(cleared); } catch (_) {}

    function fields(form) {
        return Array.from(form.elements).filter(el => el.name && !el.disabled
            && ['INPUT', 'SELECT', 'TEXTAREA'].includes(el.tagName)
            && !['hidden', 'file', 'submit', 'button', 'password'].includes(el.type));
    }
    function init(form) {
        if (form._draft) return;
        const key = prefix + form.dataset.draft;
        const banner = document.createElement('div');
        banner.className = 'alert alert-light border small d-flex flex-wrap align-items-center gap-2';
        banner.setAttribute('role', 'status');
        const message = document.createElement('span');
        message.className = 'me-auto';
        const restore = document.createElement('button');
        restore.type = 'button'; restore.className = 'btn btn-light btn-sm'; restore.textContent = 'Pulihkan';
        const discard = document.createElement('button');
        discard.type = 'button'; discard.className = 'btn btn-light btn-sm'; discard.textContent = 'Hapus draft';
        banner.append(message, restore, discard);
        (form.querySelector('.modal-body') || form).prepend(banner);
        const marker = document.createElement('input');
        marker.type = 'hidden'; marker.name = '_draft_key'; marker.value = key; form.append(marker);
        let saved = null;
        try {
            const raw = JSON.parse(localStorage.getItem(key));
            if (raw && Array.isArray(raw.fields)) saved = raw;
        } catch (_) {}
        restore.hidden = !saved;
        discard.hidden = !saved;
        message.textContent = saved ? 'Ada draft sebelumnya. Pulihkan untuk melanjutkan; lampiran perlu dipilih ulang.'
            : 'Draft tersimpan otomatis di browser ini. Lampiran perlu dipilih ulang setelah refresh.';

        restore.addEventListener('click', function () {
            const current = fields(form);
            for (const item of saved.fields) {
                if (!item || typeof item.name !== 'string' || !Number.isInteger(item.index)) continue;
                const el = current.filter(el => el.name === item.name)[item.index];
                if (!el || el.type !== item.type) continue;
                if (['radio', 'checkbox'].includes(el.type)) el.checked = !!item.checked;
                else if (el.tagName === 'SELECT' && el.multiple) {
                    for (const option of el.options) option.selected = Array.isArray(item.value) && item.value.includes(option.value);
                } else el.value = item.value;
                if (window.jQuery) jQuery(el).trigger('change');
                else el.dispatchEvent(new Event('change', { bubbles: true }));
                const picker = window.jQuery && jQuery(el).data('daterangepicker');
                if (picker && el.value.includes(' - ')) {
                    const dates = el.value.split(' - '); picker.setStartDate(dates[0]); picker.setEndDate(dates[1]);
                }
            }
            const period = form.querySelector('[name="planned"]')?.value ? 'planned' : 'unplanned';
            const tab = form.querySelector('[data-bs-toggle="tab"][href^="#' + period + '-"]');
            if (tab) bootstrap.Tab.getOrCreateInstance(tab).show();
            restore.hidden = true;
            message.textContent = 'Draft dipulihkan. Periksa kembali isian dan pilih ulang lampiran sebelum menyimpan.';
        });
        discard.addEventListener('click', function () {
            try { localStorage.removeItem(key); saved = null; restore.hidden = true; discard.hidden = true;
                message.textContent = 'Draft dihapus. Isian yang sedang terbuka tetap tersedia.';
            } catch (_) { message.textContent = 'Draft tidak dapat dihapus dari browser ini.'; }
        });
        form._draft = { key, save() {
            const seen = {};
            const values = fields(form).map(el => ({
                name: el.name, type: el.type, index: (seen[el.name] = (seen[el.name] || 0) + 1) - 1,
                value: el.multiple ? Array.from(el.selectedOptions, option => option.value) : el.value,
                checked: el.checked,
            }));
            try {
                localStorage.setItem(key, JSON.stringify({ fields: values }));
                discard.hidden = false;
                message.textContent = 'Draft tersimpan otomatis. Lampiran tidak ikut disimpan.';
            } catch (_) { message.textContent = 'Draft belum bisa disimpan di browser ini. Jangan tutup form sebelum menyimpan.'; }
        }};
    }
    document.addEventListener('shown.bs.modal', event => {
        event.target.querySelectorAll('form[data-draft]').forEach(init);
    });
    function save(event) {
        const form = event.target.closest('form[data-draft]');
        if (!form) return;
        init(form); form._draft.save();
    }
    document.addEventListener('input', save);
    document.addEventListener('change', save);
    // Select2 dan daterangepicker memicu event jQuery, bukan selalu event DOM.
    if (window.jQuery) jQuery(document).on('change.hkDraft apply.daterangepicker.hkDraft cancel.daterangepicker.hkDraft', 'form[data-draft] :input', save);
    document.addEventListener('submit', save, true);
})();
