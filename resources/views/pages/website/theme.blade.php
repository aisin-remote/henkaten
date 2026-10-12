@extends('layouts.root.main')

@section('main')
    @include('pages.website.partials.list-page', [
        'title' => 'Theme',
        'subtitle' => 'Tema bulanan',
        'tableId' => 'tabelTheme',
        'rows' => $themes,
        'searchPlaceholder' => 'Cari tema...',
        'emptyText' => 'Belum ada tema terdaftar.',
        'addLabel' => 'Tambah tema',
        'formAction' => route('theme.regist'),
        'formRepeater' => true,
        'fields' => [['Nama tema', 'name']],
        'kpis' => [['Total tema', $themes->count(), '', 'terdaftar']],
        'columns' => [['Nama tema', fn($t) => '<b>' . e($t->name) . '</b>']],
        'rowActions' => fn($t) => '<form action="' . route('theme.destroy', $t->id) . '" method="POST" class="d-inline" data-confirm="Hapus tema ' . e($t->name) . '?" data-confirm-title="Hapus tema" data-confirm-button="Hapus">' . csrf_field() . '<button class="btn btn-sm btn-light-danger" aria-label="Hapus tema"><i class="ti ti-trash"></i></button></form>',
    ])
@endsection
