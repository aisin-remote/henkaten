@extends('layouts.root.main')

@section('main')
    @include('pages.website.partials.list-page', [
        'title' => 'Skill / Job',
        'subtitle' => 'Daftar skill yang dipakai di seluruh line',
        'tableId' => 'tabelSkill',
        'rows' => $masterSkill,
        'searchPlaceholder' => 'Cari skill...',
        'emptyText' => 'Belum ada skill terdaftar.',
        'addLabel' => 'Tambah skill',
        'formAction' => route('skill.regist'),
        'formRepeater' => true,
        'hiddenFields' => ['origin' => $originId],
        'fields' => [['Nama skill', 'name']],
        'kpis' => [['Total skill', $masterSkill->count(), '', 'terdaftar']],
        'columns' => [
            ['Nama skill', fn($s) => '<b>' . e($s->name) . '</b>'],
            [
                'Level tersedia',
                fn($s) => collect(explode(',', $s->levels ?? ''))
                    ->filter()
                    ->sort()
                    ->map(fn($l) => '<span class="badge bg-light-secondary">' . e($l) . '</span>')
                    ->implode(' '),
            ],
        ],
        'rowActions' => function ($s) {
            $name = e($s->name);
            return '<button type="button" class="btn btn-sm btn-light-secondary" data-edit-skill="' . $name . '" aria-label="Ubah skill"><i class="ti ti-pencil"></i></button> <form action="' . route('skill.destroy', $s->name) . '" method="POST" class="d-inline" onsubmit="return confirm(\'Hapus skill ini dari semua level?\')">' . csrf_field() . method_field('DELETE') . '<button class="btn btn-sm btn-light-danger" aria-label="Hapus skill"><i class="ti ti-trash"></i></button></form>';
        },
    ])
@endsection

@push('scripts')
    <script>
        document.addEventListener('click', async event => {
            const button = event.target.closest('[data-edit-skill]');
            if (!button) return;

            const oldName = button.dataset.editSkill;
            const newName = window.prompt('Nama skill baru', oldName)?.trim();
            if (!newName || newName === oldName) return;

            try {
                const response = await fetch(`{{ url('/skill/edit') }}/${encodeURIComponent(oldName)}/${encodeURIComponent(newName)}`);
                const result = await response.json();
                if (!response.ok || result.status !== 'success') throw new Error(result.message || 'Gagal mengubah skill.');
                window.location.reload();
            } catch (error) {
                window.alert(error.message);
            }
        });
    </script>
@endpush
