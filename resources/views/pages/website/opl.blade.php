@extends('layouts.root.main')

@section('main')
    @include('pages.website.partials.list-page', [
        'title' => 'OPL',
        'subtitle' => 'One Point Lesson' . ($origin ? ' · ' . $origin->name : ''),
        'tableId' => 'tabelopl',
        'rows' => $opls,
        'searchPlaceholder' => 'Cari berkas...',
        'emptyText' => 'Belum ada dokumen yang diunggah.',
        'addLabel' => 'Unggah OPL',
        'formAction' => route('opl.submit'),
        'hiddenFields' => ['origin' => $origin->id ?? ''],
        'formMultipart' => true,
        'formRepeater' => true,
        'fields' => [['Berkas', 'name', 'file', ['accept' => '.pdf,.jpg,.jpeg,.png,.gif,.xls,.xlsx,.csv']]],
        'kpis' => [
            ['Total dokumen', $opls->count(), '', 'tersimpan'],
            [
                'Bisa dilihat',
                $opls->filter(fn($r) => in_array(strtolower(pathinfo($r->file, PATHINFO_EXTENSION)), ['pdf', 'jpg', 'jpeg', 'png', 'gif']))->count(),
                '',
                'pdf & gambar',
            ],
            [
                'Spreadsheet',
                $opls->filter(fn($r) => in_array(strtolower(pathinfo($r->file, PATHINFO_EXTENSION)), ['xls', 'xlsx', 'csv']))->count(),
                '',
                'diunduh',
            ],
        ],
        'columns' => [
            // basename: sejak dipisah per plant, kolom file menyimpan "{origin}/{nama}"
            [
                'Berkas',
                fn($r) => '<b>' . e(basename($r->file)) . '</b>' .
                    ($r->origin_id ? '' : ' <span class="badge bg-light-secondary">semua plant</span>'),
            ],
            [
                'Jenis',
                fn($r) => '<span class="badge bg-light-secondary">' . strtoupper(pathinfo($r->file, PATHINFO_EXTENSION)) . '</span>',
            ],
        ],
        'rowActions' => function ($r) {
            $path = asset('uploads/opl/' . $r->file);
            $ext = strtolower(pathinfo($r->file, PATHINFO_EXTENSION));

            // pdf & gambar dibuka di panel; spreadsheet tidak bisa ditampilkan
            // browser, jadi diunduh
            return in_array($ext, ['pdf', 'jpg', 'jpeg', 'png', 'gif'])
                ? '<button class="btn btn-sm btn-light-secondary lihat-berkas" data-file="' . $path . '" data-type="' . $ext . '"><i class="ti ti-eye"></i></button>'
                : '<a class="btn btn-sm btn-light-secondary" href="' . $path . '" download><i class="ti ti-download"></i></a>';
        },
    ])

    @include('pages.website.partials.file-viewer')
@endsection
