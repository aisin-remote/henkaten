@extends('layouts.root.main')

@section('main')
    @php
        // $line & $skill dikirim controller sebagai koleksi untuk dicari namanya
        $namaLine = fn($id) => optional($lines->firstWhere('id', $id))->name ?? '-';
        $namaSkill = fn($id) => optional($skills->firstWhere('id', $id))->name ?? '-';
    @endphp

    @include('pages.website.partials.list-page', [
        'title' => 'Minimum Skill',
        'subtitle' => 'Syarat skill minimum tiap pos',
        'tableId' => 'tabelMinSkill',
        'rows' => $minimumSkills,
        'searchPlaceholder' => 'Cari line atau skill...',
        'emptyText' => 'Belum ada syarat skill minimum.',
        'addLabel' => 'Tambah syarat',
        'formAction' => route('skill.minimum.regist'),
        'fields' => [
            ['Line', 'line[]', 'select', $lines->pluck('name', 'id')->all()],
            ['Pos', 'pos[]'],
            ['Skill', 'skill[]', 'select', $skills->pluck('name', 'name')->all()],
            ['Level minimum', 'level[]', 'select', [1 => 'Level 1', 2 => 'Level 2', 3 => 'Level 3', 4 => 'Level 4']],
        ],
        'kpis' => [
            ['Total syarat', $minimumSkills->count(), '', 'tercatat'],
            ['Line diatur', $minimumSkills->pluck('line_id')->unique()->count(), '', 'dari ' . $lines->count() . ' line'],
            ['Skill dipakai', $minimumSkills->pluck('skill_id')->unique()->count(), '', 'jenis skill'],
        ],
        'columns' => [
            ['Line', fn($m) => '<span class="badge bg-light-primary">' . e($namaLine($m->line_id)) . '</span>'],
            ['Pos', fn($m) => e($m->pos)],
            ['Skill', fn($m) => '<b>' . e($namaSkill($m->skill_id)) . '</b>'],
            [
                'Level',
                fn($m) => '<div class="d-flex align-items-center gap-2"><div class="bar" style="width:72px"><span style="width:' .
                    min(100, (int) $m->level * 25) .
                    '%"></span></div><small class="text-muted">' .
                    e($m->level) .
                    '</small></div>',
            ],
        ],
        'rowActions' => fn($m) => '<a href="' . route('minimumSkill.edit', $m->id) . '" class="btn btn-sm btn-light-secondary" aria-label="Ubah syarat"><i class="ti ti-pencil"></i></a> <form action="' .
            route('minimumSkill.destroy', $m->id) .
            '" method="POST" class="d-inline" data-confirm="Hapus syarat minimum skill ini?" data-confirm-title="Hapus syarat" data-confirm-button="Hapus">' .
            csrf_field() .
            method_field('DELETE') .
            '<button class="btn btn-sm btn-light-danger"><i class="ti ti-trash"></i></button></form>',
    ])
@endsection
