(() => {
    const map = document.getElementById('lineMachineMap');
    if (!map) return;
    const layer = map.querySelector('.machine-map-layer');
    const motion = document.getElementById('machineMapMotion');
    let machines = JSON.parse(document.getElementById('machineMapInitial').textContent);
    function paint() {
        const byObject = new Map(machines.map(item => [String(item.object_id), item]));
        map.querySelectorAll('.iso-equipment[data-footprint]').forEach(group => {
            const machine = byObject.get(group.dataset.footprint);
            group.dataset.machineId = machine?.id || '';
            group.dataset.machineStatus = machine?.status || 'unmapped';
            group.dataset.machineAlert = machine?.open_count ? '1' : '0';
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
    document.addEventListener('henkaten:map-rotated', paint);
    paint();
    if (map.dataset.trial === '1' || !map.querySelector('.iso-svg')) return;

    let refreshing = false, pending = false;
    async function refresh() {
        if (document.hidden) return;
        if (refreshing) { pending = true; return; }
        refreshing = true;
        try {
            const response = await fetch(map.dataset.stateUrl,{cache:'no-store',headers:{Accept:'application/json'}});
            if (!response.ok || response.redirected) throw new Error('Status map tidak tersedia.');
            const data = await response.json();
            if (!Array.isArray(data.machines)) throw new Error('Format status map tidak valid.');
            machines = data.machines;
            paint();
            document.getElementById('machineMapSync').textContent = '';
        } catch {
            document.getElementById('machineMapSync').textContent = 'Status terbaru belum dapat dimuat.';
        } finally {
            refreshing = false;
            if (pending) { pending = false; refresh(); }
        }
    }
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
