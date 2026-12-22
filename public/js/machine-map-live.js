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
    /*
     * Label mesin abnormal. Dulu namanya cuma ada di <title>, jadi harus hover
     * satu-satu untuk tahu mesin mana dan sejak kapan. Sekarang melayang di atas
     * mesinnya, dan lapisannya selalu dipasang paling akhir di dalam SVG: pada
     * peta isometrik yang digambar belakangan menimpa yang di depannya, jadi
     * penanda setinggi objek pasti terkubur mesin lain.
     *
     * Yang bertabrakan ditumpuk ke atas -- sejak mesin "selesai" bertahan satu
     * shift penuh, dua label berdampingan jadi kejadian biasa, bukan teori.
     */
    function labelMesin() {
        if (document.hidden) return;
        showDetail();
        const svg = map.querySelector('.iso-svg');
        if (!svg) return;
        const lapisan = svg.querySelector('.iso-callout-layer') || document.createElementNS(NS, 'g');
        lapisan.setAttribute('class', 'iso-callout-layer');
        svg.append(lapisan);
        lapisan.replaceChildren();
        const dipakai = [];
        machines.forEach(machine => {
            // "selesai" tetap berlabel sampai shift berganti: itu kabar baiknya,
            // dan tanpa label mesinnya cuma berubah warna tanpa keterangan.
            const beres = machine.status === 'selesai';
            if (!beres && (!machine.open_count || !machine.since)) return;
            const group = svg.querySelector(`.iso-equipment[data-footprint="${machine.object_id}"]`);
            const box = group?.getBBox();
            if (!box?.width) return; // peta sedang disembunyikan: tidak ada geometri untuk diukur
            const tag = document.createElementNS(NS, 'g');
            tag.setAttribute('class', 'iso-callout');
            tag.dataset.machineStatus = machine.status;
            tag.dataset.machineId = machine.id;
            // Mesin di tepi atas peta: pilnya akan jatuh di luar viewBox dan terpotong
            // habis. Lebih baik turun menindih atap mesinnya daripada hilang.
            const atas = Math.max(box.y, svg.viewBox.baseVal.y + 33);
            const tengah = box.x + box.width / 2;
            tag.setAttribute('transform', `translate(${tengah} ${atas})`);
            const kotak = document.createElementNS(NS, 'rect');
            kotak.setAttribute('class', 'iso-callout-kotak');
            const ekor = document.createElementNS(NS, 'path');
            ekor.setAttribute('class', 'iso-callout-ekor');
            const teks = document.createElementNS(NS, 'text');
            teks.setAttribute('class', 'iso-callout-teks');
            teks.setAttribute('text-anchor', 'middle');
            teks.setAttribute('y', -16);
            teks.textContent = beres ? `${machine.code} \u2713 selesai` : `${machine.code} \u00b7 ${lamanya(machine.since)}`;
            tag.append(kotak, ekor, teks);
            lapisan.append(tag);
            // lebar pil baru bisa diukur sesudah teksnya ada di DOM
            const lebar = teks.getBBox().width + 14;
            Object.entries({ x: -lebar / 2, y: -31, width: lebar, height: 21, rx: 5 })
                .forEach(([nama, nilai]) => kotak.setAttribute(nama, nilai));
            // Bertabrakan dengan pil yang sudah ada? Naik satu tingkat -- selama
            // masih muat di viewBox; kalau tidak, bertumpuk lebih baik daripada hilang.
            let naik = atas;
            const bentrok = () => dipakai.some(p => p.kiri < tengah + lebar / 2 && tengah - lebar / 2 < p.kanan
                && Math.abs(p.atas - naik) < 24);
            while (bentrok() && naik - 24 >= svg.viewBox.baseVal.y + 33) naik -= 24;
            dipakai.push({ kiri: tengah - lebar / 2, kanan: tengah + lebar / 2, atas: naik });
            tag.setAttribute('transform', `translate(${tengah} ${naik})`);
            // ekornya memanjang sampai mesinnya, berapa pun tingkat yang diambil
            ekor.setAttribute('d', `M0,-10V${atas - naik}`);
        });
    }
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
