@extends('layouts.root.main')

@section('main')
    @php
        $matrixRoute = ['originId' => $origin?->id];
        $matrixUrl = route('skillMatrix.index', $matrixRoute);
        $documentsUrl = route('skillMatrix.index', $matrixRoute + ['tab' => 'dokumen']);
    @endphp

    <div class="toolbar">
        <div class="me-auto">
            <h1>Skill Matrix</h1>
            @if ($origin)
                <div class="sub">{{ $origin->name }}</div>
            @endif
        </div>
    </div>

    <nav class="tabs" aria-label="Tampilan Skill Matrix">
        <a href="{{ $matrixUrl }}" @class(['on' => ! $showDocuments]) @if (! $showDocuments) aria-current="page" @endif>Cadangan operator</a>
        <a href="{{ $documentsUrl }}" @class(['on' => $showDocuments]) @if ($showDocuments) aria-current="page" @endif>Dokumen</a>
    </nav>

    @if ($showDocuments)
    @include('pages.website.partials.list-page', [
        'title' => 'Skill Matrix',
        'showHeading' => false,
        'tableId' => 'tabelskillMatrix',
        'rows' => $skills,
        'searchPlaceholder' => 'Cari berkas...',
        'emptyText' => 'Belum ada dokumen yang diunggah.',
        'addLabel' => 'Unggah matriks',
        'formAction' => route('skillMatrix.submit'),
        'hiddenFields' => ['origin' => $origin->id ?? ''],
        'formMultipart' => true,
        'formRepeater' => true,
        'fields' => [['Berkas', 'name', 'file', ['accept' => '.pdf,.jpg,.jpeg,.png,.gif,.xls,.xlsx,.csv']]],
        'kpis' => [
            ['Total dokumen', $skills->count(), '', 'tersimpan'],
            [
                'Bisa dilihat',
                $skills->filter(fn($r) => in_array(strtolower(pathinfo($r->file, PATHINFO_EXTENSION)), ['pdf', 'jpg', 'jpeg', 'png', 'gif']))->count(),
                '',
                'pdf & gambar',
            ],
            [
                'Spreadsheet',
                $skills->filter(fn($r) => in_array(strtolower(pathinfo($r->file, PATHINFO_EXTENSION)), ['xls', 'xlsx', 'csv']))->count(),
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
            $path = \Illuminate\Support\Facades\Storage::url($r->file);
            $ext = strtolower(pathinfo($r->file, PATHINFO_EXTENSION));

            // pdf & gambar dibuka di panel; spreadsheet tidak bisa ditampilkan
            // browser, jadi diunduh
            return in_array($ext, ['pdf', 'jpg', 'jpeg', 'png', 'gif'])
                ? '<button class="btn btn-sm btn-light-secondary lihat-berkas" data-file="' . $path . '" data-type="' . $ext . '"><i class="ti ti-eye"></i></button>'
                : '<a class="btn btn-sm btn-light-secondary" href="' . $path . '" download><i class="ti ti-download"></i></a>';
        },
    ])

    @include('pages.website.partials.file-viewer')
    @else
        @include('pages.website.partials.operator-skill-coverage')
    @endif
@endsection
