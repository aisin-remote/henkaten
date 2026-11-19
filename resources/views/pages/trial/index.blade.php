<!doctype html>
<html lang="id">
<head>
    @include('layouts.partials.head')
    <link rel="stylesheet" href="{{ asset('css/trial.css') }}?v={{ filemtime(public_path('css/trial.css')) }}">
</head>
<body data-trial-account="{{ auth()->id() }}">
    <div class="app" id="trialApp">
        <aside class="app-sidebar" id="trialSidebar">
            <div class="app-brand"><a class="app-brand-link" href="#dashboard"><span class="app-brand-mark"><i class="ti ti-activity" aria-hidden="true"></i></span><span class="app-brand-name">HENKATEN</span></a></div>
            <nav class="app-nav" id="trialNav" aria-label="Navigasi trial"></nav>
            <form class="app-sidebar-footer" method="POST" action="{{ route('logout.auth') }}">
                @csrf
                <button class="btn btn-light sidebar-logout" type="submit"><i class="ti ti-power" aria-hidden="true"></i> Keluar</button>
            </form>
        </aside>
        <div class="app-main">
            <header class="app-topbar trial-topbar">
                <a class="btn btn-light btn-sm d-lg-none" href="#trialNav" id="trialMenu">Menu</a>
                <div class="trial-context" id="trialContext"></div>
                <button class="btn btn-light btn-sm" id="trialTheme" type="button" aria-label="Ganti tema"><i class="ti ti-moon" aria-hidden="true"></i></button>
            </header>
            <main class="app-content">
                <div class="trial-banner">
                    <div><strong>Mode trial</strong><span>Data contoh dan perubahan disimpan di browser ini.</span></div>
                    <button class="btn btn-light btn-sm" id="trialReset" type="button">Reset trial</button>
                </div>
                <div id="trialFeedback" class="trial-feedback" role="status" aria-live="polite"></div>
                <div id="trialContent" aria-busy="true"><p>Menyiapkan data trial lokal…</p></div>
                <noscript><div class="alert alert-danger">Aktifkan JavaScript untuk mencoba transaksi lokal.</div></noscript>
            </main>
        </div>
    </div>
    <div class="modal" id="trialDialog" tabindex="-1" aria-labelledby="trialDialogTitle" aria-hidden="true">
        <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
            <form class="modal-content" id="trialForm">
                <div class="modal-header"><h2 class="modal-title" id="trialDialogTitle"></h2><button class="btn-close" type="button" data-bs-dismiss="modal" aria-label="Tutup"></button></div>
                <div class="modal-body"><div id="trialFormError" class="alert alert-danger" role="alert" hidden></div><div id="trialFields"></div></div>
                <div class="modal-footer"><button class="btn btn-light" type="button" data-bs-dismiss="modal">Tutup</button><button class="btn btn-primary" id="trialSave" type="submit">Simpan</button></div>
            </form>
        </div>
    </div>
    <script src="{{ asset('js/jquery-3.6.3.min.js') }}"></script>
    <script src="{{ asset('dist/libs/bootstrap/dist/js/bootstrap.bundle.min.js') }}"></script>
    <script src="{{ asset('dist/libs/select2/dist/js/select2.full.min.js') }}"></script>
    <script type="module" src="{{ asset('js/trial-app.js') }}?v={{ filemtime(public_path('js/trial-app.js')) }}"></script>
</body>
</html>
