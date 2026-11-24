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
    }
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
