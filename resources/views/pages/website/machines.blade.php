@extends('layouts.root.main')

@section('main')
    <div class="toolbar">
        <div class="me-auto"><h1>Master Mesin</h1><div class="sub">{{ $origin->name }} · Mesin dan aset per line</div></div>
        <form class="search" method="GET"><i class="ti ti-search"></i><input type="search" class="form-control form-control-sm" name="q" value="{{ request('q') }}" aria-label="Cari kode atau nama mesin" placeholder="Cari kode atau nama mesin..."></form>
        @if ($canManageMachines)
            <button class="btn btn-primary" type="button" data-bs-toggle="modal" data-bs-target="#machineMasterModal"><i class="ti ti-plus"></i> Tambah mesin</button>
        @endif
    </div>
    <div class="kpis">
        <div class="kpi"><div class="k">Total mesin</div><div class="v">{{ $machineTotal }}</div><div class="d">terdaftar di {{ $origin->name }}</div></div>
        <div class="kpi"><div class="k">Aktif</div><div class="v text-success">{{ $machineActive }}</div><div class="d">tersedia untuk input baru</div></div>
    </div>
    <div class="card">
        <div class="table-responsive">
            <table class="table origin-table">
                <thead><tr><th>Mesin</th><th>Line</th><th>Posisi</th><th>Status</th><th class="text-end">Aksi</th></tr></thead>
                <tbody>
                    @forelse ($machines as $machine)
                        @php
                            $placement = $machine->mapPosition;
                            $placementValid = $placement && in_array($placement->target_key, array_column($machineMapLayouts[$machine->line_id]['objects'] ?? [], 'key'), true);
                            $payload = $machine->only(['id', 'code', 'name', 'line_id', 'position', 'is_active']) + [
                                'map_object_id' => $placement?->object_id, 'map_key' => $placement?->target_key,
                            ];
                        @endphp
                        <tr>
                            <th scope="row"><b>{{ $machine->code }}</b><small class="d-block text-muted fw-normal mt-1">{{ $machine->name }}</small></th>
                            <td>{{ $machine->line?->name ?? '—' }}</td><td>{{ $machine->position ?: '—' }}@if ($placement)<small class="d-block text-muted">{{ $placementValid ? 'Map · Objek '.($placement->object_id + 1) : 'Map perlu ditautkan ulang' }}</small>@endif</td>
                            <td><span class="badge {{ $machine->is_active ? 'bg-light-success' : 'bg-light-secondary' }}">{{ $machine->is_active ? 'Aktif' : 'Nonaktif' }}</span></td>
                            <td class="text-end text-nowrap">
                                <a class="btn btn-sm btn-light" href="{{ route('machines.history', $machine) }}">Riwayat</a>
                                @if ($canManageMachines)
                                    <button type="button" class="btn btn-sm btn-light" data-bs-toggle="modal" data-bs-target="#machineMasterModal" data-machine="{{ json_encode($payload) }}" data-action="{{ route('machines.update', $machine) }}">Ubah</button>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="5"><div class="empty"><i class="ti ti-settings"></i><p>Belum ada mesin yang sesuai. Input Henkaten tetap bisa dilakukan tanpa memilih mesin.</p></div></td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if ($machines->hasPages())<div class="card-body">{{ $machines->links('pagination::bootstrap-5') }}</div>@endif
    </div>
    @if ($canManageMachines)
        <div class="modal fade" id="machineMasterModal" tabindex="-1" aria-labelledby="machineMasterTitle" aria-hidden="true">
            <div class="modal-dialog modal-lg modal-dialog-centered">
                <form class="modal-content" method="POST" id="machineMasterForm" action="{{ route('machines.store') }}">
                    @csrf
                    <input type="hidden" name="_method" id="machineMasterMethod" value="POST">
                    <input type="hidden" name="origin_id" value="{{ $originId }}">
                    <input type="hidden" name="machine_record_id" id="machineMasterId">
                    <div class="modal-header"><h2 class="modal-title" id="machineMasterTitle">Tambah mesin</h2><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button></div>
                    <div class="modal-body">
                        @if ($errors->any())<div class="alert alert-danger"><ul class="mb-0">@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
                        <div class="mb-3"><label class="form-label" for="machineCode">Kode mesin / aset</label><input class="form-control" name="code" id="machineCode" maxlength="100" required></div>
                        <div class="mb-3"><label class="form-label" for="machineName">Nama mesin</label><input class="form-control" name="name" id="machineName" maxlength="255" required></div>
                        <div class="mb-3"><label class="form-label" for="machineLine">Line</label><select class="form-select" name="line_id" id="machineLine" required><option value="">Pilih line</option>@foreach ($lines as $line)<option value="{{ $line->id }}">{{ $line->name }}</option>@endforeach</select></div>
                        <div class="mb-3"><label class="form-label" for="machinePosition">Posisi <span class="text-muted small">opsional</span></label><input class="form-control" name="position" id="machinePosition" maxlength="100" placeholder="Contoh: Pos 2"></div>
                        <div class="mb-3 machine-map-picker" id="machineMapPicker">
                            <label class="form-label" for="machineMapObject">Objek pada map <span class="text-muted small">opsional</span></label>
                            <select class="form-select" id="machineMapObject" name="map_object_id"><option value="">Tanpa tautan map</option></select>
                            <input type="hidden" name="map_key" id="machineMapKey">
                            <p class="text-muted small mt-2 mb-2" id="machineMapHelp">Pilih line terlebih dahulu.</p>
                            <details id="machineMapPreview" hidden>
                                <summary>Pilih objek langsung pada denah</summary>
                                <div class="machine-map-picker-canvas mt-2" id="machineMapCanvas" hidden>
                                    <img id="machineMapImage" alt="Denah untuk memilih objek mesin">
                                    <svg id="machineMapObjects" viewBox="0 0 1000 1000" preserveAspectRatio="none" aria-label="Pilih objek mesin pada denah"></svg>
                                </div>
                            </details>
                        </div>
                        <input type="hidden" name="is_active" value="0">
                        <div class="form-check form-switch"><input class="form-check-input" type="checkbox" role="switch" name="is_active" value="1" id="machineActive" checked><label class="form-check-label" for="machineActive">Aktif untuk input Henkaten baru</label></div>
                        <small class="text-muted d-block mt-2">Riwayat kejadian tetap tersimpan saat mesin dipindahkan atau dinonaktifkan.</small>
                    </div>
                    <div class="modal-footer"><button type="button" class="btn btn-light" data-bs-dismiss="modal">Batal</button><button type="submit" class="btn btn-primary">Simpan</button></div>
                </form>
            </div>
        </div>
    @endif
@endsection

@push('scripts')
    @if ($canManageMachines)
        <script id="machineMapLayouts" type="application/json">@json($machineMapLayouts ?? [])</script>
        <script src="{{ asset('js/machine-map-picker.js') }}?v={{ filemtime(public_path('js/machine-map-picker.js')) }}"></script>
        <script>
            (() => {
                const modal = document.getElementById('machineMasterModal');
                const retry = @json($errors->any() ? old() : null);
                modal.addEventListener('show.bs.modal', event => {
                    const trigger = event.relatedTarget;
                    const row = trigger?.dataset.machine ? JSON.parse(trigger.dataset.machine) : {};
                    const values = !trigger && retry ? {...retry, id: retry.machine_record_id} : row;
                    document.getElementById('machineMasterTitle').textContent = values.id ? 'Ubah mesin' : 'Tambah mesin';
                    document.getElementById('machineMasterForm').action = values.id ? (trigger?.dataset.action || @json(url('/machines')).replace(/\/$/, '') + '/' + encodeURIComponent(values.id)) : @json(route('machines.store'));
                    document.getElementById('machineMasterMethod').value = values.id ? 'PATCH' : 'POST';
                    document.getElementById('machineMasterId').value = values.id || '';
                    for (const [key, id] of Object.entries({code:'machineCode',name:'machineName',position:'machinePosition',line_id:'machineLine'})) {
                        const field = document.getElementById(id);
                        field.value = typeof values[key] === 'string' ? values[key] : '';
                        if (field.tagName === 'SELECT') $(field).trigger('change.select2');
                    }
                    document.getElementById('machineActive').checked = values.is_active === undefined || values.is_active === true || String(values.is_active) === '1';
                    window.machineMapPicker.reset(values);
                });
                modal.addEventListener('shown.bs.modal', () => document.getElementById('machineCode').focus());
                if (retry) bootstrap.Modal.getOrCreateInstance(modal).show();
            })();
        </script>
    @endif
@endpush
