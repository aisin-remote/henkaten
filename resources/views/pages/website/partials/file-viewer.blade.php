{{--
    Panel pratinjau berkas untuk halaman dokumen (OPL, Standard, Skill Matrix).
    PDF & gambar ditampilkan di sini; spreadsheet tidak bisa dirender browser
    sehingga tombolnya memang mengunduh, bukan membuka panel ini.
--}}
<div class="drawer" data-viewer style="width:min(820px,96vw)">
    <div class="drawer-head">
        <div>
            <h5 class="mb-0">Pratinjau berkas</h5>
            <small class="text-muted" data-viewer-nama></small>
        </div>
        <div class="d-flex gap-2">
            <a class="btn btn-light btn-sm" data-viewer-unduh download>
                <i class="ti ti-download"></i> Unduh
            </a>
            <button type="button" class="btn btn-light btn-sm" data-close aria-label="Tutup">
                <i class="ti ti-x"></i>
            </button>
        </div>
    </div>
    <div class="drawer-body" data-viewer-isi style="background:var(--c-surface)"></div>
</div>

@push('scripts')
    <script>
        document.addEventListener('click', function(e) {
            var tombol = e.target.closest('.lihat-berkas');
            if (!tombol) return;

            var panel = document.querySelector('[data-viewer]');
            var isi = panel.querySelector('[data-viewer-isi]');
            var url = tombol.dataset.file;
            var jenis = tombol.dataset.type;

            panel.querySelector('[data-viewer-nama]').textContent = url.split('/').pop();
            panel.querySelector('[data-viewer-unduh]').href = url;

            isi.innerHTML = jenis === 'pdf' ?
                '<iframe src="' + url + '" style="width:100%;height:70vh;border:0;border-radius:var(--r-field)"></iframe>' :
                '<img src="' + url + '" alt="" style="width:100%;border-radius:var(--r-field)">';

            panel.classList.add('open');
            var bd = document.querySelector('[data-bd]');
            if (bd) bd.classList.add('open');
        });
    </script>
@endpush
