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
        request()->is('machines*') => 'Master Mesin',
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
            @include('layouts.partials.global-search')
            <button type="button" class="btn btn-light btn-sm topbar-icon-btn" id="themeToggle"
                title="Ganti tema" aria-label="Ganti tema">
                <i class="ti ti-moon"></i>
            </button>
        </div>

        @isset($operationalNotch)
            @include('layouts.partials.header-context', ['headerContext' => $operationalNotch])
        @endisset

        @if (request()->routeIs('origins.index', 'planning-rotation.index') && auth()->user()->activeOriginIds() !== [])
            <a class="btn btn-light btn-sm text-nowrap" href="{{ route('portal') }}">Pilih origin</a>
        @endif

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
    document.addEventListener('click', function(e) {
        var kartu = e.target.closest('.dc-card');
        if (!kartu) return;
        var origin = document.body.dataset.activeOrigin || localStorage.getItem('origin_id');
        window.location.assign('/line/' + kartu.id + (origin ? '/' + origin : ''));
    });
</script>
