(() => {
    const root = document.getElementById('shiftTimeline');
    if (!root) return;
    const track = root.querySelector('.st-track');
    const info = root.querySelector('.st-info');
    const totals = root.querySelector('.st-totals');
    const note = root.querySelector('.st-note');
    const period = root.querySelector('[data-period]');
    const controls = root.querySelector('.st-controls');
    const [previous, nextPeriod] = controls.querySelectorAll('button');
    const labels = {running:'Running', henkaten:'Henkaten', stop:'Stop', off:'Off', unknown:'Belum tercatat'};
    const icons = {running:'●', henkaten:'▲', stop:'✕', off:'Z', unknown:'?'};
    const clock = new Intl.DateTimeFormat('en-GB',{hour:'2-digit',minute:'2-digit',timeZone:root.dataset.zone});
    const time = value => clock.format(value * 1000);
    const duration = seconds => {
        if (seconds < 60) return seconds+' dtk';
        const hours = Math.floor(seconds/3600);
        const minutes = Math.floor(seconds/60)%60;
        return [hours && hours+' jam', minutes && minutes+' mnt'].filter(Boolean).join(' ');
    };
    const element = (tag, cls, text) => {
        const node = document.createElement(tag);
        node.className = cls;
        node.textContent = text;
        return node;
    };
    let data, selected, caseIndex = 0, currentIndex = -1;
    previous.onclick = () => show(currentIndex < 0 ? data.segments.length-1 : currentIndex-1);
    nextPeriod.onclick = () => show(currentIndex+1);
    const describe = s => time(s.from)+' – '+(data.active && s.to === data.now ? 'sekarang' : time(s.to))+' · '+duration(s.to-s.from);

    function show(index) {
        currentIndex = index;
        previous.disabled = index === 0;
        nextPeriod.disabled = index === data.segments.length-1;
        track.querySelectorAll('button').forEach((b,i) => b.setAttribute('aria-pressed', String(i === index)));
        if (index < 0) {
            selected = null;
            controls.querySelector('span').textContent = data.segments.length+' periode';
            info.hidden = true;
            info.replaceChildren();
            return;
        }
        const segment = data.segments[index];
        controls.querySelector('span').textContent = (index+1)+' / '+data.segments.length;
        if (selected !== segment.from) caseIndex = 0;
        selected = segment.from;
        const {status, ids, types} = segment;
        if (caseIndex >= ids.length) caseIndex = 0;
        info.hidden = false;
        info.replaceChildren(element('b','st-label st-'+status,icons[status]+' '+labels[status]));
        const body = element('div','st-text','');
        body.append(element('strong','',describe(segment)));
        info.append(body);
        if (ids.length > 1) {
            const next = element('button','btn btn-light btn-sm', (caseIndex+1)+' / '+ids.length+' ›');
            next.type = 'button';
            next.setAttribute('aria-label','Kasus terkait berikutnya');
            next.onclick = () => {
                caseIndex = (caseIndex+1)%ids.length;
                show(index);
                info.querySelector('button').focus();
            };
            info.append(next);
        }
        const id = ids[caseIndex];
        const record = data.cases[id];
        if (record) {
            const retained = status === 'henkaten' && record.status === 'stop';
            const text = [record.type,record.number,retained ? 'Stop selesai, status Henkaten bertahan hingga akhir shift.' : record.text].filter(Boolean).join(' · ');
            body.append(element('div','',text));
            const link = element(root.dataset.trialLine ? 'button' : 'a','btn btn-light btn-sm','Detail kasus');
            if (root.dataset.trialLine) link.type = 'button';
            else link.href = record.url;
            link.onclick = event => {
                if (event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return;
                window.pastikanModal(id+'Detail');
                if (document.getElementById(id+'Detail')) {
                    event.preventDefault();
                    window.openBsModal(id+'Detail');
                }
            };
            info.append(link);
        } else if (status !== 'running') {
            const fallback = {off:'Line dinonaktifkan.', unknown:'Belum ada riwayat untuk periode ini.'};
            body.append(element('div','',fallback[status] || 'Status 4M · '+types.join(', ').toUpperCase()));
        }
    }

    function render(snapshot) {
        data = snapshot;
        const {shift,start,end,now,segments} = data;
        note.textContent = shift ? '' : 'Jadwal shift produksi belum tersedia.';
        period.textContent = shift || '';
        info.hidden = track.hidden = controls.hidden = true;
        track.replaceChildren();
        totals.replaceChildren();
        if (!shift) return;
        track.hidden = false;
        const sums = {};
        const width = end-start;
        const percent = seconds => 100*seconds/width+'%';
        const pixels = track.clientWidth;
        controls.hidden = segments.length < 2 || !segments.some(s => (s.to-s.from)/width*pixels < 32);
        for (const [i,s] of segments.entries()) {
            const seconds = s.to-s.from;
            sums[s.status] = (sums[s.status] || 0)+seconds;
            const b = element('button','st-segment st-'+s.status,seconds/width*pixels > 17 ? icons[s.status] : '');
            b.type = 'button';
            b.style.width = percent(seconds);
            b.setAttribute('aria-label',labels[s.status]+' '+describe(s));
            b.title = b.getAttribute('aria-label');
            b.onclick = () => show(i === currentIndex ? -1 : i);
            track.append(b);
        }
        for (const [key,label] of Object.entries(labels)) {
            if (!sums[key]) continue;
            const item = element('span','st-'+key,'');
            item.append(element('i','',icons[key]),' '+label+' ',element('b','',duration(sums[key])));
            totals.append(item);
        }
        const tick = (at,cls,label) => {
            const item = element('span','st-tick '+cls,label);
            item.style.left = percent(at-start);
            track.append(item);
        };
        tick(start,'first',time(start));
        tick(end,'last',time(end));
        let last = start;
        const gap = 57*width/Math.max(1,pixels);
        for (const s of segments) {
            if (s.from-last < gap || end-s.from < gap) continue;
            tick(s.from,'',time(s.from));
            last = s.from;
        }
        const marker = element('span','st-now','');
        marker.style.left = percent(now-start);
        track.append(marker);
        tick(now,'now',(data.active ? 'Sekarang · ' : 'Akhir · ')+time(now));
        track.lastChild.style.left = 'clamp(62px,'+percent(now-start)+',calc(100% - 62px))';
        if (!segments.length) {
            note.textContent = 'Shift baru dimulai.';
            return;
        }
        show(segments.findIndex(s => s.from === selected));
        const latest = segments[segments.length-1].status;
        const banner = root.closest('.line-overview').querySelector('.overall-badge');
        if (data.active && latest !== 'unknown' && latest !== banner.textContent.trim().toLowerCase()) {
            note.textContent = 'Status terbaru berbeda dari banner. ';
            const reload = element('button','btn btn-light btn-sm','Segarkan halaman');
            reload.type = 'button';
            reload.onclick = () => root.dataset.trialLine ? window.parent.trialHost.render() : window.location.reload();
            note.append(reload);
        }
    }

    let loading = false, pending = false, timer, eventTimer;
    async function refresh() {
        if (document.hidden) return;
        if (loading) { pending = true; return; }
        loading = true;
        clearTimeout(timer);
        try {
            if (root.dataset.trialLine) {
                render(window.parent.trialHost.timeline(root.dataset.trialLine));
            } else {
                const response = await fetch(root.dataset.url, {cache:'no-store',headers:{Accept:'application/json'},
                    signal:AbortSignal.timeout?.(10000)});
                if (!response.ok || response.redirected) throw new Error();
                const snapshot = await response.json();
                if (!document.hidden) render(snapshot);
            }
        } catch {
            note.textContent = 'Timeline gagal diperbarui. Mencoba lagi dalam satu menit.';
        } finally {
            loading = false;
            timer = setTimeout(refresh, pending ? 500 : 60000);
            pending = false;
        }
    }
    document.addEventListener('henkaten:line-updated', () => {
        // Event timestamps have second precision. Wait for the first full second of a new status.
        clearTimeout(eventTimer);
        eventTimer = setTimeout(refresh, 1100);
    });
    document.addEventListener('visibilitychange', () => document.hidden ? clearTimeout(timer) : refresh());
    window.addEventListener('pageshow', e => { if (e.persisted) refresh(); });
    if (window.ResizeObserver) {
        let width = root.clientWidth;
        new ResizeObserver(() => {
            if (width !== root.clientWidth) {
                width = root.clientWidth;
                if (data) render(data);
            }
        }).observe(root);
    }
    refresh();
})();
