@php
    $destination = auth()->check() ? url('/portal') : route('login.index');
    $destinationLabel = auth()->check() ? 'Kembali ke aplikasi' : 'Kembali ke login';
@endphp
<!DOCTYPE html>
<html lang="id">
<head>
    <title>Error {{ $code }} · {{ $title }} · Digital Henkaten</title>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <link rel="shortcut icon" type="image/png" href="{{ asset('images/favicon.ico') }}">
    <link rel="stylesheet" href="{{ asset('css/bootstrap.min.css') }}">
    <link rel="stylesheet" href="{{ asset('css/tabler-icons.css') }}">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="{{ asset('css/theme.css') }}">
    <style>
        .error-screen { min-height: 100vh; display: grid; place-items: center; padding: 24px; }
        .error-card { width: min(100%, 620px); padding: clamp(28px, 7vw, 56px); border: 1px solid var(--c-line); border-radius: var(--r-panel); background: var(--c-card); text-align: center; }
        .error-mark { width: 52px; height: 52px; margin: 0 auto 24px; font-size: 22px; }
        .error-code { margin-bottom: 8px; color: var(--c-ink-muted); font-size: 12px; font-weight: 800; letter-spacing: .12em; text-transform: uppercase; }
        .error-title { margin: 0; font-size: clamp(30px, 6vw, 44px); line-height: 1.12; letter-spacing: -.04em; }
        .error-message { max-width: 430px; margin: 16px auto 26px; color: var(--c-ink-muted); font-size: 15px; }
        .error-action { display: inline-flex; align-items: center; gap: 8px; }
    </style>
</head>
<body>
    <main class="error-screen">
        <section class="error-card" aria-labelledby="error-title">
            <span class="app-brand-mark error-mark" aria-hidden="true"><i class="ti ti-alert-triangle"></i></span>
            <p class="error-code">Error {{ $code }}</p>
            <h1 class="error-title" id="error-title">{{ $title }}</h1>
            <p class="error-message">{{ $message }}</p>
            <a class="btn btn-primary error-action" href="{{ $destination }}">
                <i class="ti ti-arrow-left" aria-hidden="true"></i> {{ $destinationLabel }}
            </a>
        </section>
    </main>
</body>
</html>
