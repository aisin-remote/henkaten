<!DOCTYPE html>
<html lang="id">

<head>
    @include('layouts.partials.head')
</head>

{{--
    Layout tanpa sidebar & topbar.

    Dipakai halaman yang berdiri sendiri sebelum masuk ke aplikasi — saat ini
    Portal, layar pilih plant untuk pengguna dengan lebih dari satu origin.
    Menampilkan menu di sana tidak masuk akal: origin-nya belum dipilih, jadi
    setiap tautan menu belum tahu harus menunjuk ke mana.

    Tetap menyediakan ganti tema dan keluar — tanpa itu pengguna yang mendarat
    di sini tidak punya jalan keluar sama sekali.
--}}

<body class="kiosk">
    <div class="app app-scale-90" id="app">
        <div class="kiosk-bar">
            <span class="kiosk-user">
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

                <span class="d-none d-sm-inline">{{ auth()->user()->name ?? '' }}</span>
            </span>

            @yield('kiosk-actions')

            <button type="button" class="btn btn-light btn-sm" id="themeToggle" title="Ganti tema"
                aria-label="Ganti tema">
                <i class="ti ti-moon"></i>
            </button>

            <form action="{{ route('logout.auth') }}" method="POST" class="d-inline">
                @csrf
                <button type="submit" class="btn btn-light btn-sm" id="logout">
                    <i class="ti ti-power"></i>
                    <span class="d-none d-sm-inline">Keluar</span>
                </button>
            </form>
        </div>

        <main class="kiosk-content">
            @yield('main')
        </main>
    </div>

    <script src="{{ asset('js/jquery-3.6.3.min.js') }}"></script>
    <script src="{{ asset('dist/libs/bootstrap/dist/js/bootstrap.bundle.min.js') }}"></script>

    <script>
        (function() {
            var root = document.documentElement;
            var tombol = document.getElementById('themeToggle');

            function pasangTema(t) {
                root.setAttribute('data-theme', t);
                localStorage.setItem('tema', t);
                tombol.querySelector('i').className = 'ti ' + (t === 'dark' ? 'ti-sun' : 'ti-moon');
            }
            pasangTema(root.getAttribute('data-theme') || 'light');
            tombol.onclick = function() {
                pasangTema(root.getAttribute('data-theme') === 'dark' ? 'light' : 'dark');
            };

            // Origin lama dibuang saat keluar, sama seperti di layout utama.
            var keluar = document.getElementById('logout');
            if (keluar) {
                keluar.addEventListener('click', function() {
                    localStorage.removeItem('origin_id');
                    document.cookie = 'origin=; expires=Thu, 01 Jan 1970 00:00:00 UTC; path=/;';
                });
            }
        })();
    </script>

    @stack('scripts')
</body>

</html>
