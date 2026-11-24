{{--
    Isi <head> bersama untuk semua layout.
    Dikeluarkan dari main.blade.php saat layout kiosk (portal) dibuat, supaya
    daftar aset tidak disalin dua kali dan tidak bisa menyimpang.
--}}
<title>Digital Henkaten</title>
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta http-equiv="Content-Type" content="text/html; charset=UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1" />
    <meta name="handheldfriendly" content="true" />
    <meta name="MobileOptimized" content="width" />
    <meta http-equiv="X-UA-Compatible" content="IE=edge" />
    {{-- SVG dulu (satu berkas untuk semua ukuran, ikut tema bilah tab);
         .ico tetap ada untuk browser lama yang belum paham SVG. --}}
    <link rel="icon" type="image/svg+xml" href="{{ asset('images/favicon.svg') }}">
    <link rel="alternate icon" type="image/x-icon" href="{{ asset('images/favicon.ico') }}">

    {{--
        Tema ditetapkan SEBELUM CSS dimuat supaya halaman tidak berkedip putih
        dulu saat mode gelap aktif. Pilihan "ikut sistem" diselesaikan di sini
        menjadi nilai pasti pada data-theme, jadi CSS cukup punya satu blok
        mode gelap — tanpa kembaran di @media (prefers-color-scheme) yang cepat
        atau lambat akan berbeda isinya.
    --}}
    <script>
        (function() {
            var t = localStorage.getItem('tema') ||
                (matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light');
            document.documentElement.setAttribute('data-theme', t);
            var s = localStorage.getItem('sidebar_mode');
            document.documentElement.setAttribute('data-sidebar', s === 'ikon' ? 'ikon' : 'penuh');
        })();
    </script>
    @auth
        <script id="notchVisibilityScript" data-user-id="{{ auth()->id() }}" src="{{ asset('js/notch-visibility.js') }}?v={{ filemtime(public_path('js/notch-visibility.js')) }}"></script>
    @endauth

    {{-- Bootstrap polos. Template Modernize (dist/css/style.min.css) tidak lagi
         dimuat: warnanya hardcoded sehingga tidak bisa diikat ke token tema. --}}
    <link rel="stylesheet" href="{{ asset('css/bootstrap.min.css') }}">

    {{-- Ikon dikeluarkan dari style.min.css agar tetap hidup tanpa template. --}}
    <link rel="stylesheet" href="{{ asset('css/tabler-icons.css') }}">

    {{-- DataTables tetap pasangan Bootstrap 4: berkas JS versi Bootstrap 5
         (dataTables.bootstrap5.min.js) TIDAK ada di repo, hanya CSS-nya. Memuat
         CSS BS5 tanpa JS pasangannya membuat markup paginasi tidak cocok.
         Nama kelas paginasi sama di BS4 & BS5, jadi pasangan ini aman — dan
         tampilannya sudah diambil alih theme.css. --}}
    <link rel="stylesheet" href="{{ asset('css/dataTables.bootstrap4.min.css') }}">
    <link rel="stylesheet" href="{{ asset('css/bootstrap4-toggle.min.css') }}">
    <link rel="stylesheet" href="{{ asset('dist/libs/select2/dist/css/select2.min.css') }}">
    <link rel="stylesheet" href="{{ asset('css/iziToast.min.css') }}">
    <link rel="stylesheet" href="{{ asset('dist/css/daterangepicker.css') }}">

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap"
        rel="stylesheet">

    {{-- Tema aplikasi: harus dimuat TERAKHIR agar menang atas Bootstrap & plugin.

         ?v= diisi waktu ubah berkasnya. Tanpa ini browser memakai salinan lama
         sampai pemakainya tahu harus hard-refresh — dan mereka tidak tahu: yang
         terlihat cuma tampilan yang "tidak berubah padahal sudah deploy".

         filemtime() dipanggil tiap request (view cache menyimpan template
         terkompilasi, bukan hasilnya). Itu satu stat() yang sudah di-cache OS;
         ongkosnya tidak terukur dibanding satu kueri pun di halaman ini. --}}
    @php
        $gayaBerkas = fn ($nama) => asset('css/' . $nama)
            . (is_file($p = public_path('css/' . $nama)) ? '?v=' . filemtime($p) : '');
    @endphp
    <link rel="stylesheet" href="{{ $gayaBerkas('theme.css') }}">
    @isset($operationalNotch)
        <link rel="stylesheet" href="{{ $gayaBerkas('operational-notch.css') }}">
    @endisset
    {{-- peta area isometrik; dibuat oleh tools/anatomy/line-floor.mjs --}}
    <link rel="stylesheet" href="{{ $gayaBerkas('anatomy-iso.css') }}">
    <link rel="stylesheet" href="{{ $gayaBerkas('machine-map.css') }}">

    <script src="{{ asset('js/highcharts.js') }}"></script>

    <style>
        /* carousel vertikal milik halaman dashboard lama */
        .vertical-carousel {
            overflow: hidden;
            height: 795px;
            position: relative;
        }

        .carousel-inner {
            display: flex;
            flex-direction: column;
            transition: transform 1s ease-in-out;
        }

        .carousel-item {
            flex: 0 0 auto;
        }
    </style>

    @stack('styles')
