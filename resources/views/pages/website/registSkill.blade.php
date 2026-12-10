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
        'rowActions' => function ($s) use ($originId) {
            $name = e($s->name);
            return '<button type="button" class="btn btn-sm btn-light-secondary" data-edit-skill="' . $name . '" data-drawer="#skillEditDrawer" aria-label="Ubah skill"><i class="ti ti-pencil"></i></button> <form action="' . route('skill.destroy', $s->name) . '" method="POST" class="d-inline" data-confirm="Hapus semua level skill ' . $name . ' di origin ini?" data-confirm-title="Hapus skill" data-confirm-button="Hapus">' . csrf_field() . method_field('DELETE') . '<input type="hidden" name="origin" value="' . e($originId) . '"><button class="btn btn-sm btn-light-danger" aria-label="Hapus skill"><i class="ti ti-trash"></i></button></form>';
        },
    ])

    <div class="drawer" id="skillEditDrawer" aria-labelledby="skillEditTitle">
        <form id="skillEditForm" class="d-flex flex-column h-100">
            <div class="drawer-head">
                <div>
                    <h5 class="mb-0" id="skillEditTitle">Ubah skill</h5>
                    <small class="text-muted">Nama baru diterapkan pada seluruh level skill</small>
                </div>
                <button type="button" class="btn btn-light btn-sm" data-close aria-label="Tutup">
                    <i class="ti ti-x"></i>
                </button>
            </div>

            <div class="drawer-body">
                <input type="hidden" id="skillEditOldName">
                <div class="mb-3">
                    <label class="form-label" for="skillEditName">Nama skill</label>
                    <input class="form-control" id="skillEditName" maxlength="255" required>
                </div>
                <div class="alert alert-danger d-none mb-0" role="alert" data-skill-edit-feedback></div>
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
        const skillEditForm = document.getElementById('skillEditForm');
        const skillEditFeedback = skillEditForm.querySelector('[data-skill-edit-feedback]');

        document.addEventListener('click', event => {
            const button = event.target.closest('[data-edit-skill]');
            if (!button) return;

            const oldName = button.dataset.editSkill;
            document.getElementById('skillEditOldName').value = oldName;
            document.getElementById('skillEditName').value = oldName;
            skillEditFeedback.classList.add('d-none');
        });

        skillEditForm.addEventListener('submit', async event => {
            event.preventDefault();
            const oldName = document.getElementById('skillEditOldName').value;
            const newName = document.getElementById('skillEditName').value.trim();
            if (!newName || newName === oldName) return;

            const submitButton = event.submitter;
            window.appSubmit.start(submitButton, 'Menyimpan...');

            try {
                const response = await fetch(`{{ url('/skill/edit') }}/${encodeURIComponent(oldName)}/${encodeURIComponent(newName)}?origin={{ urlencode($originId) }}`);
                const result = await response.json();
                if (!response.ok || result.status !== 'success') throw new Error(result.message || 'Gagal mengubah skill.');
                window.appToast('success', result.message || 'Skill berhasil diubah.');
                setTimeout(() => window.location.reload(), 500);
            } catch (error) {
                skillEditFeedback.textContent = error.message;
                skillEditFeedback.classList.remove('d-none');
                window.appToast('error', error.message);
                window.appSubmit.stop(submitButton);
            }
        });
    </script>
@endpush
