@extends('layouts.root.main')

@section('main')
    <div class="toolbar">
        <div class="me-auto">
            <h1>Master Origin</h1>
            <div class="sub">Kelola plant dan line group</div>
        </div>
        <button type="button" class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#originCreateModal">
            <i class="ti ti-plus" aria-hidden="true"></i> Tambah origin
        </button>
    </div>

    <div class="card">
        <div class="table-responsive">
            <table class="table origin-table">
                <thead>
                    <tr>
                        <th scope="col">Origin</th>
                        <th scope="col" class="origin-count d-none d-sm-table-cell">Line</th>
                        <th scope="col" class="origin-count d-none d-sm-table-cell">Karyawan</th>
                        <th scope="col" class="origin-status">Status</th>
                        <th scope="col" class="origin-action">Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($origins as $origin)
                        <tr>
                            <th scope="row" class="text-break">{{ $origin->name }}</th>
                            <td class="origin-count d-none d-sm-table-cell">{{ $origin->line_count }}</td>
                            <td class="origin-count d-none d-sm-table-cell">{{ $origin->employee_count }}</td>
                            <td class="origin-status"><span class="badge {{ $origin->is_active ? 'bg-light-success' : 'bg-light-secondary' }}">
                                {{ $origin->is_active ? 'Aktif' : 'Nonaktif' }}
                            </span></td>
                            <td class="origin-action text-nowrap">
                                <form class="d-inline" method="POST" action="{{ route('origins.status', $origin) }}"
                                    @if ($origin->is_active)
                                        data-confirm="Nonaktifkan origin {{ $origin->name }}? Origin ini akan disembunyikan dari pilihan operasional."
                                        data-confirm-title="Nonaktifkan origin" data-confirm-button="Nonaktifkan"
                                    @endif>
                                    @csrf
                                    @method('PATCH')
                                    <input type="hidden" name="is_active" value="{{ $origin->is_active ? '0' : '1' }}">
                                    <button type="submit" class="btn btn-sm btn-light"
                                        aria-label="{{ $origin->is_active ? 'Nonaktifkan' : 'Aktifkan kembali' }} origin {{ $origin->name }}">
                                        {{ $origin->is_active ? 'Nonaktifkan' : 'Aktifkan kembali' }}
                                    </button>
                                </form>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="5"><div class="empty"><p>Belum ada origin terdaftar.</p></div></td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <div class="modal fade" id="originCreateModal" tabindex="-1" aria-labelledby="originCreateTitle" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <form class="modal-content" method="POST" action="{{ route('origins.store') }}">
                @csrf
                <div class="modal-header">
                    <h2 class="modal-title" id="originCreateTitle">Tambah origin</h2>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
                </div>
                <div class="modal-body">
                    <label for="originName" class="form-label">Nama origin</label>
                    <input type="text" class="form-control @error('name', 'originCreation') is-invalid @enderror"
                        id="originName" name="name" value="{{ old('name') }}" maxlength="100" required
                        @error('name', 'originCreation') aria-invalid="true" aria-describedby="originNameError" @enderror>
                    @error('name', 'originCreation')
                        <div class="invalid-feedback" id="originNameError">{{ $message }}</div>
                    @enderror
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-light" data-bs-dismiss="modal">Batal</button>
                    <button type="submit" class="btn btn-primary">Simpan</button>
                </div>
            </form>
        </div>
    </div>
@endsection

@push('scripts')
    <script>
        (() => {
            const modal = document.getElementById('originCreateModal');
            const name = document.getElementById('originName');
            modal.addEventListener('shown.bs.modal', () => name.focus());
            if (name.getAttribute('aria-invalid') === 'true') {
                bootstrap.Modal.getOrCreateInstance(modal).show();
            }
        })();
    </script>
@endpush
