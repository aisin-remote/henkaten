{{--
    Penggeser waktu untuk satu line.

    Blok mandiri: ia merender pembacaannya sendiri dan TIDAK menyetir markup
    halaman Line. Halaman itu 1.500+ baris dan menghitung status 4M-nya di
    server; mengubah DOM-nya dari JavaScript akan rapuh dan mudah putus setiap
    kali halamannya disunting.

    Butuh: $line
--}}
<div class="card" id="lineReplay" data-line="{{ $line->id }}"
    data-url-state="{{ url('/line/' . $line->id . '/riwayat/state') }}"
    data-url-range="{{ url('/line/' . $line->id . '/riwayat/range') }}">

    <div class="card-header">
        <div class="d-flex align-items-center gap-3">
            <span class="ibadge"><i class="ti ti-history"></i></span>
            <div>
                <h4 class="card-title">Putar ulang</h4>
                <p class="card-subtitle">Geser untuk melihat keadaan line pada waktu tertentu</p>
            </div>
        </div>
        <button type="button" class="btn btn-light btn-sm" data-replay-now>
            <i class="ti ti-player-play"></i> Sekarang
        </button>
    </div>

    <div class="card-body">
        <div class="d-flex align-items-baseline gap-3 mb-2 flex-wrap">
            <span class="d-label">Waktu</span>
            <strong style="font-size:20px;letter-spacing:-.02em" data-replay-waktu>—</strong>
            <span class="text-muted" style="font-size:13px" data-replay-keterangan></span>
        </div>

        <input type="range" class="form-range" id="replaySlider" min="0" max="100" value="100" step="1"
            aria-label="Geser waktu">

        <div class="d-flex justify-content-between text-muted" style="font-size:12px">
            <span data-replay-awal>—</span>
            <span data-replay-akhir>sekarang</span>
        </div>

        <div class="m4 mt-3" data-replay-m4>
            @foreach (['man' => 'MAN', 'method' => 'METHOD', 'machine' => 'MACHINE', 'material' => 'MATERIAL'] as $k => $label)
                <div class="of" data-replay-tipe="{{ $k }}">
                    <i class="sh sh-kosong"></i>
                    <span>{{ $label }}</span>
                </div>
            @endforeach
        </div>

        <div class="mt-3" data-replay-operator></div>

        <p class="text-muted mt-3 mb-0" style="font-size:12.5px" data-replay-catatan hidden>
            Belum ada riwayat untuk waktu ini. Pencatatan dimulai sejak tabel riwayat dipasang —
            keadaan sebelum itu tidak tersimpan, dan sengaja tidak ditebak.
        </p>
    </div>
</div>

@push('scripts')
    <script>
        (function() {
            const kotak = document.getElementById('lineReplay');
            if (!kotak) return;

            const slider = document.getElementById('replaySlider');
            const elWaktu = kotak.querySelector('[data-replay-waktu]');
            const elKet = kotak.querySelector('[data-replay-keterangan]');
            const elAwal = kotak.querySelector('[data-replay-awal]');
            const elOperator = kotak.querySelector('[data-replay-operator]');
            const elCatatan = kotak.querySelector('[data-replay-catatan]');

            // Bentuk per status, sama dengan yang dipakai di seluruh aplikasi.
            const BENTUK = {
                running: ['sh-circle', 'ok'],
                henkaten: ['sh-triangle', 'ng'],
                stop: ['sh-x', 'st'],
                off: ['sh-zzz', 'of'],
                // status null = belum tercatat, bukan mati
                '': ['sh-kosong', 'of'],
            };

            let dari = null,
                sampai = null,
                permintaan = 0;

            const fmt = (d) => d.toLocaleString('id-ID', {
                day: 'numeric',
                month: 'short',
                hour: '2-digit',
                minute: '2-digit'
            });

            function waktuDariSlider() {
                if (!dari || !sampai) return new Date();
                const rentang = sampai.getTime() - dari.getTime();
                return new Date(dari.getTime() + (rentang * slider.value / 100));
            }

            function gambar(data) {
                elWaktu.textContent = fmt(new Date(data.at));
                elCatatan.hidden = data.ada_riwayat;

                kotak.querySelectorAll('[data-replay-tipe]').forEach(sel => {
                    const status = data.status[sel.dataset.replayTipe];
                    const [bentuk, nada] = BENTUK[status] || BENTUK[''];
                    sel.className = nada;
                    sel.querySelector('.sh').className = 'sh ' + bentuk;
                    // status tak tercatat dibedakan dari "off" lewat judulnya,
                    // bukan dengan menampilkannya sebagai normal
                    sel.title = status ? status.toUpperCase() : 'belum tercatat';
                });

                elOperator.innerHTML = data.operator.length ?
                    '<span class="d-label">Operator bertugas (' + data.operator.length + ')</span>' +
                    '<div class="d-flex flex-wrap gap-1 mt-2">' +
                    data.operator.map(o => '<span class="chip">' +
                        (o.pos ? 'Pos ' + o.pos + ' · ' : '') + o.nama + '</span>').join('') +
                    '</div>' :
                    '<span class="text-muted" style="font-size:13px">Tidak ada operator tercatat pada waktu itu.</span>';
            }

            function muat() {
                const at = waktuDariSlider();
                const seri = ++permintaan;

                elKet.textContent = 'memuat…';

                fetch(kotak.dataset.urlState + '?at=' + encodeURIComponent(at.toISOString()))
                    .then(r => r.json())
                    .then(d => {
                        // jawaban lama diabaikan: penggeser bisa bergerak lebih
                        // cepat daripada jaringannya
                        if (seri !== permintaan) return;
                        elKet.textContent = slider.value >= 100 ? 'terkini' : 'putar ulang';
                        gambar(d);
                    })
                    .catch(() => {
                        if (seri === permintaan) elKet.textContent = 'gagal memuat';
                    });
            }

            // Jangan menembak tiap piksel gerakan — tunggu sampai geserannya diam.
            let jeda;
            slider.addEventListener('input', () => {
                elWaktu.textContent = fmt(waktuDariSlider());
                elKet.textContent = '';
                clearTimeout(jeda);
                jeda = setTimeout(muat, 180);
            });

            kotak.querySelector('[data-replay-now]').addEventListener('click', () => {
                slider.value = 100;
                muat();
            });

            fetch(kotak.dataset.urlRange)
                .then(r => r.json())
                .then(d => {
                    sampai = new Date(d.sekarang);
                    dari = d.dari ? new Date(d.dari) : new Date(sampai.getTime() - 86400000);
                    elAwal.textContent = fmt(dari);
                    muat();
                })
                .catch(() => {
                    elKet.textContent = 'riwayat tidak tersedia';
                });
        })();
    </script>
@endpush
