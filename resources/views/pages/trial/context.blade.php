<header class="app-topbar">
    <button type="button" class="btn btn-light btn-sm sidebar-mobile-toggle" id="sidebarToggle" aria-expanded="false" aria-controls="appSidebar" aria-label="Buka menu navigasi"><i class="ti ti-menu-2"></i></button>
    <strong class="d-none d-md-inline">Digital Henkaten</strong>
    <div class="ms-auto topbar-tools">
        <button type="button" class="btn btn-light btn-sm topbar-icon-btn" id="themeToggle" aria-label="Ganti tema"><i class="ti ti-moon"></i></button>
        <div class="topbar-context">
            <span class="topbar-origin d-none d-sm-inline">{{ $origin->name }}</span>
            <span class="badge bg-light-info topbar-shift">{{ $shift->name }}</span>
        </div>
    </div>
</header>
