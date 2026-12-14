(() => {
    const live = document.getElementById('dashboardLive');
    if (!live || !window.EventSource) return;
    const readiness = document.getElementById('dashboardReadiness');

    let stream, retryTimer;
    let pageActive = true, refreshing = false, pending = false;
    const visible = () => pageActive && !document.hidden;

    async function refresh() {
        if (!pending || !visible() || refreshing || document.querySelector('.modal.show')) return;
        clearTimeout(retryTimer);
        retryTimer = undefined;
        refreshing = true;
        pending = false;

        try {
            const response = await fetch(live.dataset.liveUrl, {
                cache: 'no-store',
                signal: AbortSignal.timeout?.(10000),
                headers: { 'X-Requested-With': 'XMLHttpRequest' }
            });
            if (!response.ok || response.redirected) throw new Error('Dashboard tidak dapat diperbarui.');

            const html = await response.text();
            if (!visible()) {
                pending = true;
                return;
            }

            live.querySelectorAll('.carousel').forEach(carousel => clearInterval(carousel._carouselTimer));
            live.innerHTML = html;
            const readinessUpdate = live.querySelector('template[data-dashboard-readiness]');
            if (readiness && readinessUpdate) {
                readiness.replaceChildren(readinessUpdate.content);
                readinessUpdate.remove();
            }
            window.pasangCarousel?.(live);
            window.dispatchEvent(new Event('resize'));
            document.dispatchEvent(new CustomEvent('henkaten:dashboard-updated'));
        } catch {
            pending = true;
            if (visible()) retryTimer = setTimeout(refresh, 10000);
        } finally {
            refreshing = false;
            if (visible() && pending && retryTimer === undefined) refresh();
        }
    }

    function connect() {
        if (!visible() || stream) return;
        const url = new URL(live.dataset.streamUrl, window.location.origin);
        url.searchParams.set('last', live.dataset.version);
        const source = stream = new EventSource(url);
        source.addEventListener('DashboardUpdated', event => {
            if (source !== stream || event.lastEventId === live.dataset.version) return;
            if (event.lastEventId) live.dataset.version = event.lastEventId;
            pending = true;
            refresh();
        });
        refresh();
    }

    function disconnect() {
        clearTimeout(retryTimer);
        retryTimer = undefined;
        stream?.close();
        stream = undefined;
    }

    $(document).on('hidden.bs.modal', refresh);
    document.addEventListener('visibilitychange', () => document.hidden ? disconnect() : connect());
    window.addEventListener('pagehide', () => {
        pageActive = false;
        disconnect();
    });
    window.addEventListener('pageshow', event => {
        if (!event.persisted) return;
        pageActive = true;
        connect();
    });

    connect();
})();
