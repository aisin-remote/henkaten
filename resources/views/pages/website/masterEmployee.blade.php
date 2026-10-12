@extends('layouts.root.main')

@section('main')
    @include('pages.website.partials.list-page', [
        'title' => 'Master Employee',
        'subtitle' => 'Seluruh karyawan terdaftar',
        'rows' => $masterEmployee,
        'tableId' => 'masterEmployee',
        'searchPlaceholder' => 'Cari karyawan...',
        'kpis' => [
            ['Total', $masterEmployee->count(), '', 'terdaftar'],
            ['Aktif', $masterEmployee->where('status', 'active')->count(), 'text-success', 'dipakai sekarang'],
            ['Operator', $masterEmployee->where('role', 'Operator')->count(), '', 'karyawan'],
            ['PIC', $masterEmployee->whereIn('role', ['JP', 'Leader', 'SPV'])->count(), 'text-warning', 'leader & supervisor'],
        ],
        'columns' => [
            ['Foto', fn($e) => $e->photo && is_file(public_path('uploads/doc/'.$e->photo))
                ? '<img src="'.asset('uploads/doc/'.$e->photo).'" alt="'.e($e->name).'" style="width:34px;height:34px;border-radius:50%;object-fit:cover">'
                : '<span class="av" style="width:34px;height:34px;border-radius:50%;background:var(--c-surface);display:grid;place-items:center;font-size:11px;font-weight:800">'.e(collect(explode(' ', $e->name))->take(2)->map(fn($p) => mb_substr($p, 0, 1))->implode('')).'</span>'],
            ['Nama', fn($e) => '<b>'.e($e->name).'</b>'],
            ['NPK', fn($e) => '<span class="text-muted">'.e($e->npk).'</span>'],
            ['Role', fn($e) => e($e->role)],
            ['Status', fn($e) => '<span class="badge '.(strtolower($e->status ?? '') === 'active' ? 'bg-light-success' : 'bg-light-secondary').'">'.e($e->status ?? '-').'</span>'],
        ],
        'emptyText' => 'Belum ada karyawan terdaftar.',
    ])
@endsection
