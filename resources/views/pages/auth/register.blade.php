@extends('layouts.root.auth')

@section('main')
    <div class="mb-4"><div class="d-label mb-2">Akun baru</div><h2 class="mb-2">Daftar Digital Henkaten</h2><p class="text-muted mb-0">Lengkapi data akses operasional.</p></div>
    @if (session('success'))<div class="alert alert-success">{{ session('success') }}</div>@endif
    @if ($errors->any())<div class="alert alert-danger"><ul class="mb-0">@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
    <form method="POST" action="{{ route('register.store') }}">@csrf
        <div class="row g-3">
            <div class="col-12"><label for="name" class="form-label">Nama</label><input class="form-control" id="name" name="name" value="{{ old('name') }}" required></div>
            <div class="col-md-6"><label for="npk" class="form-label">NPK</label><input class="form-control" id="npk" name="npk" value="{{ old('npk') }}" required></div>
            <div class="col-md-6"><label for="role" class="form-label">Role</label><select class="form-select" id="role" name="role">@foreach (['OPR'=>'Operator','JP'=>'JP','LDR'=>'Leader','SPV'=>'SPV','MGR'=>'Manager'] as $value => $label)<option value="{{ $value }}" @selected(old('role')===$value)>{{ $label }}</option>@endforeach</select></div>
            <div class="col-12"><label for="origin" class="form-label">Department</label><select class="form-select select2" id="origin" name="origin_id[]" multiple required data-placeholder="Pilih department">@foreach ($origins as $origin)<option value="{{ $origin->id }}" @selected(in_array($origin->id, (array) old('origin_id', [])))>{{ $origin->name }}</option>@endforeach</select><small class="text-muted">Bisa dipilih lebih dari satu.</small></div>
            <div class="col-md-6"><label for="password" class="form-label">Password</label><input type="password" class="form-control" id="password" name="password" required></div>
            <div class="col-md-6"><label for="password_confirmation" class="form-label">Konfirmasi password</label><input type="password" class="form-control" id="password_confirmation" name="password_confirmation" required></div>
        </div>
        <button type="submit" class="btn btn-primary w-100 py-3 mt-4"><i class="ti ti-user-plus"></i> Daftar</button>
        <p class="text-center text-muted mt-4 mb-0">Sudah punya akun? <a class="fw-bold text-decoration-underline" href="{{ route('login.index') }}">Masuk</a></p>
    </form>
@endsection
