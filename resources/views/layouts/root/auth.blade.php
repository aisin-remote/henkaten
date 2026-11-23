<!DOCTYPE html>
<html lang="id">

<head>
    <title>{{ $title ?? 'Digital Henkaten' }}</title>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    {{-- SVG dulu (satu berkas untuk semua ukuran, ikut tema bilah tab);
         .ico tetap ada untuk browser lama yang belum paham SVG. --}}
    <link rel="icon" type="image/svg+xml" href="{{ asset('images/favicon.svg') }}">
    <link rel="alternate icon" type="image/x-icon" href="{{ asset('images/favicon.ico') }}">
    <script>
        (function() {
            var t = localStorage.getItem('tema') || (matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' :
                'light');
            document.documentElement.setAttribute('data-theme', t)
        })();
    </script>
    <link rel="stylesheet" href="{{ asset('css/bootstrap.min.css') }}">
    <link rel="stylesheet" href="{{ asset('css/tabler-icons.css') }}">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap"
        rel="stylesheet">
    {{-- Semua select pada form autentikasi mengikuti komponen yang sama dengan
         aplikasi; Department tetap mendukung pilihan lebih dari satu. --}}
    <link rel="stylesheet" href="{{ asset('dist/libs/select2/dist/css/select2.min.css') }}">
    <link rel="stylesheet" href="{{ asset('css/theme.css') }}?v={{ filemtime(public_path('css/theme.css')) }}">
</head>

<body>
    <main class="auth-shell">
        <section class="auth-brand">
            <div class="app-brand p-0"><span class="app-brand-mark"><i
                        class="ti ti-activity"></i></span><span>HENKATEN</span></div>
            <div class="auth-brand-copy"><span class="badge bg-light-info mb-3">HENKATEN DIGITAL</span>
                <h1>Monitoring Semua Perubahan di Line</h1>
                <p>Pantau 4M, planning, attendance, skill, dan penanganan abnormality dalam satu alur kerja.</p>
            </div>
            <div class="legend">
                @foreach (['running' => 'RUNNING', 'henkaten' => 'HENKATEN', 'stop' => 'STOP', 'off' => 'OFF'] as $status => $label)
                    <span><i
                            class="sh {{ ['running' => 'sh-circle', 'henkaten' => 'sh-triangle', 'stop' => 'sh-x', 'off' => 'sh-zzz'][$status] }}"></i>{{ $label }}</span>
                @endforeach
            </div>
        </section>
        <section class="auth-form">
            <div class="auth-card">@yield('main')</div>
        </section>
    </main>
    <script src="{{ asset('js/jquery-3.6.3.min.js') }}"></script>
    <script src="{{ asset('dist/libs/bootstrap/dist/js/bootstrap.bundle.min.js') }}"></script>
    <script src="{{ asset('dist/libs/select2/dist/js/select2.full.min.js') }}"></script>
    <script>
        // Diinisialisasi di sini, bukan lewat select2.init.js milik template
        // lama — berkas itu juga menyentuh elemen yang tidak ada di halaman ini.
        $(function() {
            // per elemen, supaya data-placeholder masing-masing terbaca.
            // $(this) di dalam objek opsi menunjuk ke konteks luar, bukan elemennya.
            $('select').each(function() {
                var kosong = $(this).find('option[value=""]').first();
                $(this).select2({
                    width: '100%',
                    placeholder: $(this).data('placeholder') || kosong.text() || 'Pilih...',
                    allowClear: !$(this).prop('multiple') && kosong.length > 0
                });
            });
        });
    </script>
    @stack('scripts')
</body>

</html>
