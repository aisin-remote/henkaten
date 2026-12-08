@extends('layouts.root.main')

@section('main')
    <div class="toolbar">
        <div>
            <h1>Rotasi Planning</h1>
            <div class="sub">Atur shift minggu berikutnya untuk semua origin.</div>
        </div>
    </div>

    <form action="{{ route('planning-rotation.update') }}" method="POST" class="card settings-card">
        @csrf
        @method('PUT')

        @error('targets')
            <p class="text-danger mb-0 px-4 pt-3" role="alert">{{ $message }}</p>
        @enderror

        @if ($shifts->isEmpty())
            <div class="empty"><p>Belum ada shift yang bisa diatur.</p></div>
        @else
            <div class="table-responsive">
                <table class="table mb-0">
                    <thead>
                        <tr>
                            <th scope="col" class="w-50 px-3 px-sm-4">Shift asal</th>
                            <th scope="col" class="w-50 px-3 px-sm-4">Shift minggu depan</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($shifts as $shift)
                            @php
                                $field = 'targets.'.$shift->id;
                                $selectedTarget = old($field, $targets[$shift->id] ?? null);
                            @endphp
                            <tr>
                                <th scope="row" class="align-middle px-3 px-sm-4">
                                    <label for="rotation-{{ $shift->id }}">{{ $shift->displayLabel() }}</label>
                                </th>
                                <td class="align-middle px-3 px-sm-4">
                                    <select name="targets[{{ $shift->id }}]" id="rotation-{{ $shift->id }}"
                                        class="form-select @error($field) is-invalid @enderror"
                                        @error($field) aria-invalid="true" aria-describedby="rotation-error-{{ $shift->id }}" @enderror>
                                        <option value="" @selected(blank($selectedTarget))>Jangan salin</option>
                                        @foreach ($shifts as $destination)
                                            <option value="{{ $destination->id }}" @selected($selectedTarget === $destination->id)>{{ $destination->displayLabel() }}</option>
                                        @endforeach
                                    </select>
                                    @error($field)
                                        <div class="invalid-feedback" id="rotation-error-{{ $shift->id }}">{{ $message }}</div>
                                    @enderror
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <div class="card-footer settings-actions">
                <span class="text-muted">Perubahan berlaku untuk penempatan yang dibuat saat rotasi berikutnya.</span>
                <button type="submit" class="btn btn-primary text-nowrap">
                    <i class="ti ti-check" aria-hidden="true"></i> Simpan aturan
                </button>
            </div>
        @endif
    </form>
@endsection
