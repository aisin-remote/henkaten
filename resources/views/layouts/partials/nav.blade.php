{{--
    Sidebar: grup yang bisa dibuka-tutup.

    Dua hal yang WAJIB dipertahankan dari versi lama:
      1. id="*-link" pada tautan. Skrip di main.blade.php menulis ulang href-nya
         menjadi /path/{origin_id} untuk pengguna multi-origin. Menghapus id-nya
         membuat perpindahan antar-origin diam-diam salah arah.
      2. href dasar tanpa origin, karena skrip itulah yang menambahkannya.

    Grup yang memuat halaman aktif terbuka sendiri; sisanya tertutup supaya
    sidebar tidak menjadi daftar panjang.
--}}
@php
    /*
     * Daftar line untuk submenu Operasional > Line.
     *
     * Satu kueri per halaman, termasuk jumlah problem; relasi tidak dimuat.
     *
     * Href-nya sudah memuat origin, jadi tautan ini SENGAJA tanpa id="*-link":
     * skrip penulis-ulang origin di main.blade.php tidak boleh menyentuhnya,
     * nanti malah jadi /line/{origin} dan kehilangan id line-nya.
     */
    // logikanya pindah ke User::originAktif() supaya menu dan controller
    // dokumen memakai aturan yang sama persis
    $isTrialNavigation = auth()->user()?->isTrial();
    $isGlobalMaster = request()->routeIs('origins.index', 'planning-rotation.index');
    $originAktif = $isGlobalMaster || $isTrialNavigation ? null : auth()->user()?->originAktif(request()->route('originId'));

    $lineMenu = $originAktif
        ? App\Models\Line::where('origin_id', $originAktif)
            ->select(['id', 'name'])
            ->withCount(['henkaten as open_problems_count' => function ($query) {
                // Bulan berjalan saja. Tanpa batas waktu angkanya cuma bisa naik
                // dan jadi hiasan; yang berguna di sidebar adalah "masih perlu
                // dikerjakan sekarang".
                //
                // "lengkap" mengikuti level di kolom status, bukan selalu tiga
                // tanda tangan — lihat Approval::scopeLengkap()
                $query->where('date', '>=', now()->startOfMonth())
                    ->where(function ($problem) {
                        $problem->whereDoesntHave('troubleshoot')
                            ->orWhereDoesntHave('approval', fn ($approval) => $approval->lengkap());
                    });
            }])
            ->get()
            ->sort(fn ($a, $b) => strnatcasecmp($a->name, $b->name))
            ->map(fn ($line) => [$line->name, '/line/' . $line->id . '/' . $originAktif, '/line/' . $line->id, $line->open_problems_count])
            ->values()
            ->all()
        : ($isTrialNavigation ? ($trialLineMenu ?? []) : []);

    $daftarOriginBrand = auth()->user()?->activeOriginIds() ?? [];
    $refreshOnBrandClick = count($daftarOriginBrand) === 1 && ! auth()->user()?->canManageOrigins();
    $brandHref = $isTrialNavigation ? '#dashboard' : ($refreshOnBrandClick
        ? url()->full()
        : route('portal'));

    $menu = [
        'Operasional' => [
            'ti-activity',
            [
                ['Dashboard', '/dashboard', 'dashboard-link'],
                // Disembunyikan sementara: isinya mirip Dashboard (papan andon
                // semua line). Route /lineDashboard tetap hidup, jadi tautan
                // lama & bookmark tidak mati — tinggal buka baris ini untuk
                // memunculkannya lagi.
                // ['Line', '/lineDashboard', 'lineDashboard-link'],
                ...($isGlobalMaster ? [] : [['Line', null, null, $lineMenu]]),
                ['Planning', '/employee/planning', 'planning-link'],
                ['Active Employee', '/employee/active', 'active-employee-link'],
                ['Attendance', '/attendance', 'attendance-link'],
            ],
        ],
        'Henkaten' => [
            'ti-alert-triangle',
            [
                ['History & Approval', '/history', 'history-link'],
                ['Report', '/dashboard/report', 'report-link'],
                ['Henkaten Management', '/henkatenManagement', 'henkatenManagement-link'],
                ['Riwayat Yel-yel', '/safetyThemeHistory', 'safety-theme-link'],
            ],
        ],
        'Karyawan' => [
            'ti-users',
            [
                ['Master Employee', '/employee', 'employee-master-link'],
            ],
        ],
        'Skill' => [
            'ti-barbell',
            [
                ['Skill / Job', '/skill', 'skill-link'],
                ['Minimum Skill', '/skill/minimum', 'skillMinimum-link'],
                ['Skill Matrix', '/skillMatrix', 'skillMatrix-link'],
            ],
        ],
        'Master & Dokumen' => [
            'ti-database',
            [
                ...(auth()->user()?->canManageOrigins() || $isTrialNavigation ? [['Master Origin', '/origins', null]] : []),
                ['Master Line', '/lines', 'addLine-link'],
                ['Master Mesin', '/machines', 'machines-link'],
                ...(auth()->user()?->canManageOrigins() ? [['Rotasi Planning', '/planning-rotation', null]] : []),
                ['Standard', '/standard', 'standard-link'],
                ['OPL', '/opl', 'opl-link'],
                ['Yel-yel', '/yell', null],
            ],
        ],
        'Sistem' => [
            'ti-settings',
            [
                ['Pengaturan', '/settings', 'settings-link'],
            ],
        ],
    ];

    $path = $isTrialNavigation ? ($trialPath ?? '/dashboard') : '/' . request()->path();
    $isItemActive = function ($href) use ($path) {
        return match ($href) {
            '/dashboard' => str_starts_with($path, '/dashboard') && !str_starts_with($path, '/dashboard/report'),
            '/employee' => str_starts_with($path, '/employee') && !str_starts_with($path, '/employee/planning') && !str_starts_with($path, '/employee/active'),
            '/skill' => request()->routeIs('skill.index'),
            '/skill/minimum' => request()->routeIs('skill.minimum.*', 'minimumSkill.*'),
            default => str_starts_with($path, $href),
        };
    };
@endphp

<aside class="app-sidebar" id="appSidebar">
    <div class="app-brand">
        <a class="app-brand-link" href="{{ $brandHref }}"
            title="{{ $refreshOnBrandClick ? 'Refresh halaman' : 'Buka portal' }}">
            <span class="app-brand-mark"><i class="ti ti-activity"></i></span>
            <span class="app-brand-name">HENKATEN</span>
        </a>
        <button type="button" class="sidebar-mode-toggle" id="sidebarModeToggle"
            aria-label="Minimalkan sidebar" title="Minimalkan sidebar" aria-expanded="true">
            <i class="ti ti-layout-sidebar-left-collapse"></i>
        </button>
    </div>

    <nav class="app-nav">
        <span class="app-nav-pill" aria-hidden="true"></span>
        @foreach ($menu as $judul => [$ikon, $items])
            @php
                // href sendiri DAN href anak-anaknya ikut menentukan grup terbuka
                $semuaHref = fn ($item) => array_merge(
                    $item[1] ? [$item[1]] : [],
                    array_map(fn ($anak) => $anak[2], $item[3] ?? []),
                );
                $aktif = collect($items)->flatMap($semuaHref)->contains($isItemActive);
                $id = 'nav-' . Str::slug($judul);
            @endphp

            <div class="app-nav-section">
                <button type="button" class="app-nav-group {{ $aktif ? 'has-active' : '' }}" data-group="{{ $id }}"
                    aria-label="{{ $judul }}" aria-expanded="{{ $aktif ? 'true' : 'false' }}" aria-controls="{{ $id }}">
                    <i class="ti {{ $ikon }} sidebar-nav-icon"></i>
                    <span>{{ $judul }}</span>
                    <i class="ti ti-chevron-down chev"></i>
                </button>

                <div class="app-nav-sub" id="{{ $id }}" @unless ($aktif) hidden @endunless>
                    <strong class="app-nav-flyout-title">{{ $judul }}</strong>
                    @foreach ($items as $item)
                        @php
                            [$label, $href, $linkId] = [$item[0], $item[1], $item[2]];
                            $anak = $item[3] ?? [];
                        @endphp

                        @if ($anak)
                            {{-- tingkat ketiga memakai <details> bawaan browser, bukan
                                 skrip buka-tutup kedua --}}
                            @php
                                $anakAktif = collect($anak)->contains(fn ($a) => $isItemActive($a[2]));
                                // Penanda di induknya: saat tertutup, isinya tidak kelihatan
                                // sama sekali — tanpa ini orang harus membuka dulu untuk tahu
                                // ada yang perlu ditangani.
                                $anakBermasalah = collect($anak)->filter(fn ($a) => ($a[3] ?? 0) > 0)->count();
                            @endphp
                            <details class="app-nav-nest" @if ($anakAktif) open @endif>
                                <summary class="app-nav-link">
                                    <span>{{ $label }}</span>
                                    @if ($anakBermasalah)
                                        {{-- kelas yang sama persis dengan badge angka di tiap line,
                                             supaya warnanya tidak bisa menyimpang dari anaknya --}}
                                        {{-- teks pembaca layar DI DALAM badge, sama seperti badge angka
                                             di tiap line — biar chevron tetap tetangga langsungnya --}}
                                        <span class="badge bg-light-warning line-problem-count nav-nest-seru"
                                            title="{{ $anakBermasalah }} line punya problem terbuka bulan ini">!<span
                                                class="visually-hidden"> {{ $anakBermasalah }} line punya problem terbuka</span></span>
                                    @endif
                                    <i class="ti ti-chevron-down chev"></i>
                                </summary>
                                <div class="app-nav-anak">
                                    @foreach ($anak as [$anakLabel, $anakHref, $anakCocok, $problemCount])
                                        <a class="app-nav-link {{ $isItemActive($anakCocok) ? 'active' : '' }}"
                                            href="{{ $anakHref }}">
                                            <span>{{ $anakLabel }}</span>
                                            @if ($problemCount > 0)
                                                <span class="badge bg-light-warning line-problem-count"
                                                    title="{{ $problemCount }} problem terbuka bulan ini: belum troubleshoot atau approval belum lengkap">
                                                    {{ $problemCount }}<span class="visually-hidden"> problem terbuka bulan ini</span>
                                                </span>
                                            @endif
                                        </a>
                                    @endforeach
                                </div>
                            </details>
                        @else
                            <a class="app-nav-link {{ $isItemActive($href) ? 'active' : '' }}" href="{{ $href }}"
                                @if ($linkId) id="{{ $linkId }}" @endif>
                                <span>{{ $label }}</span>
                            </a>
                        @endif
                    @endforeach
                </div>
            </div>
        @endforeach
    </nav>

    <form action="{{ route('logout.auth') }}" method="POST" class="app-sidebar-footer">
        @csrf
        <button type="submit" class="btn btn-light sidebar-logout" id="logout" title="Keluar">
            <i class="ti ti-power"></i>
            <span>Keluar</span>
        </button>
    </form>
</aside>
