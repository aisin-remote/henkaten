(() => {
    const key = 'henkaten:reload-toast';
    const target = () => window.location.pathname + window.location.search;
    const user = () => document.body.dataset.userId || '';
    const trial = () => document.body.hasAttribute('data-trial-account');

    window.appReloadWithToast = function(message) {
        // Trial requests already render the next frame and display their own feedback.
        if (trial()) return;

        try {
            sessionStorage.setItem(key, JSON.stringify({ message, target: target(), user: user(), at: Date.now() }));
        } catch {
            window.appToast('success', message);
            setTimeout(() => window.location.reload(), 5000);
            return;
        }
        window.location.reload();
    };

    if (trial()) return;
    try {
        const stored = sessionStorage.getItem(key);
        sessionStorage.removeItem(key);
        if (!stored) return;
        const toast = JSON.parse(stored);
        const age = Date.now() - toast.at;
        if (toast.target === target() && toast.user === user() && age >= 0 && age < 120000
            && typeof toast.message === 'string' && toast.message.trim()) {
            window.appToast('success', toast.message);
        }
    } catch {
        // Storage restrictions or invalid data must never block the page.
    }
})();
