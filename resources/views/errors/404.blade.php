<!DOCTYPE html>
<html lang="id">
<head>
    <title>Halaman tidak ditemukan · Digital Henkaten</title>
    <meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1">
    <link rel="shortcut icon" type="image/png" href="{{ asset('images/favicon.ico') }}">
    <link rel="stylesheet" href="{{ asset('css/bootstrap.min.css') }}"><link rel="stylesheet" href="{{ asset('css/tabler-icons.css') }}">
    <link rel="preconnect" href="https://fonts.googleapis.com"><link rel="preconnect" href="https://fonts.gstatic.com" crossorigin><link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="{{ asset('css/theme.css') }}">
</head>
<body>
    <main class="min-vh-100 d-grid" style="place-items:center;padding:24px"><div class="text-center" style="max-width:560px"><span class="app-brand-mark mx-auto mb-4"><i class="ti ti-route-off"></i></span><div class="d-label mb-2">Error 404</div><h1 style="font-size:clamp(38px,7vw,72px);letter-spacing:-.05em">Halaman tidak ditemukan.</h1><p class="text-muted mt-3 mb-4">Tautan mungkin sudah berubah atau halaman tidak tersedia untuk akunmu.</p><a class="btn btn-primary" href="{{ auth()->check() ? route('dashboard.index') : route('login.index') }}"><i class="ti ti-arrow-left"></i> Kembali ke {{ auth()->check() ? 'dashboard' : 'login' }}</a></div></main>
</body>
</html>
