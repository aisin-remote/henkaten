@php
    $qi = $henkaten->qualityInspection;
    $summary = $henkaten->qualitySummary();
    $modalId = 'qualityInspection-' . $henkaten->id;
    $originLabel = mb_strtoupper(trim((string) ($summary['origin_name'] ?? 'PLANT')));
    $isRetry = (string) old('quality_henkaten_id') === (string) $henkaten->id;
    $val = fn (string $key, $default = null) => $isRetry ? old($key, $default) : $default;
    $badgeTone = match ($summary['state']) {
        'approved' => 'bg-light-success text-success',
        'ng_hold' => 'bg-light-danger text-danger',
        'legacy' => 'bg-light-secondary text-secondary',
        default => 'bg-light-warning text-warning',
    };
@endphp

<div class="modal fade" id="{{ $modalId }}" tabindex="-1" aria-labelledby="{{ $modalId }}Label" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
        <form action="{{ route('henkaten.quality.store', $henkaten->id) }}" method="POST" class="modal-content">
            @csrf
            <input type="hidden" name="quality_henkaten_id" value="{{ $henkaten->id }}">
            <input type="hidden" name="action" value="save">

            <div class="modal-header">
                <div>
                    <h4 class="modal-title" id="{{ $modalId }}Label">Quality Inspection &amp; Approval</h4>
                    <p class="text-muted mb-0">
                        {{ $henkaten->case_number ? $henkaten->case_number . ' · ' : '' }}{{ optional($henkaten->line)->name ?? '-' }}
                        · Origin {{ $originLabel }}
                    </p>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
            </div>

            <div class="modal-body">
                <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 border rounded-3 p-3 mb-3">
                    <div>
                        <div class="small text-muted">Abnormality</div>
                        <div class="fw-semibold">{{ $henkaten->abnormality ?: '-' }}</div>
                    </div>
                    <span class="badge {{ $badgeTone }}">{{ $summary['badge_label'] }}</span>
                </div>

                @if ($summary['is_plant_only'])
                    <div class="alert alert-warning py-2 px-3 small mb-3" role="status">
                        <i class="ti ti-alert-triangle me-1"></i>
                        Selama Quality belum approve dengan hasil <strong>OK</strong>, judgement dibatasi hanya untuk <strong>INTERNAL {{ $originLabel }} ONLY</strong> (tidak bisa cross-plant).
                    </div>
                @endif

                <div class="hk-seksi">
                    <span class="hk-label">Abnormality Inspection Report</span>
                    <div class="hk-segment hk-segment-netral">
                        <label class="hk-pilih">
                            <input type="radio" name="inspection_report" value="need" required
                                @checked($val('inspection_report', $qi?->inspection_report) === 'need')>
                            <span>Need</span>
                        </label>
                        <label class="hk-pilih">
                            <input type="radio" name="inspection_report" value="no need"
                                @checked($val('inspection_report', $qi?->inspection_report) === 'no need')>
                            <span>No Need</span>
                        </label>
                    </div>
                </div>

                <div class="hk-seksi">
                    <label class="hk-label" for="qi-part-{{ $henkaten->id }}">Part</label>
                    <input type="text" class="form-control" id="qi-part-{{ $henkaten->id }}" name="part"
                        placeholder="Masukkan nama/nomor part"
                        value="{{ $val('part', $qi?->part) }}" required>
                </div>

                <div class="hk-grid hk-seksi">
                    <div>
                        <span class="hk-label">Before Treatment</span>
                        <div class="hk-segment hk-segment-nilai">
                            <label class="hk-pilih is-ok">
                                <input type="radio" name="before_treatment" value="ok" required
                                    @checked($val('before_treatment', $qi?->before_treatment) === 'ok')>
                                <span><i class="ti ti-check"></i> OK</span>
                            </label>
                            <label class="hk-pilih is-ng">
                                <input type="radio" name="before_treatment" value="ng"
                                    @checked($val('before_treatment', $qi?->before_treatment) === 'ng')>
                                <span><i class="ti ti-x"></i> NG</span>
                            </label>
                        </div>
                    </div>
                    <div>
                        <span class="hk-label">After Treatment</span>
                        <div class="hk-segment hk-segment-nilai">
                            <label class="hk-pilih is-ok">
                                <input type="radio" name="after_treatment" value="ok" required
                                    @checked($val('after_treatment', $qi?->after_treatment) === 'ok')>
                                <span><i class="ti ti-check"></i> OK</span>
                            </label>
                            <label class="hk-pilih is-ng">
                                <input type="radio" name="after_treatment" value="ng"
                                    @checked($val('after_treatment', $qi?->after_treatment) === 'ng')>
                                <span><i class="ti ti-x"></i> NG</span>
                            </label>
                        </div>
                    </div>
                </div>

                <div class="hk-seksi">
                    <label class="hk-label" for="qi-pic-{{ $henkaten->id }}">PIC Quality</label>
                    <input type="text" class="form-control" id="qi-pic-{{ $henkaten->id }}" name="pic_quality"
                        placeholder="Nama PIC Quality"
                        value="{{ $val('pic_quality', $qi?->pic_quality ?? auth()->user()->name) }}" required>
                </div>

                <div class="hk-seksi mb-0">
                    <label class="hk-label" for="qi-notes-{{ $henkaten->id }}">Catatan Quality <span class="hk-opsional">opsional</span></label>
                    <textarea class="form-control" id="qi-notes-{{ $henkaten->id }}" name="notes" rows="2"
                        placeholder="Catatan hasil inspeksi atau alasan hold...">{{ $val('notes', $qi?->notes) }}</textarea>
                </div>

                @if ($qi?->approved_at)
                    <div class="small text-muted mt-3">
                        Terakhir disahkan oleh <strong>{{ $qi->approved_by }}</strong> pada {{ $qi->approved_at->translatedFormat('j F Y, H:i') }}.
                    </div>
                @endif
            </div>

            <div class="modal-footer hk-footer">
                <button type="button" class="btn btn-light" data-bs-dismiss="modal">Batal</button>
                <button type="submit" class="btn btn-outline-primary"
                    onclick="this.form.querySelector('input[name=action]').value='save'">
                    Simpan Draft
                </button>
                <button type="submit" class="btn btn-primary"
                    onclick="this.form.querySelector('input[name=action]').value='approve'">
                    <i class="ti ti-shield-check me-1"></i> Simpan &amp; Approve Quality
                </button>
            </div>
        </form>
    </div>
</div>
