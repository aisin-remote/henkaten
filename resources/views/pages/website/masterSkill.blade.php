@extends('layouts.root.main')

@section('main')
    @include('pages.website.partials.list-page', [
        'title' => 'Master Skill',
        'subtitle' => 'Daftar skill dan levelnya',
        'rows' => $masterSkill,
        'tableId' => 'masterSkill',
        'searchPlaceholder' => 'Cari skill...',
        'kpis' => [
            ['Total', $masterSkill->count(), '', 'terdaftar'],
            ['Level tertinggi', $masterSkill->max('levels') ?? 0, 'text-success', 'level'],
            ['Skill unik', $masterSkill->pluck('name')->unique()->count(), '', 'kategori'],
        ],
        'columns' => [
            ['Nama', fn($s) => '<b>'.e($s->name).'</b>'],
            ['Level', fn($s) => '<div class="d-flex align-items-center gap-2"><div class="bar" style="width:100px"><span style="width:'.min(100, ((int) $s->levels) * 25).'%"></span></div><small class="text-muted">'.e($s->levels).'</small></div>'],
        ],
        'emptyText' => 'Belum ada skill terdaftar.',
    ])
@endsection
