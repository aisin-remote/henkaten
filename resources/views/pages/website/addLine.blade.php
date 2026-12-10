@extends('layouts.root.main')

@section('main')
    @php
        $oldPositions = old('positions', [['pos' => 1, 'size' => 50, 'top' => 0, 'left' => 0]]);
    @endphp

    @if ($errors->any())<div class="alert alert-danger"><b>Data belum dapat disimpan.</b><ul class="mb-0 mt-2">@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif

    <div class="toolbar">
        <div class="me-auto"><h1>Master Line</h1><div class="sub">Line, grup, dan jumlah pos</div></div>
        <form class="search" method="GET" action="{{ url()->current() }}"><i class="ti ti-search"></i><input class="form-control form-control-sm" type="search" name="q" value="{{ request('q') }}" placeholder="Cari line..."></form>
        <button class="btn btn-primary" type="button" data-line-drawer><i class="ti ti-plus"></i> Tambah line</button>
    </div>

    <div class="kpis">
        <div class="kpi"><div class="k">Total</div><div class="v">{{ $totalLines }}</div><div class="d">line terdaftar</div></div>
        <div class="kpi"><div class="k">Total pos</div><div class="v text-success">{{ $totalPositions }}</div><div class="d">seluruh line</div></div>
        <div class="kpi"><div class="k">Line group</div><div class="v">{{ $totalLines ? 1 : 0 }}</div><div class="d">origin aktif</div></div>
        <div class="kpi"><div class="k">Peta lengkap</div><div class="v {{ $withCoordinates < $totalLines ? 'text-warning' : '' }}">{{ $withCoordinates }}</div><div class="d">punya koordinat pos</div></div>
    </div>

    <div class="card">
        <div class="table-responsive"><table class="table" id="lineTable">
            <thead><tr><th>No</th><th>Line Group</th><th>Line Name</th><th>Posisi</th><th>Foto</th><th class="text-end">Aksi</th></tr></thead>
            <tbody>
                @forelse ($lines as $index => $line)
                    <tr>
                        <td>{{ $lines->firstItem() + $index }}</td>
                        <td><span class="badge bg-light-info">{{ $line->origin->name ?? '-' }}</span></td>
                        <td><b>{{ $line->name }}</b> @unless ($line->is_active)<span class="badge bg-light-secondary">Nonaktif</span>@endunless</td>
                        <td>{{ $line->position_count }} pos</td>
                        <td><span class="badge {{ $line->photo ? 'bg-light-success' : 'bg-light-warning' }}">{{ $line->photo ? 'Tersedia' : 'Belum ada' }}</span></td>
                        <td class="text-end text-nowrap"><span class="row-act">
                            <button class="btn btn-sm btn-light" type="button" data-bs-toggle="modal" data-bs-target="#lineDetail{{ $line->id }}" title="Detail"><i class="ti ti-eye"></i></button>
                            <button class="btn btn-sm btn-light-secondary" type="button" data-bs-toggle="modal" data-bs-target="#lineEdit{{ $line->id }}" title="Ubah"><i class="ti ti-pencil"></i></button>
                            @php $statusAction = $line->is_active ? 'Nonaktifkan' : 'Aktifkan'; @endphp
                            <form action="{{ route('lines.status', $line->id) }}" method="POST" class="d-inline"
                                data-confirm="{{ $statusAction }} line {{ $line->name }}? Riwayat tetap tersimpan."
                                data-confirm-title="{{ $statusAction }} line" data-confirm-button="{{ $statusAction }}">@csrf @method('PATCH')
                                <input type="hidden" name="is_active" value="{{ (int) !$line->is_active }}">
                                <button class="btn btn-sm btn-light" type="submit" title="{{ $statusAction }}" aria-label="{{ $statusAction }} {{ $line->name }}"><i class="ti {{ $line->is_active ? 'ti-ban' : 'ti-player-play' }}"></i></button>
                            </form>
                            <form action="{{ route('lines.destroy', $line->id) }}" method="POST" class="d-inline"
                                data-confirm="Hapus line {{ $line->name }}? Seluruh konfigurasi posnya ikut terhapus."
                                data-confirm-title="Hapus line" data-confirm-button="Hapus">@csrf @method('DELETE')<button class="btn btn-sm btn-light-danger" type="submit" title="Hapus"><i class="ti ti-trash"></i></button></form>
                        </span></td>
                    </tr>
                @empty
                    <tr><td colspan="6"><div class="empty"><i class="ti ti-layout-grid-remove"></i><p>Belum ada line terdaftar.</p><button class="btn btn-primary" type="button" data-line-drawer><i class="ti ti-plus"></i> Tambah line</button></div></td></tr>
                @endforelse
            </tbody>
        </table></div>
        @if ($lines->hasPages() || $lines->isNotEmpty())
            <div class="card-header gap-3 flex-wrap" style="border-bottom:0;border-top:1px solid var(--c-line)">
                <small class="text-muted me-auto">Menampilkan {{ $lines->firstItem() }}–{{ $lines->lastItem() }} dari {{ $lines->total() }} data</small>
                {{ $lines->onEachSide(1)->links('pagination::bootstrap-5') }}
            </div>
        @endif
    </div>

    <div class="drawer line-drawer {{ $errors->any() ? 'open' : '' }}" id="lineDrawer">
        <form action="{{ route('lines.store') }}" method="POST" enctype="multipart/form-data" class="d-flex flex-column h-100" id="lineForm">@csrf
            <div class="drawer-head"><div><h5 class="mb-0">Tambah line</h5><small class="text-muted">Isi informasi line dan posisi</small></div><button class="btn btn-light btn-sm" type="button" data-line-close aria-label="Tutup"><i class="ti ti-x"></i></button></div>
            <div class="drawer-body">
                <div class="mb-3"><label class="form-label" for="origin_id">Line Group</label><select class="form-select" name="origin_id" id="origin_id" required><option value="">Pilih line group</option>@foreach ($origins as $origin)<option value="{{ $origin->id }}" @selected(old('origin_id') == $origin->id)>{{ $origin->name }}</option>@endforeach</select></div>
                <div class="mb-3"><label class="form-label" for="lineName">Line Name</label><input class="form-control" id="lineName" name="name" value="{{ old('name') }}" required></div>
                <div class="mb-4"><label class="form-label" for="linePhoto">Photo</label><input class="form-control" type="file" id="linePhoto" name="photo" accept=".jpg,.jpeg,.png,.webp" required><small class="text-muted">JPG, PNG, atau WebP. Maksimal 2 MB.</small></div>
                <div class="position-map-editor mb-4" data-position-editor data-list="#newPositions">
                    <div class="position-map-editor-head"><div><strong>Penempatan pos</strong><small>Upload foto, lalu geser marker ke lokasi pos.</small></div><span class="badge bg-light-info">Visual editor</span></div>
                    <div class="position-map-stage">
                        <div class="position-map-placeholder" data-position-placeholder><i class="ti ti-photo-plus"></i><span>Preview peta muncul setelah foto dipilih.</span></div>
                        <div class="position-map-canvas" data-position-canvas hidden><img data-position-image alt="Preview peta area"><div class="position-map-layer" data-position-layer></div></div>
                    </div>
                </div>
                <div class="d-flex align-items-center justify-content-between mb-2"><div><h6 class="mb-0">Position</h6><small class="text-muted">Geser marker atau isi angka untuk presisi.</small></div><button class="btn btn-sm btn-light" type="button" data-add-position="#newPositions"><i class="ti ti-plus"></i> Tambah</button></div>
                <div class="position-list" id="newPositions">
                    @foreach ($oldPositions as $position)
                        @include('pages.website.partials.position-fields', ['position' => (object) $position, 'index' => $loop->index, 'prefix' => 'positions'])
                    @endforeach
                </div>
            </div>
            <div class="drawer-foot"><button class="btn btn-primary flex-fill" type="submit"><i class="ti ti-check"></i> Simpan</button><button class="btn btn-light" type="button" data-line-close>Batal</button></div>
        </form>
    </div>
    <div class="drawer-bd {{ $errors->any() ? 'open' : '' }}" id="lineBackdrop"></div>

    @foreach ($lines as $line)
        @php
            [$detailMapW, $detailMapH] = $line->photo
                ? (@getimagesize(public_path('assets/images/'.$line->photo)) ?: [2617, 1745])
                : [2617, 1745];
        @endphp
        <div class="modal fade" id="lineDetail{{ $line->id }}" tabindex="-1" aria-hidden="true"><div class="modal-dialog modal-lg modal-dialog-centered"><div class="modal-content">
            <div class="modal-header"><div><h5 class="modal-title">{{ $line->name }}</h5><small class="text-muted">{{ $line->origin->name ?? '-' }} · {{ $line->position->count() }} posisi</small></div><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button></div>
            <div class="modal-body">
                @if ($line->photo)
                    <div class="position-map-stage mb-3">
                        <div class="position-map-canvas">
                            <img src="{{ asset('assets/images/'.$line->photo) }}" alt="Peta {{ $line->name }}">
                            <div class="position-map-layer">
                                @foreach ($line->position->whereNotNull('top')->whereNotNull('left') as $position)
                                    @php
                                        $leftPct = $position->left * 10.8 / $detailMapW * 100;
                                        $topPct = $position->top * 10.8 / $detailMapH * 100;
                                    @endphp
                                    <span class="position-map-marker" style="left:{{ $leftPct }}%;top:{{ $topPct }}%" title="Pos {{ $position->pos }}">{{ $position->pos }}</span>
                                @endforeach
                            </div>
                        </div>
                    </div>
                @endif
                <div class="table-responsive"><table class="table"><thead><tr><th>Pos</th><th>Size</th><th>Top</th><th>Left</th></tr></thead><tbody>@forelse ($line->position->sortBy('pos') as $position)<tr><td><b>Pos {{ $position->pos }}</b></td><td>{{ $position->size ?? '-' }}</td><td>{{ $position->top ?? '-' }}</td><td>{{ $position->left ?? '-' }}</td></tr>@empty<tr><td colspan="4"><div class="empty"><p>Belum ada posisi.</p></div></td></tr>@endforelse</tbody></table></div>
            </div>
        </div></div></div>

        <div class="modal fade" id="lineEdit{{ $line->id }}" tabindex="-1" aria-hidden="true"><div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable"><form class="modal-content" action="{{ route('lines.update', $line->id) }}" method="POST" enctype="multipart/form-data">@csrf @method('PUT')
            <div class="modal-header"><div><h5 class="modal-title">Edit Line</h5><small class="text-muted">{{ $line->name }}</small></div><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button></div>
            <div class="modal-body">
                <div class="row g-3 mb-4"><div class="col-md-6"><label class="form-label">Line Group</label><select class="form-select" name="origin_id" required>@foreach ($origins as $origin)<option value="{{ $origin->id }}" @selected($line->origin_id == $origin->id)>{{ $origin->name }}</option>@endforeach</select></div><div class="col-md-6"><label class="form-label">Line Name</label><input class="form-control" name="name" value="{{ $line->name }}" required></div><div class="col-12"><label class="form-label">Ganti photo</label><input class="form-control" type="file" name="photo" accept=".jpg,.jpeg,.png,.webp"></div></div>
                <div class="position-map-editor mb-4" data-position-editor data-list="#editPositions{{ $line->id }}">
                    <div class="position-map-editor-head"><div><strong>Penempatan pos</strong><small>Geser marker langsung di atas peta area.</small></div><span class="badge bg-light-info">{{ $line->position->count() }} pos</span></div>
                    <div class="position-map-stage">
                        <div class="position-map-placeholder" data-position-placeholder @if($line->photo) hidden @endif><i class="ti ti-photo-off"></i><span>Belum ada foto peta area.</span></div>
                        <div class="position-map-canvas" data-position-canvas @if(!$line->photo) hidden @endif>
                            <img data-position-image @if($line->photo) src="{{ asset('assets/images/'.$line->photo) }}" @endif alt="Peta {{ $line->name }}">
                            <div class="position-map-layer" data-position-layer></div>
                        </div>
                    </div>
                </div>
                <div class="d-flex align-items-center justify-content-between mb-2"><div><h6 class="mb-0">Position</h6><small class="text-muted">Koordinat ikut berubah saat marker digeser.</small></div><button class="btn btn-sm btn-light" type="button" data-add-position="#editPositions{{ $line->id }}"><i class="ti ti-plus"></i> Tambah</button></div>
                <div class="position-list" id="editPositions{{ $line->id }}">@foreach ($line->position->sortBy('pos')->values() as $position)@include('pages.website.partials.position-fields', ['position' => $position, 'index' => $loop->index, 'prefix' => 'positions'])@endforeach</div>
            </div>
            <div class="modal-footer"><button class="btn btn-light" type="button" data-bs-dismiss="modal">Batal</button><button class="btn btn-primary" type="submit"><i class="ti ti-check"></i> Simpan</button></div>
        </form></div></div>
    @endforeach
@endsection

@push('scripts')
    <template id="positionTemplate">@include('pages.website.partials.position-fields', ['position' => (object) ['pos' => '', 'size' => 50, 'top' => 0, 'left' => 0], 'index' => '__INDEX__', 'prefix' => 'positions'])</template>
    <script>
        (function() {
            const coordinateScale = 10.8;
            const drawer = document.getElementById('lineDrawer');
            const backdrop = document.getElementById('lineBackdrop');
            const clamp = (value, min, max) => Math.min(Math.max(value, min), max);
            const open = () => {
                drawer.classList.add('open');
                backdrop.classList.add('open');
                renderEditor(drawer.querySelector('[data-position-editor]'));
            };
            const close = () => {
                drawer.classList.remove('open');
                backdrop.classList.remove('open');
            };

            function editorFor(list) {
                if (!list) return null;
                return [...document.querySelectorAll('[data-position-editor]')]
                    .find(editor => editor.dataset.list === '#' + list.id) || null;
            }

            function rowValue(row, field, fallback = 0) {
                const value = Number(row.querySelector(`[data-field="${field}"]`)?.value);
                return Number.isFinite(value) ? value : fallback;
            }

            function placeMarker(marker, row, image) {
                if (!image.naturalWidth || !image.naturalHeight) return;
                const left = rowValue(row, 'left');
                const top = rowValue(row, 'top');
                marker.textContent = row.querySelector('[data-pos]').value;
                marker.style.left = (left * coordinateScale / image.naturalWidth * 100) + '%';
                marker.style.top = (top * coordinateScale / image.naturalHeight * 100) + '%';
            }

            function selectPosition(editor, row) {
                editor.querySelectorAll('.position-map-marker').forEach(marker => marker.classList.remove('is-active'));
                document.querySelectorAll(editor.dataset.list + ' [data-position-row]').forEach(item => item.classList.remove('is-selected'));
                row.classList.add('is-selected');
                editor.querySelector(`[data-position-index="${row.dataset.positionIndex}"]`)?.classList.add('is-active');
            }

            function makeMarker(editor, row, image, canvas) {
                const marker = document.createElement('button');
                marker.type = 'button';
                marker.className = 'position-map-marker';
                marker.dataset.positionIndex = row.dataset.positionIndex;
                marker.setAttribute('aria-label', 'Geser pos ' + row.querySelector('[data-pos]').value);
                placeMarker(marker, row, image);
                marker.addEventListener('click', () => selectPosition(editor, row));
                marker.addEventListener('pointerdown', function(event) {
                    event.preventDefault();
                    selectPosition(editor, row);
                    marker.setPointerCapture(event.pointerId);

                    const move = function(pointer) {
                        const rect = canvas.getBoundingClientRect();
                        const markerWidth = marker.offsetWidth;
                        const markerHeight = marker.offsetHeight;
                        const leftPx = clamp(pointer.clientX - rect.left - markerWidth / 2, 0, Math.max(0, rect.width - markerWidth));
                        const topPx = clamp(pointer.clientY - rect.top - markerHeight / 2, 0, Math.max(0, rect.height - markerHeight));
                        row.querySelector('[data-field="left"]').value = Math.round(leftPx / rect.width * image.naturalWidth / coordinateScale);
                        row.querySelector('[data-field="top"]').value = Math.round(topPx / rect.height * image.naturalHeight / coordinateScale);
                        placeMarker(marker, row, image);
                    };

                    const stop = function(pointer) {
                        marker.releasePointerCapture(pointer.pointerId);
                        marker.removeEventListener('pointermove', move);
                        marker.removeEventListener('pointerup', stop);
                        marker.removeEventListener('pointercancel', stop);
                    };

                    marker.addEventListener('pointermove', move);
                    marker.addEventListener('pointerup', stop);
                    marker.addEventListener('pointercancel', stop);
                });
                return marker;
            }

            function renderEditor(editor) {
                if (!editor) return;
                const list = document.querySelector(editor.dataset.list);
                const image = editor.querySelector('[data-position-image]');
                const canvas = editor.querySelector('[data-position-canvas]');
                const layer = editor.querySelector('[data-position-layer]');
                const placeholder = editor.querySelector('[data-position-placeholder]');
                const ready = image.complete && image.naturalWidth > 0;
                canvas.hidden = !ready;
                placeholder.hidden = ready;
                if (!ready || !list) return;

                layer.replaceChildren();
                list.querySelectorAll('[data-position-row]').forEach((row, index) => {
                    row.dataset.positionIndex = index;
                    layer.append(makeMarker(editor, row, image, canvas));
                });

                const selected = list.querySelector('[data-position-row].is-selected');
                if (selected) {
                    layer.querySelector(`[data-position-index="${selected.dataset.positionIndex}"]`)?.classList.add('is-active');
                }
            }

            function reindex(list) {
                const rows = [...list.querySelectorAll('.position-item')];
                let next = rows.reduce((max, row) => row.querySelector('[data-field="id"]').value
                    ? Math.max(max, Number(row.querySelector('[data-pos]').value) || 0) : max, 0);
                rows.forEach((row, index) => {
                    row.dataset.positionIndex = index;
                    if (!row.querySelector('[data-field="id"]').value) row.querySelector('[data-pos]').value = ++next;
                    row.querySelectorAll('[data-field]').forEach(input => input.name = 'positions[' + index + '][' + input.dataset.field + ']');
                });
                renderEditor(editorFor(list));
            }

            function addPosition(list) {
                if (!list) return;
                const index = list.querySelectorAll('.position-item').length;
                const holder = document.createElement('div');
                holder.innerHTML = document.getElementById('positionTemplate').innerHTML.replaceAll('__INDEX__', index);
                list.append(holder.firstElementChild);
                reindex(list);
            }

            document.addEventListener('click', function(e) {
                if(e.target.closest('[data-line-drawer]')) open();
                if(e.target.closest('[data-line-close]') || e.target===backdrop) close();
                const add=e.target.closest('[data-add-position]'); if(add) addPosition(document.querySelector(add.dataset.addPosition));
                const remove=e.target.closest('[data-remove-position]'); if(remove){ const list=remove.closest('.position-list'); if(list.querySelectorAll('.position-item').length>1){remove.closest('.position-item').remove(); reindex(list);} }
            });
            document.addEventListener('input', function(e) {
                const list = e.target.closest('.position-list');
                if (list) renderEditor(editorFor(list));
            });
            document.addEventListener('focusin', function(e) {
                const row = e.target.closest('[data-position-row]');
                if (!row) return;
                const editor = editorFor(row.closest('.position-list'));
                if (editor) selectPosition(editor, row);
            });
            document.addEventListener('change', function(e) {
                if (!e.target.matches('input[type="file"][name="photo"]') || !e.target.files[0]) return;
                const editor = e.target.closest('form')?.querySelector('[data-position-editor]');
                if (!editor) return;
                const image = editor.querySelector('[data-position-image]');
                image.onload = () => renderEditor(editor);
                image.src = URL.createObjectURL(e.target.files[0]);
            });
            document.addEventListener('shown.bs.modal', function(e) {
                renderEditor(e.target.querySelector('[data-position-editor]'));
            });
            document.addEventListener('keydown', e => { if(e.key === 'Escape') close(); });
            document.querySelectorAll('.position-list').forEach(reindex);
            document.querySelectorAll('[data-position-image]').forEach(image => {
                const editor = image.closest('[data-position-editor]');
                image.addEventListener('load', () => renderEditor(editor));
                if (image.complete) renderEditor(editor);
            });
            const savedOrigin=localStorage.getItem('origin_id'); if(savedOrigin && !document.getElementById('origin_id').value) document.getElementById('origin_id').value=savedOrigin;
        })();
    </script>
@endpush
