@extends('layouts.root.main')

@section('main')
    @php
        $operatorRows = $employees->flatten(1);
        $allRows = $pics->concat($operatorRows);
        $present = $allRows->filter(fn($row) => optional($row->attendance)->isNotEmpty())->count();
        $checkedOut = $allRows->filter(fn($row) => optional(optional($row->attendance)->first())->time_out)->count();
    @endphp

    <div class="toolbar">
        <div class="me-auto"><h1>Attendance</h1><div class="sub">Kehadiran operator per shift</div></div>
        <a class="btn btn-light" href="{{ route('attendance.history', $originId) }}"><i class="ti ti-history"></i> Riwayat attendance</a>
        <div class="seg"><button type="button" class="on">{{ $shift->name ?? 'Shift aktif' }}</button></div>
    </div>

    <div class="kpis">
        <div class="kpi"><div class="k">Hadir</div><div class="v text-success">{{ $present }}</div><div class="d">dari {{ $allRows->count() }} dijadwalkan</div></div>
        <div class="kpi"><div class="k">Belum scan</div><div class="v {{ $allRows->count() - $present ? 'text-warning' : '' }}">{{ $allRows->count() - $present }}</div><div class="d">{{ $shift->name ?? 'shift aktif' }}</div></div>
        <div class="kpi"><div class="k">Sudah pulang</div><div class="v">{{ $checkedOut }}</div><div class="d">selesai bertugas</div></div>
        <div class="kpi"><div class="k">Line terjadwal</div><div class="v">{{ $employees->filter(fn($rows) => $rows->isNotEmpty())->count() }}</div><div class="d">dari {{ $lines->count() }} line</div></div>
    </div>

    <div class="row g-3 mb-3">
        <div class="col-12 col-lg-4">
            <div class="card h-100"><div class="card-body text-center py-5">
                <i class="ti ti-scan" style="font-size:44px;color:var(--c-accent)"></i>
                <h5 class="mt-3 mb-1">Scan kartu</h5>
                <p class="text-muted" style="font-size:13px">Tempelkan kartu atau ketik NPK lalu Enter</p>
                <input class="form-control form-control-lg text-center" id="code" placeholder="NPK / scan di sini" inputmode="numeric" autocomplete="off" autofocus>
            </div></div>
        </div>
        <div class="col-12 col-lg-8">
            <div class="card h-100">
                <div class="card-header"><div><h4 class="card-title">PIC / JP</h4><p class="card-subtitle">Kehadiran penanggung jawab shift</p></div><span class="badge bg-light-success">{{ $pics->count() }} terjadwal</span></div>
                <div class="card-body pt-0">
                    @forelse ($pics as $pic)
                        @include('pages.website.partials.attendance-person', ['active' => $pic, 'positionLabel' => $pic->line->name ?? 'PIC'])
                    @empty
                        <div class="empty"><i class="ti ti-user-off"></i><p>Belum ada PIC pada shift ini.</p></div>
                    @endforelse
                </div>
            </div>
        </div>
    </div>

    <div class="row g-3">
        @forelse ($lines as $line)
            @php $lineRows = $employees->get($line->id, collect()); @endphp
            <div class="col-12 col-xl-6">
                <div class="card h-100">
                    <div class="card-header"><div><h4 class="card-title">{{ $line->name }}</h4><p class="card-subtitle">{{ $lineRows->count() }} operator dijadwalkan</p></div><span class="badge {{ $lineRows->filter(fn($r) => $r->attendance->isNotEmpty())->count() === $lineRows->count() && $lineRows->count() ? 'bg-light-success' : 'bg-light-warning' }}">{{ $lineRows->filter(fn($r) => $r->attendance->isNotEmpty())->count() }} hadir</span></div>
                    <div class="card-body pt-0">
                        @forelse ($lineRows as $employee)
                            @include('pages.website.partials.attendance-person', ['active' => $employee, 'positionLabel' => optional($employee->pos)->pos ? 'Pos '.optional($employee->pos)->pos : 'Belum ada pos'])
                        @empty
                            <div class="empty"><i class="ti ti-users-off"></i><p>Belum ada operator aktif pada line ini.</p></div>
                        @endforelse
                    </div>
                </div>
            </div>
        @empty
            <div class="col-12"><div class="card"><div class="empty"><i class="ti ti-layout-grid-remove"></i><p>Belum ada line untuk origin ini.</p></div></div></div>
        @endforelse
    </div>
@endsection

@push('scripts')
    <script>
        $(function() {
            /*
             * Dijaga typeof: notifikasi itu hiasan, dan hiasan yang gagal tidak
             * boleh menjatuhkan tombolnya. Di halaman Line dulu persis ini
             * penyebabnya — satu ReferenceError di baris pertama $(document).ready
             * membatalkan SELURUH sisa blok, termasuk pemasangan handler, dan
             * gejalanya "tombol ditekan tidak terjadi apa-apa".
             */
            function notif(status, message) {
                if (typeof iziToast === 'undefined') {
                    console.warn('iziToast tidak dimuat, notifikasi dilewati:', message);
                    return;
                }
                const options = { title: status === 'success' ? 'Berhasil' : 'Gagal', message, position: 'bottomRight' };
                (status === 'success' ? iziToast.success : iziToast.error)(options);
            }

            function finish(data) {
                if (data.status === 'success') {
                    localStorage.setItem('notifStatus', data.status);
                    localStorage.setItem('notifMessage', data.message);
                    location.reload();
                } else notif(data.status || 'error', data.message || 'Permintaan gagal.');
            }

            /*
             * Kegagalan HTTP (mis. 422 "Shift produksi aktif tidak ditemukan")
             * masuk ke .fail(), bukan .done(). Dulu semuanya dilaporkan sebagai
             * "Tidak dapat menghubungi server" — padahal servernya menjawab, dan
             * jawabannya persis alasan yang dibutuhkan untuk membereskannya.
             */
            function gagal(xhr) {
                const pesan = xhr?.responseJSON?.message;
                notif('error', pesan || (xhr?.status
                    ? 'Server menolak permintaan (HTTP ' + xhr.status + ').'
                    : 'Tidak dapat menghubungi server.'));
            }

            function requestAttendance(npk, activeId = null) {
                if (!npk) return notif('error', 'NPK karyawan tidak terbaca di halaman ini.');
                $.get("{{ route('attendance.store') }}", { npk, active_id: activeId }).done(finish).fail(gagal);
            }

            $(document).on('click', '.attendance-action', function(e) {
                e.preventDefault();
                const action = $(this).data('value');
                const button = $(this).closest('.dropdown').find('[data-attendance-button]');
                // Ambil atribut mentah agar NPK seperti 003067 tidak pernah berubah
                // menjadi angka dan kehilangan nol di depannya.
                if (action === 'Hadir') return requestAttendance(button.attr('data-npk'), button.attr('data-active-id'));
                $.get("{{ route('attendance.rollback') }}", { id: button.data('id'), status: action }).done(finish).fail(gagal);
            });

            let scanBuffer = '';
            let scanTimer;

            $(document).on('keydown', function(e) {
                const target = e.target;
                const sedangMengetik = $(target).is('input, textarea, select') && target.id !== 'code';
                if (sedangMengetik) return;

                if (e.key !== 'Enter') {
                    if (target.id !== 'code' && e.key.length === 1) {
                        e.preventDefault();
                        scanBuffer += e.key;
                        clearTimeout(scanTimer);
                        scanTimer = setTimeout(() => scanBuffer = '', 1000);
                    }
                    return;
                }

                const raw = (target.id === 'code' ? target.value : scanBuffer).trim();
                if (!raw) return;

                e.preventDefault();
                clearTimeout(scanTimer);
                scanBuffer = '';
                $('#code').val('');
                const npk = raw.length === 13 ? raw.substring(0, 6) : raw;
                if (npk.length !== 6) return notif('error', 'NPK harus 6 karakter atau gunakan barcode 13 karakter.');
                requestAttendance(npk);
            });

            // Pesan sisa dari muat ulang sebelumnya — SENGAJA paling akhir, dan
            // dibungkus try/catch: kalau ini gagal, handler di atas sudah
            // terpasang dan tombolnya tetap hidup.
            try {
                const savedStatus = localStorage.getItem('notifStatus');
                const savedMessage = localStorage.getItem('notifMessage');
                if (savedStatus && savedMessage) {
                    notif(savedStatus, savedMessage);
                    localStorage.removeItem('notifStatus');
                    localStorage.removeItem('notifMessage');
                }
            } catch (e) {
                console.warn('Gagal menampilkan notifikasi tersimpan:', e);
            }
        });
    </script>
@endpush
