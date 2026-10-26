<div class="modal fade" id="attachmentPreview" tabindex="-1" aria-labelledby="attachmentPreviewTitle" aria-hidden="true">
    <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title text-break" id="attachmentPreviewTitle">Lampiran</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
            </div>
            <div class="modal-body">
                <div class="mb-3" data-preview-controls hidden>
                    <button type="button" class="btn btn-light btn-sm" data-preview-zoom="-25" aria-label="Perkecil foto"><i class="ti ti-zoom-out"></i></button>
                    <button type="button" class="btn btn-light btn-sm" data-preview-reset>100%</button>
                    <button type="button" class="btn btn-light btn-sm" data-preview-zoom="25" aria-label="Perbesar foto"><i class="ti ti-zoom-in"></i></button>
                    <span class="text-muted small">Geser area foto saat diperbesar</span>
                </div>
                <div data-preview-image-area style="overflow:auto;max-height:65vh;text-align:center" hidden>
                    <img data-preview-image alt="Lampiran abnormality" style="display:block;margin:auto;max-width:none;height:auto">
                </div>
                <iframe data-preview-pdf title="Preview dokumen PDF" style="width:100%;height:65vh;border:0" sandbox="allow-scripts allow-downloads" referrerpolicy="no-referrer" hidden></iframe>
                <p class="text-muted small mt-2" data-preview-pdf-note hidden>Jika preview PDF tidak tersedia di browser ini, gunakan tombol Unduh.</p>
                <p class="text-muted" data-preview-message hidden>Format ini belum mendukung preview. Gunakan tombol Unduh untuk membukanya.</p>
            </div>
            <div class="modal-footer">
                <a class="btn btn-light" data-preview-download download><i class="ti ti-download"></i> Unduh</a>
                <button type="button" class="btn btn-primary" data-bs-dismiss="modal">Tutup</button>
            </div>
        </div>
    </div>
</div>
