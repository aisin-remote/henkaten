(() => {
    const dialog = document.getElementById('hkSearch');
    if (!dialog || typeof dialog.showModal !== 'function') return;
    const input = dialog.querySelector('input');
    const list = dialog.querySelector('.hk-search-results');
    const status = dialog.querySelector('[role="status"]');
    const icons = {Menu:'layout-grid', Line:'building-factory', Karyawan:'user', Mesin:'settings', Kasus:'file-description', Origin:'building'};
    const trial = document.body.hasAttribute('data-trial-account');
    let timer, request, index = -1;

    function navigation(term) {
        const links = [...document.querySelectorAll('.app-nav-sub > a.app-nav-link, .kiosk-bar > a')];
        const entries = links.map(a => ({label:a.querySelector('span')?.textContent.trim() || a.textContent.trim(),url:a.href}));
        const groups = {Menu:entries.filter(item => item.label.toLowerCase().includes(term))};
        if (!term) groups.Menu = groups.Menu.slice(0, 6);
        const plants = [...document.querySelectorAll('.kiosk-content a.card[href*="/dashboard/"]')];
        if (plants.length) groups.Origin = plants.map(a => ({label:a.querySelector('.card-body > div').textContent.trim(),url:a.href}))
            .filter(item => item.label.toLowerCase().includes(term));
        return groups;
    }

    function localData(term) {
        const state = window.parent.trialHost.state;
        const active = rows => rows.filter(r => r.originId === state.originId && r.active !== false);
        const lines = active(state.lines);
        const matches = rows => rows.filter(r => (r.label+' '+(r.hint || '')).toLowerCase().includes(term)).slice(0,5);
        const id = row => encodeURIComponent(row.id);
        return {
            Line:matches(lines.map(r => ({label:r.name,url:'/line/'+id(r)}))),
            Karyawan:matches(active(state.employees).map(r => ({label:r.name,hint:r.npk,url:'/employee/'+id(r)+'/detail'}))),
            Mesin:matches(active(state.machines || []).map(r => ({label:r.code,hint:r.name,url:'/machines/'+id(r)+'/history'}))),
            Kasus:matches(state.incidents.filter(r => lines.some(l => l.id === r.lineId)).map(r =>
                ({label:r.caseNumber,hint:r.abnormality,url:'/henkaten/'+id(r)})))
        };
    }

    function select(i) {
        const links = list.querySelectorAll('a');
        if (!links.length) return;
        links[index]?.classList.remove('is-selected');
        index = (i + links.length) % links.length;
        links[index].classList.add('is-selected');
        links[index].scrollIntoView({block:'nearest'});
    }

    function render(groups, message = '') {
        list.replaceChildren();
        index = -1;
        for (const [group, rows] of Object.entries(groups)) {
            if (!rows.length) continue;
            const heading = document.createElement('strong');
            heading.textContent = group;
            list.append(heading);
            for (const row of rows) {
                const a = document.createElement('a');
                a.href = row.url;
                const icon = document.createElement('i');
                icon.className = 'ti ti-'+icons[group];
                const text = document.createElement('span');
                text.textContent = row.label;
                if (row.hint) {
                    const hint = document.createElement('small');
                    hint.textContent = row.hint;
                    text.append(hint);
                }
                a.append(icon,text);
                list.append(a);
            }
        }
        const total = list.querySelectorAll('a').length;
        status.textContent = message || (total ? total+' hasil' : 'Tidak ada hasil');
        if (!total) list.textContent = message || 'Tidak ada hasil untuk pencarian ini.';
        else select(0);
    }

    function cancel() {
        clearTimeout(timer);
        request?.abort();
    }
    function search() {
        cancel();
        const term = input.value.trim().toLowerCase();
        const menus = navigation(term);
        if (term.length < 2 || (!trial && !dialog.dataset.url)) {
            render(menus, term.length === 1 ? 'Ketik minimal 2 karakter' : '');
            return;
        }
        if (trial) return render({...menus,...localData(term)});
        render(menus,'Mencari…');
        timer = setTimeout(async () => {
            const controller = request = new AbortController();
            try {
                const url = new URL(dialog.dataset.url);
                url.searchParams.set('q', term);
                const response = await fetch(url, {headers:{Accept:'application/json'}, signal:controller.signal, cache:'no-store'});
                if (!response.ok || response.redirected) throw new Error();
                const rows = await response.json();
                if (!controller.signal.aborted) render({...menus,...rows});
            } catch {
                if (!controller.signal.aborted) render(menus, 'Data gagal dimuat. Coba lagi.');
            }
        }, 250);
    }
    function open() {
        if (!dialog.open) {
            dialog.showModal();
            input.value = '';
            search();
        }
        input.focus();
    }
    document.getElementById('openGlobalSearch').addEventListener('click', open);
    dialog.querySelector('.btn-close').addEventListener('click', () => dialog.close());
    dialog.addEventListener('close', cancel);
    dialog.addEventListener('click', e => {
        if (e.target === dialog || e.target.closest('a')) dialog.close();
    });
    input.addEventListener('input', search);
    document.addEventListener('keydown', e => {
        if ((e.ctrlKey || e.metaKey) && e.key.toLowerCase() === 'k' && !e.altKey && !e.shiftKey) {
            if (document.querySelector('.modal.show,dialog[open]:not(#hkSearch)')) return;
            e.preventDefault();
            e.stopPropagation();
            open();
        }
    }, true);
    dialog.addEventListener('keydown', e => {
        e.stopPropagation();
        if (e.isComposing) return;
        if (e.key === 'Escape') {
            e.preventDefault();
            dialog.close();
        } else if (e.target === input && ['ArrowUp','ArrowDown','Enter'].includes(e.key)) {
            e.preventDefault();
            if (e.key === 'Enter') list.querySelector('.is-selected')?.click();
            else select(index + (e.key === 'ArrowDown' ? 1 : -1));
        }
    });
})();
