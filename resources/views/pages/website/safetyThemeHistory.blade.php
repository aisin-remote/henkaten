@extends('layouts.root.main')

@section('main')
    @include('pages.website.partials.list-page', [
        'title' => 'Riwayat Yel-yel',
        'subtitle' => 'Arsip tiga butir yel-yel harian',
        'tableId' => 'tabelSafety',
        'rows' => $safetyThemeHistories,
        'searchPlaceholder' => 'Cari yel-yel...',
        'emptyText' => 'Belum ada riwayat yel-yel.',
        'kpis' => [
            ['Total set', $safetyThemeHistories->count(), '', 'tercatat'],
            [
                'Bulan ini',
                $safetyThemeHistories->filter(fn($s) => \Carbon\Carbon::parse($s->date)->isCurrentMonth())->count(),
                '',
                'set baru',
            ],
        ],
        'columns' => [
            ['Tanggal', fn($s) => \Carbon\Carbon::parse($s->date)->translatedFormat('j M Y')],
            ['Yel-yel', fn($s) => '<b>' . e(collect([$s->item_no_1, $s->item_no_2, $s->item_no_3])->filter()->join(' · ')) . '</b>'],
        ],
    ])
@endsection
