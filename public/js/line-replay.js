(() => {
    const panel = document.querySelector('#lineReplay[data-url-state]');
    if (!panel) return;

    const get = name => panel.querySelector(`[data-replay-${name}]`);
    const slider = panel.querySelector('#replaySlider');
    const date = get('date'), time = get('time'), message = get('message'), result = get('result');
    const timeline = get('timeline'), eventsPanel = get('events-panel'), events = get('events'), retry = get('retry');
    const periods = [...panel.querySelectorAll('[data-replay-period]')];
    const timezone = panel.dataset.timezone;
    const clock = { timeZone: timezone, hour: '2-digit', minute: '2-digit', second: '2-digit', hourCycle: 'h23' };
    const dateFormat = new Intl.DateTimeFormat('id-ID', { ...clock, day: 'numeric', month: 'short', year: 'numeric' });
    const inputFormat = new Intl.DateTimeFormat('en-GB', { ...clock, year: 'numeric', month: '2-digit', day: '2-digit' });
    const statuses = {
        running: ['RUNNING', 'sh-circle', 'ok'], henkaten: ['HENKATEN', 'sh-triangle', 'ng'],
        stop: ['STOP', 'sh-x', 'st'], off: ['OFF', 'sh-zzz', 'of'],
    };
    let range, request, timer, selectedAt, retryAction;

    const format = value => `${dateFormat.format(new Date(value))} WIB`;
    function inputValue(value) {
        const parts = Object.fromEntries(inputFormat.formatToParts(new Date(value)).map(part => [part.type, part.value]));
        return `${parts.year}-${parts.month}-${parts.day}T${parts.hour}:${parts.minute}:${parts.second}`;
    }
    function url(base, params) {
        const query = new URLSearchParams(params).toString();
        return query ? `${base}?${query}` : base;
    }
    async function read(address, signal) {
        const response = await fetch(address, { signal, cache: 'no-store', headers: { Accept: 'application/json' } });
        if (!response.ok) {
            const error = new Error('Replay request failed');
            error.validation = response.status === 422;
            throw error;
        }
        return response.json();
    }

    function loading(text) {
        result.hidden = true;
        retry.hidden = true;
        message.textContent = text;
    }

    async function run(work, again) {
        clearTimeout(timer);
        request?.abort();
        const controller = new AbortController();
        request = controller;
        try {
            await work(controller.signal);
        } catch (error) {
            if (controller.signal.aborted) return;
            if (error.validation) {
                message.textContent = 'Tanggal atau jam tidak valid.';
                return;
            }
            message.textContent = 'Riwayat gagal dimuat.';
            retryAction = again;
            retry.hidden = false;
        }
    }

    function showTime(at) {
        const label = format(at);
        time.textContent = label;
        slider.setAttribute('aria-valuetext', label);
    }

    function positionFor(at) {
        return Math.max(0, Math.min(Number(slider.max), Math.round((new Date(at) - new Date(range.start)) / 1000)));
    }

    function renderEvents() {
        const stopsOnly = get('stop').checked;
        const matches = event => !stopsOnly || event.status === 'stop';
        const opening = get('opening');
        const alerts = (range.opening_alerts ?? []).filter(matches);
        opening.replaceChildren(...alerts.map(alert => {
            const row = document.createElement('li');
            if (alert.status === 'stop') row.setAttribute('data-stop', '');
            const label = document.createElement('strong');
            label.textContent = `${alert.type.toUpperCase()}: ${statuses[alert.status][0]}`;
            const detail = document.createElement('span');
            detail.className = 'd-block text-muted';
            detail.textContent = alert.carried
                ? `Sudah aktif saat rentang dimulai. Catatan terakhir: ${format(alert.at)}.`
                : `Status pertama tercatat pada ${format(alert.at)}.`;
            row.append(label, detail);
            return row;
        }));
        opening.hidden = alerts.length === 0;
        const rows = range.events.filter(matches);
        events.replaceChildren(...rows.map(event => {
            const row = document.createElement('li');
            const button = document.createElement('button');
            button.type = 'button';
            button.className = 'btn btn-light replay-event';
            button.dataset.at = event.at;
            if (event.status === 'stop') button.setAttribute('data-stop', '');
            const status = document.createElement('strong');
            status.textContent = `${event.type.toUpperCase()}: ${statuses[event.status]?.[0] ?? event.status.toUpperCase()}`;
            const stamp = document.createElement('span');
            stamp.className = 'text-muted';
            stamp.textContent = format(event.at);
            button.append(status, stamp);
            row.append(button);
            return row;
        }));
        get('events-note').textContent = range.events_truncated
            ? (rows.length ? 'Menampilkan perubahan dari 100 catatan terbaru.' : 'Tidak ada perubahan ke STOP di 100 catatan terbaru.')
            : rows.length ? '' : stopsOnly ? 'Tidak ada perubahan ke STOP yang tercatat pada rentang ini.'
                : 'Tidak ada perpindahan status 4M yang tercatat pada rentang ini.';
        markEvents();
    }

    function markEvents() {
        for (const button of events.querySelectorAll('button')) {
            button.setAttribute('aria-current', String(Date.parse(button.dataset.at) === Date.parse(selectedAt)));
        }
    }

    function renderRange(params) {
        slider.max = Math.max(0, Math.floor((new Date(range.end) - new Date(range.start)) / 1000));
        slider.disabled = Number(slider.max) === 0;
        get('start').textContent = format(range.start);
        get('end').textContent = format(range.end);
        get('scope').textContent = range.shift ?? (params.day ? 'Tanggal terpilih' : 'Hari ini');
        for (const button of periods) {
            button.setAttribute('aria-pressed', String(button.dataset.replayPeriod === params.period));
            button.disabled = button.dataset.replayPeriod === 'previous' && !range.previous_available;
        }
        timeline.hidden = false;
        eventsPanel.hidden = false;
        renderEvents();
    }

    async function renderAt(at, signal) {
        const data = await read(url(panel.dataset.urlState, { at }), signal);
        if (signal.aborted) return;
        selectedAt = data.at;
        slider.value = positionFor(data.at);
        date.value = inputValue(data.at);
        showTime(data.at);
        for (const tile of panel.querySelectorAll('[data-replay-type]')) {
            const [label, shape, style] = statuses[data.status[tile.dataset.replayType]] ?? ['Belum tercatat', 'sh-kosong', 'of'];
            tile.className = style;
            tile.querySelector('.sh').className = `sh ${shape}`;
            tile.querySelector('[data-replay-status]').textContent = label;
        }
        get('empty').hidden = data.ada_riwayat;
        get('roster').replaceChildren(...data.operator.map(operator => {
            const chip = document.createElement('span');
            chip.className = 'chip';
            chip.textContent = `${operator.pos ? `Pos ${operator.pos} · ` : ''}${operator.nama}`;
            return chip;
        }));
        if (!data.operator.length) get('roster').textContent = 'Tidak ada operator terjadwal.';
        markEvents();
        result.hidden = false;
        message.textContent = '';
    }

    function selectAt(at) {
        loading('Memuat keadaan line...');
        slider.value = positionFor(at);
        showTime(at);
        return run(signal => renderAt(at, signal), () => selectAt(at));
    }

    function selectRange(params, at) {
        loading('Memuat riwayat...');
        timeline.hidden = true;
        eventsPanel.hidden = true;
        return run(async signal => {
            const next = await read(url(panel.dataset.urlRange, params), signal);
            if (signal.aborted) return;
            range = next;
            selectedAt = null;
            renderRange(params);
            // Local input is in the same zone as the selected day's bounds, not the device's zone.
            const target = at ? at + range.start.slice(-6) : (params.period === 'previous' ? range.start : range.end);
            slider.value = positionFor(target);
            showTime(target);
            await renderAt(target, signal);
        }, () => selectRange(params, at));
    }

    slider.addEventListener('input', () => {
        request?.abort();
        clearTimeout(timer);
        const at = new Date(new Date(range.start).getTime() + Number(slider.value) * 1000).toISOString();
        loading('Memuat keadaan line...');
        showTime(at);
        timer = setTimeout(() => selectAt(at), 180);
    });
    events.addEventListener('click', event => {
        const button = event.target.closest('button[data-at]');
        if (button) selectAt(button.dataset.at);
    });
    get('stop').addEventListener('change', renderEvents);
    for (const button of periods) button.addEventListener('click', () => selectRange({ period: button.dataset.replayPeriod }));
    get('now').addEventListener('click', () => selectRange({ period: 'current' }));
    get('form').addEventListener('submit', event => {
        event.preventDefault();
        if (date.value) selectRange({ day: date.value.slice(0, 10) }, date.value);
    });
    retry.addEventListener('click', () => {
        message.focus();
        retryAction?.();
    });

    selectRange({ period: 'current' });
})();
