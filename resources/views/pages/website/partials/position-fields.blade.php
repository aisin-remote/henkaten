<div class="position-item card" data-position-row style="border-radius:var(--r-field);margin-bottom:12px">
    <input type="hidden" data-field="id" name="{{ $prefix }}[{{ $index }}][id]" value="{{ $position->id ?? '' }}">
    <div class="card-body p-3">
        <div class="row g-2 align-items-end">
            <div class="col-6 col-md-2"><label class="form-label">Pos</label><input class="form-control" data-pos data-field="pos" name="{{ $prefix }}[{{ $index }}][pos]" value="{{ $position->pos ?? $index + 1 }}" readonly required></div>
            <div class="col-6 col-md-3"><label class="form-label">Ukuran</label><input class="form-control" type="number" min="1" data-field="size" name="{{ $prefix }}[{{ $index }}][size]" value="{{ $position->size ?? '' }}" required></div>
            <div class="col-5 col-md-2"><label class="form-label">Top</label><input class="form-control" type="number" min="0" data-field="top" name="{{ $prefix }}[{{ $index }}][top]" value="{{ $position->top ?? '' }}"></div>
            <div class="col-5 col-md-2"><label class="form-label">Left</label><input class="form-control" type="number" min="0" data-field="left" name="{{ $prefix }}[{{ $index }}][left]" value="{{ $position->left ?? '' }}"></div>
            <div class="col-2 col-md-3 text-end"><button class="btn btn-light-danger" type="button" data-remove-position aria-label="Hapus posisi"><i class="ti ti-trash"></i></button></div>
        </div>
    </div>
</div>
