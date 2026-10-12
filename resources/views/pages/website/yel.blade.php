@extends('layouts.root.main')

@section('main')
    @include('pages.website.partials.list-page', [
        'title' => 'Yel-yel',
        'subtitle' => 'Tiga butir yang berulang otomatis setiap bulan berdasarkan tanggal',
        'tableId' => 'tabelYel',
        'rows' => $yells,
        'searchPlaceholder' => 'Cari yel-yel...',
        'emptyText' => 'Belum ada yel-yel terdaftar.',
        'addLabel' => 'Tambah yel-yel',
        'formAction' => route('yell.regist'),
        'fields' => [
            ['Tanggal setiap bulan', 'day', 'select', array_combine(range(1, 31), range(1, 31))],
            ['Butir pertama', 'item_no_1'],
            ['Butir kedua', 'item_no_2'],
            ['Butir ketiga', 'item_no_3'],
        ],
        'kpis' => [['Total set', $yells->count(), '', 'jadwal berulang bulanan']],
        'columns' => [
            ['Tanggal', fn($y) => 'Setiap tanggal ' . $y->dayOfMonth()],
            ['Butir 1', fn($y) => e($y->item_no_1)],
            ['Butir 2', fn($y) => e($y->item_no_2)],
            ['Butir 3', fn($y) => e($y->item_no_3)],
        ],
        'rowActions' => function ($y) {
            $payload = e(json_encode([
                'id' => $y->id,
                'day' => $y->dayOfMonth(),
                'item_no_1' => $y->item_no_1,
                'item_no_2' => $y->item_no_2,
                'item_no_3' => $y->item_no_3,
            ]));
            return '<button type="button" class="btn btn-sm btn-light-secondary" data-edit-yell="' . $payload . '" aria-label="Ubah yel-yel"><i class="ti ti-pencil"></i></button> <form action="' . route('yell.destroy', $y->id) . '" method="POST" class="d-inline" onsubmit="return confirm(\'Hapus yel-yel ini?\')">' . csrf_field() . '<button class="btn btn-sm btn-light-danger" aria-label="Hapus yel-yel"><i class="ti ti-trash"></i></button></form>';
        },
    ])
@endsection

@push('scripts')
    <script>
        document.addEventListener('click', async event => {
            const button = event.target.closest('[data-edit-yell]');
            if (!button) return;

            const yell = JSON.parse(button.dataset.editYell);
            const day = window.prompt('Tanggal setiap bulan (1-31)', yell.day)?.trim();
            if (!day) return;
            const first = window.prompt('Butir pertama', yell.item_no_1)?.trim();
            if (!first) return;
            const second = window.prompt('Butir kedua', yell.item_no_2)?.trim();
            if (!second) return;
            const third = window.prompt('Butir ketiga', yell.item_no_3)?.trim();
            if (!third) return;

            try {
                const response = await fetch(`{{ url('/yell') }}/${encodeURIComponent(yell.id)}`, {
                    method: 'PUT',
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
                    },
                    body: JSON.stringify({ day, item_no_1: first, item_no_2: second, item_no_3: third }),
                });
                const result = await response.json();
                if (!response.ok || result.status !== 'success') {
                    const validationMessage = result.errors ? Object.values(result.errors).flat()[0] : null;
                    throw new Error(validationMessage || result.message || 'Gagal mengubah yel-yel.');
                }
                window.location.reload();
            } catch (error) {
                window.alert(error.message);
            }
        });
    </script>
@endpush
