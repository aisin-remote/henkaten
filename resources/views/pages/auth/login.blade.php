@extends('layouts.root.auth')

@section('main')
    <div class="login-intro" aria-hidden="true">
        <div class="login-intro-lockup">
            <div class="login-intro-word" aria-label="HENKATEN">
                <span style="--i: 0">H</span><span style="--i: 1">E</span><span style="--i: 2">N</span><span
                    style="--i: 3">K</span><span class="login-intro-accent" style="--i: 4">A</span><span
                    style="--i: 5">T</span><span style="--i: 6">E</span><span style="--i: 7">N</span>
            </div>
            <p class="login-intro-tagline">Digital change management</p>
        </div>
    </div>

    <div class="mb-4"><div class="d-label mb-2">Selamat datang</div><h2 class="mb-2">Masuk ke Digital Henkaten</h2><p class="text-muted mb-0">Gunakan NPK dan password akunmu.</p></div>
    @if (session('error'))<div class="alert alert-danger">{{ session('error') }}</div>@endif
    <form method="POST" action="{{ route('login.authenticate') }}">@csrf
        <div class="mb-3"><label for="npk" class="form-label">NPK</label><input type="text" class="form-control form-control-lg" id="npk" name="npk" value="{{ old('npk') }}" autocomplete="username" autofocus required></div>
        <div class="mb-4"><label for="password" class="form-label">Password</label><input type="password" class="form-control form-control-lg" id="password" name="password" autocomplete="current-password" required></div>
        <button type="submit" class="btn btn-primary w-100 py-3"><i class="ti ti-login"></i> Masuk</button>
        <p class="text-center text-muted mt-4 mb-0">Belum punya akun? <a class="fw-bold text-decoration-underline" href="{{ route('register.index') }}">Daftar</a></p>
    </form>
@endsection
