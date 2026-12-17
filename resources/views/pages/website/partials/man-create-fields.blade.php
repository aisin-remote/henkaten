<section class="hk-seksi pt-3 border-top" aria-labelledby="manTroubleshootTitle">
    <h5 id="manTroubleshootTitle" class="fw-bold mb-3">Troubleshoot</h5>
    <div class="hk-seksi">
        <span class="hk-label">Pergantian operator <span class="hk-opsional">opsional</span></span>
        <div class="d-grid gap-2" data-man-assignments data-initial-start="{{ now()->format('Y-m-d\TH:i') }}" @unless(auth()->user()->is_trial) data-url="{{ route('line.man.assignments', $line->id) }}" @endunless>
            @include('pages.website.partials.man-replacement-rows')
        </div>
        <p class="small text-muted mt-2 mb-0" data-man-loading role="status" hidden></p>
        @foreach ($daftarLine as $sourceLine)
            @continue($sourceLine->id === $line->id)
            <div class="mt-3 border-start ps-3" data-man-source="{{ $sourceLine->id }}" hidden>
                <label class="hk-label" for="man-source-{{ $sourceLine->id }}">Konten Henkaten · {{ $sourceLine->name }}</label>
                <small class="text-muted d-block mb-2">Kategori, nomor tabel, periode, dan Quality &amp; Safety mengikuti kasus utama. Troubleshoot perpindahan MP dicatat otomatis.</small>
                <textarea class="form-control" rows="2" id="man-source-{{ $sourceLine->id }}" name="source_content[{{ $sourceLine->id }}]" placeholder="Jelaskan perubahan di line ini" disabled required></textarea>
            </div>
        @endforeach
    </div>
    <div class="hk-seksi">
        <label class="hk-label" for="man-treatment-text">Tindakan penanganan</label>
        <textarea class="form-control" id="man-treatment-text" name="troubleshoot" rows="3" required>{{ old('troubleshoot') }}</textarea>
    </div>
    <details class="border rounded-3 px-3 mt-3 mb-3" data-man-quality>
        <summary class="fw-semibold py-3">Quality &amp; Safety</summary>
        <div class="hk-grid hk-man-grid pb-3">
            <fieldset class="hk-seksi border-0 p-0 m-0">
                <legend class="hk-label">Abnormality Inspection Report</legend>
                <div class="hk-segment hk-segment-netral">
                    @foreach (['need' => 'Need', 'no need' => 'No Need'] as $value => $label)
                        <label class="hk-pilih"><input type="radio" name="inspection" value="{{ $value }}" @checked(old('inspection') === $value) required><span>{{ $label }}</span></label>
                    @endforeach
                </div>
            </fieldset>
            <div><label class="hk-label" for="man-part">Part</label><input id="man-part" class="form-control" list="part_list" name="part" value="{{ old('part') }}" required></div>
            @foreach (['beforeTreatment' => 'Before Treatment', 'afterTreatment' => 'After Treatment', 'resultCheck' => 'Result Check'] as $field => $label)
                <fieldset class="hk-seksi border-0 p-0 m-0">
                    <legend class="hk-label">{{ $label }}</legend>
                    <div class="hk-segment hk-segment-nilai">
                        @foreach (['ok', 'ng'] as $value)
                            <label class="hk-pilih is-{{ $value }}"><input type="radio" name="{{ $field }}" value="{{ $value }}" @checked(old($field) === $value) required><span>{{ strtoupper($value) }}</span></label>
                        @endforeach
                    </div>
                </fieldset>
            @endforeach
            <div><label class="hk-label" for="man-quality">PIC Quality</label><input id="man-quality" class="form-control" list="pic_quality_list" name="picQuality" value="{{ old('picQuality') }}" required></div>
            <div><label class="hk-label" for="man-safety">PIC Safety</label><input id="man-safety" class="form-control" list="pic_safety_list" name="picSafety" value="{{ old('picSafety') }}" required></div>
            <div>
                <label class="hk-label" for="man-done-by">Dikerjakan oleh</label>
                <select id="man-done-by" class="form-select" name="doneBy" required>
                    <option value="">Pilih petugas</option>
                    @foreach ($employees as $employee)
                        <option value="{{ $employee->id }}" @selected(old('doneBy', $employees->firstWhere('npk', auth()->user()->npk)?->id) === $employee->id)>{{ $employee->name }}</option>
                    @endforeach
                </select>
            </div>
        </div>
        <div class="pb-3">
            <label class="hk-label" for="man-treatment-photo">Dokumen troubleshoot <span class="hk-opsional">opsional</span></label>
            <input id="man-treatment-photo" class="form-control" name="treatment_photo" type="file" data-henkaten-photo>
        </div>
    </details>
</section>
