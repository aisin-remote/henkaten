(() => {
    const map = document.getElementById('lineMachineMap');
    if (!map) return;
    const layer = map.querySelector('.machine-map-layer');
    const motion = document.getElementById('machineMapMotion');
    let machines = JSON.parse(document.getElementById('machineMapInitial').textContent);
    let statuses = null;
    const detail = document.getElementById('machineDetail');
    let selected = null;
    let trigger = null;
    function showDetail() {
        if (!detail || !selected) return;
        const machine = machines.find(item => String(item.id) === selected);
        if (!machine) {
            selected = null;
            detail.hidden = true;
            return;
        }
        const field = key => detail.querySelector('[data-machine-' + key + ']');
        detail.dataset.machineStatus = machine.status;
        document.getElementById('machineDetailTitle').textContent = machine.code;
        field('name').textContent = machine.name;
        field('state').textContent = machine.status.toUpperCase();
        field('count').textContent = machine.open_count;
        field('time').textContent = machine.open_count && machine.since ? lamanya(machine.since) : '-';
        field('stage').textContent = machine.stage;
        field('case').hidden = !(machine.open_count || machine.done_count);
        field('case').href = machine.url;
        field('history').href = machine.history_url;
        detail.hidden = false;
    }
    if (detail) {
        let press = null;
        const target = '.iso-equipment[data-machine-id]:not([data-machine-id=""]), .iso-callout[data-machine-id]';
        const open = group => {
            trigger = group;
            selected = group.dataset.machineId;
            showDetail();
            detail.querySelector('[data-machine-close]').focus({preventScroll:true});
            detail.scrollIntoView({block:'nearest'});
        };
        const close = () => {
            selected = null;
            detail.hidden = true;
            if (trigger?.isConnected) trigger.focus({preventScroll:true});
        };
        detail.querySelector('[data-machine-close]').addEventListener('click', close);
        document.addEventListener('keydown', event => {
            if (event.key === 'Escape' && !detail.hidden) close();
            const group = event.target.closest?.(target);
            if (group && ['Enter', ' '].includes(event.key)) {
                event.preventDefault();
                open(group);
            }
        });
        map.addEventListener('pointerdown', event => {
            const group = event.target.closest(target);
            press = group && event.button === 0 && event.isPrimary && !event.shiftKey
                ? {group, id:event.pointerId, x:event.clientX, y:event.clientY} : null;
        });
        document.addEventListener('pointermove', event => {
            if (press && Math.hypot(press.x - event.clientX, press.y - event.clientY) > 6) press = null;
        });
        document.addEventListener('pointercancel', () => { press = null; });
        document.addEventListener('pointerup', event => {
            const down = press;
            press = null;
            if (down && down.id === event.pointerId && down.group.isConnected
                && Math.hypot(down.x - event.clientX, down.y - event.clientY) <= 6) open(down.group);
        });
    }

    function paint() {
        if (statuses) {
            const svg = map.querySelector('.iso-svg');
            svg.dataset.mesin = statuses.machine;
            svg.dataset.method = statuses.method;
            svg.dataset.material = statuses.material;
            svg.querySelectorAll('.iso-man').forEach(person => person.dataset.st = statuses.man);
            map.querySelectorAll('.line-map-pin').forEach(pin => pin.classList.toggle('is-hen', statuses.man !== 'running'));
        }
        const byObject = new Map(machines.map(item => [String(item.object_id), item]));
        map.querySelectorAll('.iso-equipment[data-footprint]').forEach(group => {
            const machine = byObject.get(group.dataset.footprint);
            group.dataset.machineId = machine?.id || '';
            group.dataset.machineStatus = machine?.status || 'unmapped';
            group.dataset.machineAlert = machine?.open_count ? '1' : '0';
            if (machine) {
                group.setAttribute('role', 'button');
                group.setAttribute('tabindex', '0');
                group.setAttribute('aria-label', machine.label);
                group.setAttribute('aria-controls', 'machineDetail');
            } else {
                for (const attribute of ['role', 'tabindex', 'aria-label', 'aria-controls']) group.removeAttribute(attribute);
            }
            const title = group.querySelector(':scope > title');
            if (title) {
                title.textContent = machine?.label || group.dataset.mapLabel || '';
            }
        });
        layer.replaceChildren(...machines.map(machine => {
            const [x0,y0,x1,y1] = machine.bounds;
            const anchor = document.createElement('a');
            anchor.className = 'machine-map-pin';
            anchor.href = machine.url;
            anchor.dataset.machineId = machine.id;
            anchor.dataset.machineStatus = machine.status;
            anchor.dataset.machineAlert = machine.open_count ? '1' : '0';
            anchor.title = machine.label;
            anchor.setAttribute('aria-label',machine.label);
            Object.assign(anchor.style,{left:`${x0*100}%`,top:`${y0*100}%`,width:`${(x1-x0)*100}%`,height:`${(y1-y0)*100}%`});
            const label = document.createElement('span'); label.textContent = machine.code;
            anchor.append(label);
            return anchor;
        }));
        labelMesin();
    }
    const NS = 'http://www.w3.org/2000/svg';
    function lamanya(sejak) {
        const menit = Math.max(0, Math.round((Date.now() - Date.parse(sejak)) / 60000));
        if (menit < 60) return `${menit}m`;
        const jam = Math.floor(menit / 60);
        return jam < 24 ? `${jam}j ${menit % 60}m` : `${Math.floor(jam / 24)}h ${jam % 24}j`;
    }
    let names = false;
    let frame = 0;
    function scheduleLabels() {
        if (!frame) frame = requestAnimationFrame(() => {
            frame = 0;
            positionLabels();
        });
    }

    // Work in CSS pixels: zoom changes where each label points, not its touch target.
    function positionLabels() {
        const svg = map.querySelector('.iso-svg');
        const stage = map.querySelector('.iso-stage');
        if (!stage || !stage.clientWidth || document.hidden) return;
        const root = stage.closest('.line-map-iso');
        const overlay = stage.querySelector('.iso-labels');
        const lines = stage.querySelector('.iso-leaders');
        const extra = root.querySelector('.iso-extra');
        const rect = stage.getBoundingClientRect();
        const matrix = svg.getScreenCTM();
        if (!matrix) return;
        const method = ['stop', 'henkaten'].includes(svg.dataset.method);
        const labels = root.querySelectorAll('.iso-pos, .iso-callout');
        for (const label of labels) label.hidden = false;
        const items = Array.from(labels, label => {
            const d = label.dataset;
            const worker = d.nama !== undefined;
            const x = Number(d.x) * matrix.a + matrix.e - rect.left;
            const y = Number(d.y) * matrix.d + matrix.f - rect.top;
            const lift = worker ? (method && d.hadir === '1' ? 79 : 46) * matrix.d : 0;
            const priority = {stop:0, henkaten:1, selesai:4}[d.machineStatus] ?? (d.station === 'present' ? 3 : 2);
            return {label, x, y, lift, priority, w:label.offsetWidth, h:label.offsetHeight, stroke:getComputedStyle(label).borderTopColor};
        });
        const used = [];
        // Leave the heads and Method pins visible even when an alert is nearby.
        for (const item of items) {
            if (!item.lift || !Number.isFinite(item.x)) continue;
            used.push({left:item.x-7, right:item.x+7, top:item.y-item.lift, bottom:item.y});
        }
        const paths = [];
        items.sort((a,b) => a.priority-b.priority || a.y-b.y || a.x-b.x);
        for (const {label,x,y,lift,w,h,stroke} of items) {
            const placed = Number.isFinite(x) && x >= 0 && y >= 0 && x <= rect.width && y <= rect.height;
            label.hidden = Number.isFinite(x) && !placed;
            if (label.hidden) continue;
            let slot = null;
            if (placed && w + 4 <= rect.width && h <= 46) {
                const anchor = Math.max(0, y - lift);
                const left = Math.min(rect.width - w - 2, Math.max(2,x - w/2));
                const top = Math.max(2,anchor - h - 9);
                const candidates = [[left,top], [left,top-h-5], [x-w-10,anchor-h/2],
                    [x+10,anchor-h/2], [left,y+10], [left,top-2*(h+5)], [left,y+h+15]];
                // Try the free edges of existing labels before falling back to the list.
                for (const r of used) {
                    candidates.push([r.left-w-6,top], [r.right+6,top], [left,r.top-h-6], [left,r.bottom+6]);
                }
                const distance = ([a,b]) => Math.hypot(a-left,b-top);
                candidates.sort((a,b) => distance(a)-distance(b));
                for (const [a,b] of candidates) {
                    if (a < 2 || a+w > rect.width-2 || b < 2 || b+h > rect.height-2) continue;
                    if (distance([a,b]) > 115) break;
                    if (used.some(r => a < r.right+4 && a+w+4 > r.left && b < r.bottom+4 && b+h+4 > r.top)) continue;
                    slot = {left:a, top:b, right:a+w, bottom:b+h};
                    break;
                }
            }
            if (!slot) {
                if (label.parentNode !== extra) extra.append(label);
                continue;
            }
            used.push(slot);
            if (label.parentNode !== overlay) overlay.append(label);
            label.style.left = slot.left + 'px';
            label.style.top = slot.top + 'px';
            const path = document.createElementNS(NS, 'path');
            const end = Math.max(0, y-lift);
            path.setAttribute('d', 'M' + (slot.left + w/2) + ',' + (slot.top + h/2) + ' L' + x + ',' + end
                + ' m-2,0 a2,2 0 1,0 4,0 a2,2 0 1,0 -4,0');
            path.setAttribute('stroke', stroke);
            paths.push(path);
        }
        lines.replaceChildren(...paths);
    }

    function labelMesin() {
        if (document.hidden) return;
        showDetail();
        const svg = map.querySelector('.iso-svg');
        const overlay = map.querySelector('.iso-labels');
        if (!svg || !overlay) return;
        const root = overlay.closest('.line-map-iso');
        root.querySelector('[data-iso-names]').checked = names;
        root.classList.toggle('with-names', names);
        if (root.hidden) return;
        const existing = new Map(Array.from(root.querySelectorAll('.iso-callout'), tag => [tag.dataset.machineId,tag]));
        for (const machine of machines) {
            const done = machine.status === 'selesai';
            if (!done && (!machine.open_count || !machine.since)) continue;
            const group = svg.querySelector(`.iso-equipment[data-footprint="${machine.object_id}"]`);
            const box = group?.getBBox();
            if (!box?.width) continue;
            const id = String(machine.id);
            let tag = existing.get(id);
            existing.delete(id);
            if (!tag) {
                tag = document.createElement('button');
                tag.type = 'button';
                tag.className = 'iso-callout';
                tag.dataset.machineId = id;
                tag.setAttribute('aria-controls', 'machineDetail');
                const code = document.createElement('b');
                code.className = 'iso-callout-teks';
                tag.append(code,document.createElement('span'));
                overlay.append(tag);
            }
            tag.dataset.machineStatus = machine.status;
            tag.dataset.x = box.x + box.width/2;
            tag.dataset.y = box.y;
            tag.title = machine.label;
            tag.firstElementChild.textContent = machine.code;
            tag.lastElementChild.textContent = done ? 'Selesai' : lamanya(machine.since);
        }
        existing.forEach(tag => tag.remove());
        positionLabels();
    }
    document.addEventListener('change', event => {
        if (!event.target.matches('[data-iso-names]')) return;
        names = event.target.checked;
        map.querySelector('.line-map-iso').classList.toggle('with-names', names);
        positionLabels();
    });
    document.addEventListener('henkaten:map-viewport', scheduleLabels);
    if (window.ResizeObserver) new ResizeObserver(scheduleLabels).observe(map);
    document.fonts?.ready.then(scheduleLabels);
    setInterval(labelMesin, 30000);

    motion.addEventListener('click', () => {
        const paused = map.dataset.machinePaused !== 'true';
        map.dataset.machinePaused = String(paused);
        motion.setAttribute('aria-pressed', String(paused));
        motion.textContent = paused ? 'Lanjutkan kedip' : 'Jeda kedip';
    });
    document.addEventListener('henkaten:map-visible', labelMesin);
    paint();
    if (map.dataset.trial === '1' || !map.querySelector('.iso-svg')) return;

    const views = new Map();
    const current = () => map.querySelector('.line-map-iso');
    const direction = () => Number(current()?.dataset?.arah || 0);

    function swap(next, rotate, changed = false) {
        const previous = current();
        next.hidden = previous.hidden;
        if (rotate) {
            previous.querySelector('.iso-kartu')?.remove();
            previous.removeAttribute('data-putar');
            previous.removeAttribute('data-geser');
            previous.removeAttribute('data-memuat');
            if (!changed) views.set(direction(), previous);
        } else if (previous.hasAttribute('data-zoom')) {
            const before = previous.querySelector('.iso-svg');
            const after = next.querySelector('.iso-svg');
            after.dataset.vbAsal = after.getAttribute('viewBox');
            after.setAttribute('viewBox', before.getAttribute('viewBox'));
            next.setAttribute('data-zoom', '');
        }
        previous.replaceWith(next);
        if (rotate) {
            views.delete(direction());
            const url = new URL(location.href);
            url.searchParams.set('arah', direction());
            history.replaceState(history.state, '', url);
        }
    }

    let lastRows, lastPeople;
    function updateSummary(data) {
        const overall = document.querySelector('[data-line-overall]');
        overall.className = 'overall ' + data.overallClass;
        overall.querySelector('.bigstate i').className = 'sh sh-' + data.shape;
        overall.querySelector('.overall-badge').textContent = data.overall;
        overall.querySelector('[data-line-pending]').textContent = data.pending;
        document.querySelectorAll('[data-line-count]').forEach(el => el.textContent = data.count);
        const locked = !['RUNNING', 'OFF'].includes(data.overall);
        document.querySelector('[data-line-power]').hidden = locked;
        document.querySelector('[data-power-save]').disabled = locked;
        document.querySelector('[data-power-card]').className = 'card overflow-hidden card-hover bg-' + data.color;
        document.querySelector('[data-power-status]').textContent = data.overall;
        document.querySelector('[data-power-shape]').className = 'ti ti-' + data.shape;
        const rows = document.querySelector('[data-line-status]');
        const people = document.querySelector('[data-line-people]');
        if (lastRows !== data.statusRows) {
            rows.innerHTML = data.statusRows;
            lastRows = data.statusRows;
        }
        if (lastPeople !== data.people) {
            lastPeople = data.people;
            const scroll = people.querySelector('.card-body').scrollTop;
            people.innerHTML = data.people;
            people.querySelector('.card-body').scrollTop = scroll;
        }
    }

    function apply(data, angle, rotate) {
        if (!Array.isArray(data.machines)) throw new Error('Format status map tidak valid.');
        if (map.dataset.scene) {
            const changed = data.scene !== map.dataset.scene;
            if (!data.statuses || !data.scene || !data.people || !data.statusRows) throw new Error('Data line tidak lengkap.');
            if (changed || rotate) {
                const template = document.createElement('template');
                template.innerHTML = data.iso;
                const next = template.content.querySelector('.line-map-iso[data-arah]');
                if (!next || Number(next.dataset.arah) !== angle) throw new Error('Arah peta tidak cocok.');
                if (changed) {
                    views.clear();
                    map.querySelector('[data-map-operators]').innerHTML = data.pins;
                    map.querySelector('.line-map-img').src = data.image;
                    map.dataset.scene = data.scene;
                }
                swap(next, rotate, changed);
            }
            statuses = data.statuses;
            updateSummary(data);
        }
        machines = data.machines;
        paint();
    }

    // Serialize rotations and live updates so an older response cannot undo a newer scene.
    let loading = null, pending = false;
    async function request(angle, rotate) {
        const url = new URL(map.dataset.stateUrl, location.origin);
        url.searchParams.set('arah', angle);
        if (map.dataset.scene) url.searchParams.set('scene', map.dataset.scene);
        if (rotate) url.searchParams.set('rotate', '1');
        const sync = document.getElementById('machineMapSync');
        try {
            const response = await fetch(url, {cache:'no-store', headers:{Accept:'application/json'}});
            if (!response.ok || response.redirected) throw new Error('Status map tidak tersedia.');
            apply(await response.json(), angle, rotate);
            sync.textContent = '';
        } catch {
            if (rotate) window.appToast?.('error', 'Gagal memutar peta. Coba lagi.');
            else sync.textContent = 'Status terbaru belum dapat dimuat.';
        } finally {
            loading = null;
            if (pending) { pending = false; refresh(); }
        }
    }
    function refresh() {
        if (document.hidden) return;
        if (loading) { pending = true; return loading; }
        return loading = request(direction(), false);
    }
    window.lineMapRotate = async (box, delta) => {
        if (box.hasAttribute('data-memuat')) return box;
        box.setAttribute('data-memuat', '');
        try {
            while (loading) await loading;
            const angle = (direction() + delta + 4) % 4;
            if (views.has(angle)) {
                swap(views.get(angle), true);
                paint();
            } else {
                loading = request(angle, true);
                await loading;
            }
        } finally {
            box.removeAttribute('data-memuat');
        }
        return current();
    };
    let stream = null, fallback = null;
    function connect() {
        if (document.hidden) return;
        if (window.EventSource && !stream) {
            const url = new URL(map.dataset.streamUrl,location.origin); url.searchParams.set('last',map.dataset.version);
            stream = new EventSource(url);
            stream.addEventListener('DashboardUpdated',event => {
                map.dataset.version = event.lastEventId || map.dataset.version;
                document.dispatchEvent?.(new Event('henkaten:line-updated'));
                refresh();
            });
        }
        fallback ??= setInterval(refresh,60000);
    }
    function disconnect() {
        stream?.close(); stream = null;
        clearInterval(fallback); fallback = null;
    }
    connect();
    document.addEventListener('visibilitychange',()=>{
        if (document.hidden) disconnect(); else { connect(); refresh(); }
    });
    window.addEventListener('pagehide',disconnect);
    window.addEventListener('pageshow',event=>{if(event.persisted){connect();refresh();}});
})();
