@extends('layouts.root.main')

@section('main')
    <div class="col-12 col-lg-12">
        @if (session()->has('success'))
            <div class="alert alert-success alert-dismissible bg-success text-white border-0 fade show" role="alert">
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="alert" aria-label="Close"></button>
                <strong>Success - </strong> {{ session('success') }}
            </div>
        @endif

        @if (session()->has('error'))
            <div class="alert alert-danger alert-dismissible bg-danger text-white border-0 fade show" role="alert">
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="alert" aria-label="Close"></button>
                <strong>Error - </strong> {{ session('error') }}
            </div>
        @endif

        @if ($errors->any())
            <div class="alert alert-danger alert-dismissible bg-danger text-white border-0 fade show" role="alert">
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="alert"
                    aria-label="Close"></button>
                <strong>Error - </strong>
                <ul class="mb-0 mt-2">
                    @foreach ($errors->all() as $error)
                        <li>{!! $error !!}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        @php
            $oldPositions = old('positions', [['pos' => '1', 'size' => '', 'top' => '', 'left' => '']]);
        @endphp

        <div class="card shadow" id="addLineCard" style="{{ $errors->any() ? '' : 'display: none' }}">
            <div class="border-bottom title-part-padding">
                <h3 class="card-title mb-0">Add New Line</h3>
            </div>

            <div class="card-body">
                <form action="{{ route('lines.store') }}" method="POST" enctype="multipart/form-data" class="mt-4"
                    id="lineForm">
                    @csrf

                    <div class="row">
                        <div class="col-md-4 mb-3">
                            <label class="mb-1">Line Group</label>
                            <select name="origin_id" id="origin_id" class="form-control" required>
                                <option value="">-- Select Line Group --</option>
                                @foreach ($origins as $origin)
                                    <option value="{{ $origin->id }}"
                                        {{ old('origin_id') == $origin->id ? 'selected' : '' }}>
                                        {{ $origin->name }}
                                    </option>
                                @endforeach
                            </select>
                        </div>

                        <div class="col-md-4 mb-3">
                            <label class="mb-1">Line Name</label>
                            <input type="text" class="form-control" name="name" placeholder="Input line name"
                                value="{{ old('name') }}" required>
                        </div>

                        <div class="col-md-4 mb-3">
                            <label class="mb-1">Photo</label>
                            <input type="file" class="form-control" name="photo" accept=".jpg,.jpeg,.png,.webp"
                                required>
                            <small class="text-muted">Format: jpg, jpeg, png, webp. Maksimal 2 MB.</small>
                        </div>
                    </div>

                    <hr>

                    <div class="d-flex justify-content-between align-items-center mb-3">
                        <h4 class="mb-0">Position</h4>
                        <button type="button" class="btn btn-info" id="addPosition">
                            <i class="ti ti-plus"></i> Add Position
                        </button>
                    </div>

                    <div id="positionWrapper">
                        @foreach ($oldPositions as $index => $position)
                            <div class="position-item border rounded p-3 mb-3">
                                <div class="row">
                                    <div class="col-md-3 mb-3">
                                        <label class="mb-1">Pos</label>
                                        <input type="text" class="form-control position-input position-name"
                                            data-field="pos" name="positions[{{ $index }}][pos]"
                                            value="{{ $position['pos'] ?? $index + 1 }}" readonly required>
                                    </div>

                                    <div class="col-md-3 mb-3">
                                        <label class="mb-1">Size</label>
                                        <input type="number" class="form-control position-input" data-field="size"
                                            name="positions[{{ $index }}][size]" placeholder="Contoh: 50"
                                            value="{{ $position['size'] ?? '' }}" min="1" required>
                                    </div>

                                    <div class="col-md-3 mb-3">
                                        <label class="mb-1">Top (Optional)</label>
                                        <input type="number" class="form-control position-input" data-field="top"
                                            name="positions[{{ $index }}][top]" placeholder="Contoh: 100"
                                            value="{{ $position['top'] ?? '' }}" min="0">
                                    </div>

                                    <div class="col-md-3 mb-3">
                                        <label class="mb-1">Left (Optional)</label>
                                        <input type="number" class="form-control position-input" data-field="left"
                                            name="positions[{{ $index }}][left]" placeholder="Contoh: 150"
                                            value="{{ $position['left'] ?? '' }}" min="0">
                                    </div>
                                </div>

                                <div class="text-end">
                                    <button type="button" class="btn btn-danger removePosition">
                                        <i class="ti ti-trash"></i> Remove
                                    </button>
                                </div>
                            </div>
                        @endforeach
                    </div>

                    <div class="mb-3">
                        <button
                            class="btn rounded-pill px-4 btn-success text-light font-weight-medium waves-effect waves-light"
                            type="submit">
                            <i class="ti ti-send fs-5"></i>
                            Submit
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <div class="row">
        <div class="card shadow">
            <div class="card-header" style="background-color: white !important">
                <div class="row">
                    <div class="col-10">
                        <h4 class="fw-4">Registered Line</h4>
                    </div>
                    <div class="col-2 text-end">
                        <button class="btn btn-primary px-4 py-2" id="toggleAddLine">
                            <span class="rounded-3 pe-2" id="icon">
                                <i class="ti ti-plus"></i>
                            </span>
                            <span class="d-none d-sm-inline-block">Add Line</span>
                        </button>
                    </div>
                </div>
            </div>

            <div class="card-body p-3">
                <table class="table text-nowrap align-middle mb-0" id="masterLine" style="width:100%">
                    <thead>
                        <tr>
                            <th>No</th>
                            <th>Line Group</th>
                            <th>Line Name</th>
                            <th class="text-center">Detail</th>
                            <th class="text-center">Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($lines as $key => $line)
                            <tr>
                                <td>{{ $key + 1 }}</td>
                                <td>{{ $line->origin->name ?? '-' }}</td>
                                <td>{{ $line->name }}</td>
                                <td class="text-center">
                                    <button class="btn btn-info btn-sm" data-bs-toggle="modal"
                                        data-bs-target="#lineDetailModal{{ $line->id }}">
                                        <i class="ti ti-eye"></i> Detail
                                    </button>
                                </td>
                                <td class="text-center">
                                    <button class="btn btn-warning btn-sm" data-bs-toggle="modal"
                                        data-bs-target="#editLineModal{{ $line->id }}">
                                        <i class="ti ti-edit"></i> Edit
                                    </button>

                                    <form action="{{ route('lines.destroy', $line->id) }}" method="POST"
                                        class="d-inline" onsubmit="return confirm('Yakin ingin menghapus line ini?')">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="btn btn-danger btn-sm">
                                            <i class="ti ti-trash"></i> Delete
                                        </button>
                                    </form>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    @foreach ($lines as $line)
        <div class="modal fade" id="lineDetailModal{{ $line->id }}" tabindex="-1" aria-hidden="true">
            <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable">
                <div class="modal-content border-0 shadow-lg" style="border-radius: 18px; overflow: hidden;">
                    <div class="modal-header border-0">
                        <div>
                            <h4 class="modal-title mb-1 fw-bold">Detail Line</h4>
                            <div style="font-size: 14px; opacity: 0.9;">
                                {{ $line->origin->name ?? '-' }} • {{ $line->name }}
                            </div>
                        </div>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>

                    <div class="modal-body" style="background-color: #f8f9fa; padding: 24px;">
                        <div class="row g-4">
                            <div class="col-lg-4">
                                <div class="card border-0 shadow-sm h-100" style="border-radius: 16px;">
                                    <div class="card-body">
                                        <h5 class="fw-bold mb-3">Photo</h5>
                                        <div class="text-center">
                                            @if ($line->photo)
                                                <img src="{{ asset('assets/images/' . $line->photo) }}"
                                                    alt="{{ $line->name }}" class="img-fluid rounded"
                                                    style="max-height: 260px; width: 100%; object-fit: cover; border: 1px solid #e9ecef;">
                                            @else
                                                <div class="d-flex align-items-center justify-content-center rounded"
                                                    style="height: 260px; background: #f1f3f5; border: 1px dashed #ced4da;">
                                                    <span class="text-muted">No photo available</span>
                                                </div>
                                            @endif
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <div class="col-lg-8">
                                <div class="card border-0 shadow-sm mb-4" style="border-radius: 16px;">
                                    <div class="card-body">
                                        <h5 class="fw-bold mb-3">Line Information</h5>

                                        <div class="row g-3">
                                            <div class="col-md-6">
                                                <div class="p-3 rounded" style="background-color: #f8f9fa;">
                                                    <div class="text-muted small mb-1">Line Group</div>
                                                    <div class="fw-semibold">{{ $line->origin->name ?? '-' }}</div>
                                                </div>
                                            </div>

                                            <div class="col-md-6">
                                                <div class="p-3 rounded" style="background-color: #f8f9fa;">
                                                    <div class="text-muted small mb-1">Line Name</div>
                                                    <div class="fw-semibold">{{ $line->name }}</div>
                                                </div>
                                            </div>

                                            <div class="col-md-6">
                                                <div class="p-3 rounded" style="background-color: #f8f9fa;">
                                                    <div class="text-muted small mb-1">Total Employee</div>
                                                    <div class="fw-semibold">{{ $line->total_emp ?? 0 }}</div>
                                                </div>
                                            </div>

                                            <div class="col-md-6">
                                                <div class="p-3 rounded" style="background-color: #f8f9fa;">
                                                    <div class="text-muted small mb-2">Total Position</div>
                                                    <div class="fw-semibold">{{ $line->position->count() }}</div>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                </div>

                                <div class="card border-0 shadow-sm" style="border-radius: 16px;">
                                    <div class="card-body">
                                        <h5 class="fw-bold mb-3">Current Status</h5>

                                        <div class="row g-3">
                                            <div class="col-md-3 col-6">
                                                <div class="p-3 rounded text-center" style="background-color: #f8f9fa;">
                                                    <div class="small text-muted mb-2">Man</div>
                                                    <span class="badge rounded-pill px-3 py-2 bg-success">
                                                        {{ ucfirst($line->status_man) }}
                                                    </span>
                                                </div>
                                            </div>

                                            <div class="col-md-3 col-6">
                                                <div class="p-3 rounded text-center" style="background-color: #f8f9fa;">
                                                    <div class="small text-muted mb-2">Method</div>
                                                    <span class="badge rounded-pill px-3 py-2 bg-success">
                                                        {{ ucfirst($line->status_method) }}
                                                    </span>
                                                </div>
                                            </div>

                                            <div class="col-md-3 col-6">
                                                <div class="p-3 rounded text-center" style="background-color: #f8f9fa;">
                                                    <div class="small text-muted mb-2">Machine</div>
                                                    <span class="badge rounded-pill px-3 py-2 bg-success">
                                                        {{ ucfirst($line->status_machine) }}
                                                    </span>
                                                </div>
                                            </div>

                                            <div class="col-md-3 col-6">
                                                <div class="p-3 rounded text-center" style="background-color: #f8f9fa;">
                                                    <div class="small text-muted mb-2">Material</div>
                                                    <span class="badge rounded-pill px-3 py-2 bg-success">
                                                        {{ ucfirst($line->status_material) }}
                                                    </span>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <div class="col-12">
                                <div class="card border-0 shadow-sm" style="border-radius: 16px;">
                                    <div class="card-body">
                                        <div class="d-flex justify-content-between align-items-center mb-3">
                                            <h5 class="fw-bold mb-0">Position List</h5>
                                            <span class="badge bg-primary rounded-pill px-3 py-2">
                                                {{ $line->position->count() }} Position
                                            </span>
                                        </div>

                                        <div class="table-responsive">
                                            <table class="table align-middle mb-0">
                                                <thead style="background-color: #f8f9fa;">
                                                    <tr>
                                                        <th width="60">No</th>
                                                        <th>Position</th>
                                                        <th width="120">Size</th>
                                                        <th width="120">Top</th>
                                                        <th width="120">Left</th>
                                                    </tr>
                                                </thead>
                                                <tbody>
                                                    @forelse ($line->position as $pKey => $position)
                                                        <tr>
                                                            <td>{{ $pKey + 1 }}</td>
                                                            <td>
                                                                <div class="fw-semibold">{{ $position->pos }}</div>
                                                            </td>
                                                            <td><span
                                                                    class="badge bg-light text-dark border">{{ $position->size }}</span>
                                                            </td>
                                                            <td>{{ $position->top ?? '-' }}</td>
                                                            <td>{{ $position->left ?? '-' }}</td>
                                                        </tr>
                                                    @empty
                                                        <tr>
                                                            <td colspan="5" class="text-center text-muted py-4">
                                                                No position data
                                                            </td>
                                                        </tr>
                                                    @endforelse
                                                </tbody>
                                            </table>
                                        </div>
                                    </div>
                                </div>
                            </div>

                        </div>
                    </div>

                    <div class="modal-footer border-0 bg-white px-4 pb-4">
                        <button type="button" class="btn btn-light border px-4" data-bs-dismiss="modal">Close</button>
                    </div>
                </div>
            </div>
        </div>

        <div class="modal fade" id="editLineModal{{ $line->id }}" tabindex="-1" aria-hidden="true">
            <div class="modal-dialog modal-xl modal-dialog-centered" style="max-width: 1200px;">
                <div class="modal-content border-0 shadow-lg" style="border-radius: 18px; height: 90vh;">
                    <div class="modal-header border-0 bg-white" style="flex: 0 0 auto;">
                        <div>
                            <h4 class="modal-title mb-1 fw-bold">Edit Line</h4>
                            <div style="font-size: 14px; opacity: 0.75;">
                                {{ $line->origin->name ?? '-' }} • {{ $line->name }}
                            </div>
                        </div>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>

                    <form action="{{ route('lines.update', $line->id) }}" method="POST" enctype="multipart/form-data"
                        style="display: flex; flex-direction: column; height: 100%; min-height: 0;">
                        @csrf
                        @method('PUT')

                        <div class="modal-body"
                            style="background-color: #f8f9fa; padding: 24px; overflow-y: auto; flex: 1 1 auto; min-height: 0;">

                            <div class="card border-0 shadow-sm mb-4" style="border-radius: 16px;">
                                <div class="card-body">
                                    <h5 class="fw-bold mb-3">Line Information</h5>

                                    <div class="row">
                                        <div class="col-md-4 mb-3">
                                            <label class="mb-1">Line Group</label>
                                            <select name="origin_id" class="form-control" required>
                                                <option value="">-- Select Line Group --</option>
                                                @foreach ($origins as $origin)
                                                    <option value="{{ $origin->id }}"
                                                        {{ $line->origin_id == $origin->id ? 'selected' : '' }}>
                                                        {{ $origin->name }}
                                                    </option>
                                                @endforeach
                                            </select>
                                        </div>

                                        <div class="col-md-4 mb-3">
                                            <label class="mb-1">Line Name</label>
                                            <input type="text" class="form-control" name="name"
                                                value="{{ $line->name }}" required>
                                        </div>

                                        <div class="col-md-4 mb-3">
                                            <label class="mb-1">Photo</label>
                                            <input type="file" class="form-control" name="photo"
                                                accept=".jpg,.jpeg,.png,.webp">
                                            <small class="text-muted">Kosongkan jika tidak ingin ganti photo.</small>
                                        </div>
                                    </div>

                                    @if ($line->photo)
                                        <div class="mt-2">
                                            <label class="mb-2 d-block">Current Photo</label>
                                            <img src="{{ asset('assets/images/' . $line->photo) }}"
                                                alt="{{ $line->name }}" class="img-fluid rounded border"
                                                style="max-height: 180px; object-fit: cover;">
                                        </div>
                                    @endif
                                </div>
                            </div>

                            <div class="card border-0 shadow-sm" style="border-radius: 16px;">
                                <div class="card-body">
                                    <div class="d-flex justify-content-between align-items-center mb-3">
                                        <h5 class="fw-bold mb-0">Position</h5>
                                        <button type="button" class="btn btn-info addEditPosition"
                                            data-target="#editPositionWrapper{{ $line->id }}">
                                            <i class="ti ti-plus"></i> Add Position
                                        </button>
                                    </div>

                                    <div id="editPositionWrapper{{ $line->id }}" class="edit-position-wrapper">
                                        @foreach ($line->position->sortBy('pos')->values() as $pIndex => $position)
                                            <div class="position-item border rounded p-3 mb-3 bg-light">
                                                <div class="row">
                                                    <div class="col-md-3 mb-3">
                                                        <label class="mb-1">Pos</label>
                                                        <input type="text"
                                                            class="form-control edit-position-input edit-position-name"
                                                            data-field="pos" name="positions[{{ $pIndex }}][pos]"
                                                            value="{{ $pIndex + 1 }}" readonly required>
                                                    </div>

                                                    <div class="col-md-3 mb-3">
                                                        <label class="mb-1">Size</label>
                                                        <input type="number" class="form-control edit-position-input"
                                                            data-field="size" name="positions[{{ $pIndex }}][size]"
                                                            value="{{ $position->size }}" min="1" required>
                                                    </div>

                                                    <div class="col-md-3 mb-3">
                                                        <label class="mb-1">Top (Optional)</label>
                                                        <input type="number" class="form-control edit-position-input"
                                                            data-field="top" name="positions[{{ $pIndex }}][top]"
                                                            value="{{ $position->top }}" min="0">
                                                    </div>

                                                    <div class="col-md-3 mb-3">
                                                        <label class="mb-1">Left (Optional)</label>
                                                        <input type="number" class="form-control edit-position-input"
                                                            data-field="left" name="positions[{{ $pIndex }}][left]"
                                                            value="{{ $position->left }}" min="0">
                                                    </div>
                                                </div>

                                                <div class="text-end">
                                                    <button type="button" class="btn btn-danger removeEditPosition">
                                                        <i class="ti ti-trash"></i> Remove
                                                    </button>
                                                </div>
                                            </div>
                                        @endforeach
                                    </div>
                                </div>
                            </div>
                        </div>

                        <div class="modal-footer border-0 bg-white px-4 py-3" style="flex: 0 0 auto;">
                            <button type="button" class="btn btn-light border px-4"
                                data-bs-dismiss="modal">Close</button>
                            <button type="submit" class="btn btn-primary px-4">Update</button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    @endforeach
@endsection

<script src="{{ asset('js/jquery-3.6.3.min.js') }}" integrity="sha256-pvPw+upLPUjgMXY0G+8O0xUf+/Im1MZjXxxgOcBQBXU="
    crossorigin="anonymous"></script>

<script>
    $(document).ready(function() {
        $('#masterLine').DataTable({
            scrollX: true,
        });

        $('#toggleAddLine').on('click', function() {
            $('#addLineCard').toggle();

            $('#icon').html($('#addLineCard').is(':visible') ?
                '<i class="ti ti-minus"></i>' :
                '<i class="ti ti-plus"></i>'
            );
        });

        const savedOrigin = localStorage.getItem('origin_id');
        if (savedOrigin && !$('#origin_id').val()) {
            $('#origin_id').val(savedOrigin).trigger('change');
        }

        function resetPositionIndexes() {
            $('#positionWrapper .position-item').each(function(index) {
                const number = index + 1;

                $(this).find('.position-input').each(function() {
                    let field = $(this).data('field');
                    $(this).attr('name', `positions[${index}][${field}]`);
                });

                $(this).find('.position-name').val(number);
            });
        }

        $('#addPosition').on('click', function() {
            let index = $('#positionWrapper .position-item').length;
            let number = index + 1;

            let html = `
                <div class="position-item border rounded p-3 mb-3">
                    <div class="row">
                        <div class="col-md-3 mb-3">
                            <label class="mb-1">Pos</label>
                            <input type="text" class="form-control position-input position-name"
                                data-field="pos"
                                name="positions[${index}][pos]"
                                value="${number}"
                                readonly
                                required>
                        </div>

                        <div class="col-md-3 mb-3">
                            <label class="mb-1">Size</label>
                            <input type="number" class="form-control position-input"
                                data-field="size"
                                name="positions[${index}][size]"
                                placeholder="Contoh: 50" min="1" required>
                        </div>

                        <div class="col-md-3 mb-3">
                            <label class="mb-1">Top (Optional)</label>
                            <input type="number" class="form-control position-input"
                                data-field="top"
                                name="positions[${index}][top]"
                                placeholder="Contoh: 100" min="0">
                        </div>

                        <div class="col-md-3 mb-3">
                            <label class="mb-1">Left (Optional)</label>
                            <input type="number" class="form-control position-input"
                                data-field="left"
                                name="positions[${index}][left]"
                                placeholder="Contoh: 150" min="0">
                        </div>
                    </div>

                    <div class="text-end">
                        <button type="button" class="btn btn-danger removePosition">
                            <i class="ti ti-trash"></i> Remove
                        </button>
                    </div>
                </div>
            `;

            $('#positionWrapper').append(html);
            resetPositionIndexes();
        });

        $(document).on('click', '.removePosition', function() {
            if ($('#positionWrapper .position-item').length <= 1) {
                alert('Minimal harus ada 1 position.');
                return;
            }

            $(this).closest('.position-item').remove();
            resetPositionIndexes();
        });

        function resetEditPositionIndexes(wrapper) {
            $(wrapper).find('.position-item').each(function(index) {
                const number = index + 1;

                $(this).find('.edit-position-input').each(function() {
                    let field = $(this).data('field');
                    $(this).attr('name', `positions[${index}][${field}]`);
                });

                $(this).find('.edit-position-name').val(number);
            });
        }

        $(document).on('click', '.addEditPosition', function() {
            let target = $(this).data('target');
            let wrapper = $(target);
            let index = wrapper.find('.position-item').length;
            let number = index + 1;

            let html = `
                <div class="position-item border rounded p-3 mb-3">
                    <div class="row">
                        <div class="col-md-3 mb-3">
                            <label class="mb-1">Pos</label>
                            <input type="text" class="form-control edit-position-input edit-position-name"
                                data-field="pos"
                                name="positions[${index}][pos]"
                                value="${number}"
                                readonly required>
                        </div>

                        <div class="col-md-3 mb-3">
                            <label class="mb-1">Size</label>
                            <input type="number" class="form-control edit-position-input"
                                data-field="size"
                                name="positions[${index}][size]"
                                min="1" required>
                        </div>

                        <div class="col-md-3 mb-3">
                            <label class="mb-1">Top (Optional)</label>
                            <input type="number" class="form-control edit-position-input"
                                data-field="top"
                                name="positions[${index}][top]"
                                min="0">
                        </div>

                        <div class="col-md-3 mb-3">
                            <label class="mb-1">Left (Optional)</label>
                            <input type="number" class="form-control edit-position-input"
                                data-field="left"
                                name="positions[${index}][left]"
                                min="0">
                        </div>
                    </div>

                    <div class="text-end">
                        <button type="button" class="btn btn-danger removeEditPosition">
                            <i class="ti ti-trash"></i> Remove
                        </button>
                    </div>
                </div>
            `;

            wrapper.append(html);
            resetEditPositionIndexes(wrapper);
        });

        $(document).on('click', '.removeEditPosition', function() {
            let wrapper = $(this).closest('.edit-position-wrapper');

            if (wrapper.find('.position-item').length <= 1) {
                alert('Minimal harus ada 1 position.');
                return;
            }

            $(this).closest('.position-item').remove();
            resetEditPositionIndexes(wrapper);
        });

        $('.edit-position-wrapper').each(function() {
            resetEditPositionIndexes(this);
        });

        resetPositionIndexes();
    });
</script>
