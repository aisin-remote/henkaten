@extends('layouts.root.main')

@section('main')
    @include('pages.website.partials.list-page', [
        'title' => 'Riwayat Yel-yel',
        'subtitle' => 'Jadwal tiga butir yel-yel yang berulang setiap bulan',
        'tableId' => 'tabelSafety',
        'rows' => $safetyThemeHistories,
        'searchPlaceholder' => 'Cari yel-yel...',
        'emptyText' => 'Belum ada riwayat yel-yel.',
        'kpis' => [['Total set', $safetyThemeHistories->count(), '', 'jadwal berulang bulanan']],
        'columns' => [
            ['Jadwal', fn($s) => 'Setiap tanggal ' . $s->dayOfMonth()],
            ['Yel-yel', fn($s) => '<b>' . e(collect([$s->item_no_1, $s->item_no_2, $s->item_no_3])->filter()->join(' · ')) . '</b>'],
        ],
    ])
@endsection
