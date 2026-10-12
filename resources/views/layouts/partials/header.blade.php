{{--
    Topbar.

    Yang dipertahankan dari header lama karena ada kode lain yang bergantung:
      - id="shift"  : diisi tiap detik oleh updateShift() di bawah
      - id="logout" : skrip di main.blade.php membersihkan localStorage origin
      - .dc-card    : kartu pemilih plant (dipakai halaman portal)
--}}
@php
    $judulHalaman = $pageTitle ?? match (true) {
        request()->is('dashboard/report*') => 'Report',
        request()->is('dashboard*') => 'Dashboard',
        request()->is('lineDashboard*') => 'Line',
        request()->is('line/*') => 'Detail Line',
        request()->is('employee/planning*') => 'Planning',
        request()->is('employee/*/detail') => 'Detail Employee',
        request()->is('employee/*/edit') => 'Edit Employee',
        request()->is('employee/active*') => 'Active Employee',
        request()->is('employee*') => 'Master Employee',
        request()->is('attendance*') => 'Attendance',
        request()->is('portal') => 'Portal',
        request()->is('history*') => 'History & Approval',
        request()->is('henkatenManagement*') => 'Henkaten Management',
        request()->is('safetyThemeHistory*') => 'Riwayat Yel-yel',
        request()->is('theme*') => 'Theme',
        request()->is('skill/minimumRegist/*/edit') => 'Edit Minimum Skill',
        request()->is('skill/minimum*') => 'Minimum Skill',
        request()->is('skillMatrix*') => 'Skill Matrix',
        request()->is('skill*') => 'Master Skill',
        request()->is('lines*') => 'Master Line',
        request()->is('standard*') => 'Standard',
        request()->is('opl*') => 'OPL',
        request()->is('yell*') => 'Yel-yel',
        default => 'Digital Henkaten',
    };
@endphp

<header class="app-topbar">
    <button type="button" class="btn btn-light btn-sm sidebar-mobile-toggle" id="sidebarToggle"
        aria-label="Buka menu navigasi" aria-expanded="false">
        <i class="ti ti-menu-2"></i>
    </button>

    <strong class="d-none d-md-inline">{{ $judulHalaman }}</strong>

    <div class="ms-auto topbar-tools">
        <div class="topbar-actions">
            <button type="button" class="btn btn-light btn-sm topbar-icon-btn" id="themeToggle"
                title="Ganti tema" aria-label="Ganti tema">
                <i class="ti ti-moon"></i>
            </button>

            {{--
                Lonceng henkaten terbuka. Datanya datang dari View composer di
                AppServiceProvider (layouts.partials.header) — $henkatens,
                $newHenkatens, $henkatenItems. Kuerinya jalan di SETIAP halaman,
                jadi membuang lonceng ini berarti membayar kueri tanpa hasil.
            --}}
            @isset($henkatens)
                @php
                    $notificationSignature = $henkatens
                        ->map(fn($item) => $item->id . ':' . $item->updated_at?->timestamp)
                        ->implode('|');
                    $notificationReadKey = 'henkaten:notifications-read:' . (auth()->user()->npk ?? auth()->id());
                @endphp
                <div class="dropdown notification-dropdown" data-notification-signature="{{ $notificationSignature }}"
                    data-notification-read-key="{{ $notificationReadKey }}">
                    <button type="button" class="btn btn-light btn-sm position-relative topbar-icon-btn"
                        id="notificationToggle" data-bs-toggle="dropdown" aria-expanded="false"
                        data-bs-auto-close="outside"
                        aria-label="{{ ($henkatenItems ?? 0) ? 'Notifikasi, ' . $henkatenItems . ' perlu ditindaklanjuti' : 'Notifikasi' }}"
                        aria-controls="topbarNotifications">
                        <i class="ti ti-bell"></i>
                        @if (($henkatenItems ?? 0) !== 0)
                            <span class="notification-dot" aria-hidden="true"></span>
                        @endif
                    </button>

                    <div class="dropdown-menu dropdown-menu-end notification-menu" id="topbarNotifications"
                        role="region" aria-label="Notifikasi">
                        <div class="notification-menu-header">
                            <div>
                                <strong>Notifikasi</strong>
                                <small>Ringkasan yang perlu ditindaklanjuti</small>
                            </div>
                            @if (($henkatenItems ?? 0) !== 0)
                                <button type="button" class="notification-mark-read" id="notificationMarkRead">
                                    <i class="ti ti-check" aria-hidden="true"></i> Tandai dibaca
                                </button>
                            @endif
                        </div>

                        <div class="notification-list">
                            @forelse ($henkatens as $henkaten)
                                @php
                                    $stop = $henkaten->status === 'stop';
                                    $menunggu = $henkaten->troubleshoot === null ? 'Menunggu troubleshoot' : 'Menunggu approval';
                                @endphp
                                <a class="dc-card dc-notif notification-item" id="{{ $henkaten->line->id ?? '' }}"
                                    href="javascript:void(0)">
                                    <span class="notification-item-icon {{ $stop ? 'is-stop' : 'is-warning' }}">
                                        <i class="ti {{ $stop ? 'ti-alert-octagon' : 'ti-alert-triangle' }}" aria-hidden="true"></i>
                                    </span>
                                    <span class="notification-item-copy">
                                        <b>{{ $henkaten->line->name ?? '-' }}</b>
                                        <small>{{ $menunggu }}</small>
                                    </span>
                                    <span class="notification-shift">{{ $henkaten->shift->name ?? '' }}</span>
                                </a>
                            @empty
                                <div class="notification-empty">
                                    <i class="ti ti-check" aria-hidden="true"></i>
                                    <b>Semua aman</b>
                                    <span>Belum ada tindakan yang menunggu.</span>
                                </div>
                            @endforelse
                        </div>
                    </div>
                </div>
            @endisset
        </div>

        <div class="topbar-context">
            {{-- $originAktif datang dari View composer, jadi sama di SEMUA halaman.
                 Jangan kembalikan fallback 'BODY': hanya 4 dari 22 halaman yang
                 mengirim $origin, dan literal itulah yang membuat nama plant
                 terlihat berganti-ganti sendiri saat berpindah menu. --}}
            <span class="topbar-origin d-none d-sm-inline">
                {{ strtoupper(optional($originAktif)->name ?? optional($origin ?? null)->name ?? '—') }}
            </span>
            <span class="badge bg-light-info topbar-shift" id="shift">Shift 1</span>
        </div>

        <div class="topbar-user">
            <span class="topbar-user-name d-none d-lg-inline">{{ auth()->user()->name ?? '' }}</span>

            @php
                $foto = auth()->user()->photo ?? null;
                $fotoTersedia = $foto && is_file(public_path('uploads/doc/' . $foto));
                $inisial = collect(explode(' ', auth()->user()->name ?? 'U'))
                    ->take(2)
                    ->map(fn($p) => mb_substr($p, 0, 1))
                    ->implode('');
            @endphp

            @if ($fotoTersedia)
                <img class="topbar-avatar" src="{{ asset('uploads/doc/' . $foto) }}"
                    alt="{{ auth()->user()->name ?? '' }}">
            @else
                <span class="topbar-avatar">{{ strtoupper($inisial) }}</span>
            @endif
        </div>
    </div>
</header>

<script>
    // Kartu pemilih plant/line (dipakai halaman portal & dashboard).
    // Ditulis tanpa jQuery: partial ini dirender di ATAS body, sementara jQuery
    // baru dimuat di akhir. Versi lama bekerja hanya karena meng-include jQuery
    // sekali lagi di sini — pemuatan ganda yang membuat plugin lain kehilangan
    // binding-nya.
    document.addEventListener('click', function(e) {
        var kartu = e.target.closest('.dc-card');
        if (!kartu) return;
        if (kartu.classList.contains('dc-notif')) tandaiNotifikasiDibaca();
        var origin = localStorage.getItem('origin_id');
        window.location.assign('/line/' + kartu.id + (origin ? '/' + origin : ''));
    });

    function tandaiNotifikasiDibaca() {
        var dropdown = document.querySelector('.notification-dropdown');
        if (!dropdown || !dropdown.dataset.notificationSignature) return;
        localStorage.setItem(dropdown.dataset.notificationReadKey, dropdown.dataset.notificationSignature);
        dropdown.querySelector('.notification-dot')?.setAttribute('hidden', '');
        dropdown.querySelector('.notification-mark-read')?.setAttribute('hidden', '');
    }

    function sinkronkanNotifikasiDibaca() {
        var dropdown = document.querySelector('.notification-dropdown');
        if (!dropdown || !dropdown.dataset.notificationSignature) return;
        if (localStorage.getItem(dropdown.dataset.notificationReadKey) === dropdown.dataset.notificationSignature) {
            dropdown.querySelector('.notification-dot')?.setAttribute('hidden', '');
            dropdown.querySelector('.notification-mark-read')?.setAttribute('hidden', '');
        }
    }

    // Shift berjalan dari jam dinding. Dipertahankan apa adanya dari header lama:
    // Shift 3 melewati tengah malam, jadi perbandingannya memang berbeda.
    function updateShift() {
        var shiftElement = document.getElementById("shift");
        if (!shiftElement) return;

        var currentDate = new Date();
        var currentTime = currentDate.getHours() * 60 + currentDate.getMinutes();

        var shifts = [{
                startHour: 6,
                startMinute: 0,
                endHour: 14,
                endMinute: 16
            },
            {
                startHour: 14,
                startMinute: 16,
                endHour: 22,
                endMinute: 16
            },
            {
                startHour: 22,
                startMinute: 16,
                endHour: 6,
                endMinute: 0
            }
        ];

        var shift;
        for (var i = 0; i < shifts.length; i++) {
            var shiftStart = shifts[i].startHour * 60 + shifts[i].startMinute;
            var shiftEnd = shifts[i].endHour * 60 + shifts[i].endMinute;

            var isShift = shifts[i].startHour <= shifts[i].endHour ?
                currentTime >= shiftStart && currentTime < shiftEnd :
                currentTime >= shiftStart || currentTime < shiftEnd;

            if (isShift) {
                shift = "Shift " + (i + 1);
                break;
            }
        }

        shiftElement.innerHTML = shift || "Shift 1";
    }

    document.addEventListener("DOMContentLoaded", function() {
        updateShift();
        sinkronkanNotifikasiDibaca();
        document.getElementById('notificationMarkRead')?.addEventListener('click', tandaiNotifikasiDibaca);
        // tiap 30 detik sudah cukup; batas shift berpindah per menit
        setInterval(updateShift, 30000);
    });
</script>
