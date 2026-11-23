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
                            <th scope="row" class="text-break">{{ $origin->name }}
                                <small class="d-block text-muted fw-normal mt-1">{{ !empty($whatsappGroups[$origin->id]) ? 'WA: grup diatur' : 'WA: nonaktif' }}</small>
                            </th>
                            <td class="origin-count d-none d-sm-table-cell">{{ $origin->line_count }}</td>
                            <td class="origin-count d-none d-sm-table-cell">{{ $origin->employee_count }}</td>
                            <td class="origin-status"><span class="badge {{ $origin->is_active ? 'bg-light-success' : 'bg-light-secondary' }}">
                                {{ $origin->is_active ? 'Aktif' : 'Nonaktif' }}
                            </span></td>
                            <td class="origin-action text-nowrap">
                                <div class="d-flex flex-column flex-sm-row gap-2 align-items-end justify-content-end">
                                <button type="button" class="btn btn-sm btn-light" data-bs-toggle="modal" data-bs-target="#originWhatsAppModal"
                                    data-wa-origin="{{ $origin->id }}" data-wa-name="{{ $origin->name }}"
                                    data-wa-group="{{ $whatsappGroups[$origin->id] ?? '' }}" data-wa-action="{{ route('origins.whatsapp', $origin) }}"
                                    aria-label="Atur WhatsApp origin {{ $origin->name }}"><i class="ti ti-brand-whatsapp" aria-hidden="true"></i> Atur WA</button>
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
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="5"><div class="empty"><p>Belum ada origin terdaftar.</p></div></td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <div class="modal fade" id="originWhatsAppModal" tabindex="-1" aria-labelledby="originWhatsAppTitle" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <form class="modal-content" method="POST" id="originWhatsAppForm">
                @csrf
                @method('PUT')
                <input type="hidden" name="whatsapp_origin_id" id="whatsappOriginId">
                <div class="modal-header">
                    <div><h2 class="modal-title" id="originWhatsAppTitle">Pengaturan WhatsApp</h2><p class="text-muted mb-0" id="whatsappOriginName"></p></div>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
                </div>
                <div class="modal-body">
                    <label for="whatsappGroupId" class="form-label">ID grup WhatsApp</label>
                    <input type="text" class="form-control" id="whatsappGroupId" name="whatsapp_group_id" maxlength="100"
                        placeholder="Contoh: 120363000000000001" aria-describedby="whatsappGroupHelp whatsappGroupError">
                    <div class="invalid-feedback" id="whatsappGroupError">{{ $errors->originWhatsApp->first('whatsapp_group_id') }}</div>
                    <small class="d-block text-muted mt-2" id="whatsappGroupHelp">Boleh diisi dengan atau tanpa @g.us. Berlaku untuk notifikasi Henkaten baru dan ringkasan harian origin ini.</small>
                    <p class="text-muted small mb-0 mt-3">Kosongkan lalu simpan untuk menghentikan notifikasi WA baru dari origin ini.</p>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-light" data-bs-dismiss="modal">Batal</button>
                    <button type="submit" class="btn btn-primary">Simpan</button>
                </div>
            </form>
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
            const waModal = document.getElementById('originWhatsAppModal');
            const waInput = document.getElementById('whatsappGroupId');
            const failedOrigin = @json($errors->originWhatsApp->any() ? old('whatsapp_origin_id') : null);
            const failedValue = @json(is_string(old('whatsapp_group_id')) ? old('whatsapp_group_id') : '');
            waModal.addEventListener('show.bs.modal', event => {
                const trigger = event.relatedTarget || Array.from(document.querySelectorAll('[data-wa-origin]')).find(button => button.dataset.waOrigin === failedOrigin);
                if (!trigger) return;
                document.getElementById('originWhatsAppForm').action = trigger.dataset.waAction;
                document.getElementById('whatsappOriginId').value = trigger.dataset.waOrigin;
                document.getElementById('whatsappOriginName').textContent = trigger.dataset.waName;
                const invalid = trigger.dataset.waOrigin === failedOrigin;
                waInput.value = invalid ? failedValue : trigger.dataset.waGroup;
                waInput.classList.toggle('is-invalid', invalid);
                waInput.setAttribute('aria-invalid', String(invalid));
            });
            waModal.addEventListener('shown.bs.modal', () => waInput.focus());
            if (failedOrigin) bootstrap.Modal.getOrCreateInstance(waModal).show();
        })();
    </script>
@endpush
