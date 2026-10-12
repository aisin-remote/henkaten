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
            return '<button type="button" class="btn btn-sm btn-light-secondary" data-edit-yell="' . $payload . '" data-drawer="#yellEditDrawer" aria-label="Ubah yel-yel"><i class="ti ti-pencil"></i></button> <form action="' . route('yell.destroy', $y->id) . '" method="POST" class="d-inline" data-confirm="Hapus yel-yel tanggal ' . $y->dayOfMonth() . '?" data-confirm-title="Hapus yel-yel" data-confirm-button="Hapus">' . csrf_field() . '<button class="btn btn-sm btn-light-danger" aria-label="Hapus yel-yel"><i class="ti ti-trash"></i></button></form>';
        },
    ])

    <div class="drawer" id="yellEditDrawer" aria-labelledby="yellEditTitle">
        <form id="yellEditForm" class="d-flex flex-column h-100">
            <div class="drawer-head">
                <div>
                    <h5 class="mb-0" id="yellEditTitle">Ubah yel-yel</h5>
                    <small class="text-muted">Perubahan berlaku setiap bulan pada tanggal yang dipilih</small>
                </div>
                <button type="button" class="btn btn-light btn-sm" data-close aria-label="Tutup">
                    <i class="ti ti-x"></i>
                </button>
            </div>

            <div class="drawer-body">
                <input type="hidden" id="yellEditId">
                <div class="mb-3">
                    <label class="form-label" for="yellEditDay">Tanggal setiap bulan</label>
                    <select class="form-select" id="yellEditDay" required>
                        @foreach (range(1, 31) as $day)
                            <option value="{{ $day }}">{{ $day }}</option>
                        @endforeach
                    </select>
                </div>
                @foreach ([1 => 'Butir pertama', 2 => 'Butir kedua', 3 => 'Butir ketiga'] as $number => $label)
                    <div class="mb-3">
                        <label class="form-label" for="yellEditItem{{ $number }}">{{ $label }}</label>
                        <textarea class="form-control" id="yellEditItem{{ $number }}" rows="3" maxlength="255" required></textarea>
                    </div>
                @endforeach
                <div class="alert alert-danger d-none mb-0" role="alert" data-yell-edit-feedback></div>
            </div>

            <div class="drawer-foot">
                <button type="submit" class="btn btn-primary flex-fill"><i class="ti ti-check"></i> Simpan perubahan</button>
                <button type="button" class="btn btn-light" data-close>Batal</button>
            </div>
        </form>
    </div>
@endsection

@push('scripts')
    <script>
        const yellEditForm = document.getElementById('yellEditForm');
        const yellEditFeedback = yellEditForm.querySelector('[data-yell-edit-feedback]');

        document.addEventListener('click', event => {
            const button = event.target.closest('[data-edit-yell]');
            if (!button) return;

            const yell = JSON.parse(button.dataset.editYell);
            document.getElementById('yellEditId').value = yell.id;
            document.getElementById('yellEditDay').value = yell.day;
            document.getElementById('yellEditItem1').value = yell.item_no_1;
            document.getElementById('yellEditItem2').value = yell.item_no_2;
            document.getElementById('yellEditItem3').value = yell.item_no_3;
            yellEditFeedback.classList.add('d-none');
        });

        yellEditForm.addEventListener('submit', async event => {
            event.preventDefault();
            const submitButton = event.submitter;
            window.appSubmit.start(submitButton, 'Menyimpan...');

            try {
                const response = await fetch(`{{ url('/yell') }}/${encodeURIComponent(document.getElementById('yellEditId').value)}`, {
                    method: 'PUT',
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
                    },
                    body: JSON.stringify({
                        day: document.getElementById('yellEditDay').value,
                        item_no_1: document.getElementById('yellEditItem1').value.trim(),
                        item_no_2: document.getElementById('yellEditItem2').value.trim(),
                        item_no_3: document.getElementById('yellEditItem3').value.trim(),
                    }),
                });
                const result = await response.json();
                if (!response.ok || result.status !== 'success') {
                    const validationMessage = result.errors ? Object.values(result.errors).flat()[0] : null;
                    throw new Error(validationMessage || result.message || 'Gagal mengubah yel-yel.');
                }
                window.appToast('success', result.message || 'Yel-yel berhasil diubah.');
                setTimeout(() => window.location.reload(), 500);
            } catch (error) {
                yellEditFeedback.textContent = error.message;
                yellEditFeedback.classList.remove('d-none');
                window.appToast('error', error.message);
                window.appSubmit.stop(submitButton);
            }
        });
    </script>
@endpush
