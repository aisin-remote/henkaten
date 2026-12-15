(() => {
    const minBytes = 512 * 1024;
    const maxEdge = 2048;
    const quality = 0.84;
    const photoType = /^image\/(?:jpe?g|png|webp|avif|bmp|heic|heif)$/i;
    const photoExtension = /\.(?:jpe?g|png|webp|avif|bmp|heic|heif)$/i;
    const encoding = { 'image/jpeg': 'jpg', 'image/webp': 'webp', 'image/png': 'png' };
    const selector = 'input[type="file"][data-henkaten-photo]';
    const pending = new WeakSet();
    const prepared = new WeakMap();

    async function compress(file) {
        const url = URL.createObjectURL(file);
        try {
            const image = new Image();
            image.src = url;
            await image.decode();

            const scale = Math.min(1, maxEdge / Math.max(image.naturalWidth, image.naturalHeight));
            const canvas = document.createElement('canvas');
            canvas.width = Math.max(1, Math.round(image.naturalWidth * scale));
            canvas.height = Math.max(1, Math.round(image.naturalHeight * scale));
            const context = canvas.getContext('2d');
            if (!context) return null;
            const jpeg = /^image\/jpe?g$/i.test(file.type) || /\.jpe?g$/i.test(file.name);
            context.imageSmoothingQuality = 'high';
            context.drawImage(image, 0, 0, canvas.width, canvas.height);

            const blob = await new Promise(resolve => canvas.toBlob(resolve, jpeg ? 'image/jpeg' : 'image/webp', quality));
            if (!blob?.size || blob.size >= file.size || !encoding[blob.type]) return null;

            const extension = encoding[blob.type];
            const name = jpeg && extension === 'jpg' && /\.jpe?g$/i.test(file.name)
                ? file.name : (file.name.replace(/\.[^.]+$/, '') || 'foto') + '.' + extension;
            return { blob, name };
        } finally {
            URL.revokeObjectURL(url);
        }
    }

    window.addEventListener('formdata', event => {
        const result = prepared.get(event.target);
        if (result?.replacement && event.target.querySelector(selector)?.files[0] === result.original) {
            event.formData.set(result.field, result.replacement.blob, result.replacement.name);
        }
    }, true);

    // Capture before Line/History submit handlers and the trial frame's FormData handler.
    window.addEventListener('submit', async event => {
        const form = event.target;
        const input = form.querySelector?.(selector);
        const file = input?.files[0];
        if (!file || file.size <= minBytes || event.defaultPrevented || !window.FormDataEvent
            || typeof form.requestSubmit !== 'function' || typeof Image.prototype.decode !== 'function'
            || typeof HTMLCanvasElement.prototype.toBlob !== 'function'
            || !(file.type ? photoType.test(file.type) : photoExtension.test(file.name))) return;
        if (prepared.get(form)?.original === file) return;

        event.preventDefault();
        event.stopImmediatePropagation();
        if (pending.has(form)) return;
        pending.add(form);

        const submitter = event.submitter;
        const button = submitter || form.querySelector('[type="submit"]');
        const openModal = form.closest('.modal.show');
        window.appSubmit?.start(button, 'Menyiapkan foto...');
        let replacement = null;
        try {
            replacement = await compress(file);
        } catch {
            // Unsupported or unreadable images follow the normal upload path.
        } finally {
            window.appSubmit?.stop(button);
            pending.delete(form);
        }

        if (!form.isConnected || !input.isConnected || input.files[0] !== file
            || (openModal && !openModal.classList.contains('show'))) return;

        prepared.set(form, { original: file, field: input.name, replacement });
        form.requestSubmit(submitter || undefined);
    }, true);
})();
