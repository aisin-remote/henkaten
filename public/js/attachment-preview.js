(function () {
    'use strict';
    const modal = document.getElementById('attachmentPreview');
    if (!modal) return;
    const image = modal.querySelector('[data-preview-image]');
    const area = modal.querySelector('[data-preview-image-area]');
    const pdf = modal.querySelector('[data-preview-pdf]');
    const controls = modal.querySelector('[data-preview-controls]');
    const message = modal.querySelector('[data-preview-message]');
    const reset = modal.querySelector('[data-preview-reset]');
    let zoom = 100, parentModal = null, opener = null;

    function setZoom(value) {
        zoom = Math.max(25, Math.min(300, value));
        image.style.width = zoom + '%'; reset.textContent = zoom + '%';
    }
    document.addEventListener('click', function (event) {
        const link = event.target.closest('a[data-attachment]');
        if (!link || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return;
        const url = new URL(link.href, window.location.href);
        if (url.origin !== window.location.origin) return;
        event.preventDefault();
        opener = link;
        parentModal = link.closest('.modal');
        function show() {
            const extension = url.pathname.split('.').pop().toLowerCase();
            const isImage = ['jpg', 'jpeg', 'png', 'gif', 'webp', 'avif', 'bmp'].includes(extension);
            area.hidden = controls.hidden = !isImage;
            pdf.hidden = extension !== 'pdf';
            modal.querySelector('[data-preview-pdf-note]').hidden = extension !== 'pdf';
            message.hidden = isImage || extension === 'pdf';
            modal.querySelector('#attachmentPreviewTitle').textContent = link.dataset.attachment || 'Lampiran';
            modal.querySelector('[data-preview-download]').href = url.href;
            setZoom(100);
            area.scrollTop = area.scrollLeft = 0;
            if (isImage) image.src = url.href;
            else if (extension === 'pdf') pdf.src = url.href;
            bootstrap.Modal.getOrCreateInstance(modal).show();
        }
        if (parentModal?.classList.contains('show')) {
            parentModal.addEventListener('hidden.bs.modal', show, { once: true });
            bootstrap.Modal.getOrCreateInstance(parentModal).hide();
        } else show();
    });
    modal.querySelectorAll('[data-preview-zoom]').forEach(button => button.addEventListener('click', () => setZoom(zoom + Number(button.dataset.previewZoom))));
    reset.addEventListener('click', () => setZoom(100));
    image.addEventListener('error', function () {
        message.textContent = 'Lampiran tidak dapat dimuat. Coba unduh atau periksa kembali file-nya.';
        message.hidden = false;
    });
    modal.addEventListener('hidden.bs.modal', function () {
        image.removeAttribute('src'); pdf.removeAttribute('src');
        message.textContent = 'Format ini belum mendukung preview. Gunakan tombol Unduh untuk membukanya.';
        if (parentModal?.isConnected) {
            parentModal.addEventListener('shown.bs.modal', () => opener?.focus(), { once: true });
            bootstrap.Modal.getOrCreateInstance(parentModal).show();
        } else opener?.focus();
        parentModal = null;
    });
})();
