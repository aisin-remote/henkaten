@php
    $searchTrial = auth()->user()->isTrial();
    $searchOrigin = $searchTrial ? null : ($operationalNotch['origin']['id'] ?? auth()->user()->originAktif(request()->route('originId')));
    $searchName = $operationalNotch['origin']['name'] ?? $trialHeaderContext['origin']['name']
        ?? ($searchOrigin ? \App\Models\Origin::whereKey($searchOrigin)->value('name') : null);
@endphp
<button type="button" class="btn btn-light btn-sm topbar-icon-btn" id="openGlobalSearch"
    aria-label="Cari di Henkaten" aria-haspopup="dialog" aria-keyshortcuts="Control+k Meta+k" title="Cari (Ctrl + K)">
    <i class="ti ti-search"></i>
</button>
<dialog class="hk-search" id="hkSearch" aria-label="Pencarian global"
    @if (!$searchTrial && $searchOrigin) data-url="{{ route('global.search', $searchOrigin) }}" @endif>
    <div class="hk-search-input">
        <i class="ti ti-search"></i>
        <input type="search" autocomplete="off" maxlength="80" aria-label="Cari menu, line, karyawan, mesin atau nomor kasus"
            placeholder="Cari menu, line, NPK, mesin, nomor kasus…" autofocus>
        <button type="button" class="btn-close" aria-label="Tutup pencarian"></button>
    </div>
    <div class="hk-search-results"></div>
    <div class="hk-search-foot">
        <span>{{ $searchName ?? 'Menu' }}</span>
        <span role="status"></span>
        <span class="d-none d-md-inline">↑ ↓ Pilih &nbsp; Enter Buka &nbsp; Esc Tutup</span>
    </div>
</dialog>
<script defer src="{{ asset('js/global-search.js') }}?v={{ filemtime(public_path('js/global-search.js')) }}"></script>
