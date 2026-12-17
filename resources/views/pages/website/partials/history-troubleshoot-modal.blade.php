@php
    $modalId = 'historyTroubleshoot-' . $henkaten->id;
    $isRetry = (string) old('history_henkaten_id') === (string) $henkaten->id;
    $oldValue = fn ($key, $default = null) => $isRetry ? old($key, $default) : $default;
@endphp

<div class="modal fade" id="{{ $modalId }}" tabindex="-1" aria-labelledby="{{ $modalId }}Label" aria-hidden="true">
    <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable">
        <form action="{{ route('dashboard.troubleshootHenkaten') }}" method="POST"
            class="modal-content historyTroubleshoot" enctype="multipart/form-data" data-draft="troubleshoot:{{ $originId }}:{{ $henkaten->id }}:history">
            @csrf
            <input type="hidden" name="origin" value="{{ $originId }}">
            <input type="hidden" name="henkaten_id" value="{{ $henkaten->id }}">
            <input type="hidden" name="history_henkaten_id" value="{{ $henkaten->id }}">
            <input type="hidden" name="4M" value="{{ $henkaten->{'4M'} }}">
            <input type="hidden" name="status" value="{{ $henkaten->status }}">
            <input type="hidden" name="line" value="{{ $henkaten->line_id }}">

            <div class="modal-header">
                <div>
                    <h4 class="modal-title" id="{{ $modalId }}Label">Tangani abnormality</h4>
                    <p class="text-muted mb-0">Lengkapi hasil penanganan untuk melanjutkan proses approval.</p>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
            </div>

            <div class="modal-body">
                <div class="border rounded-3 p-3 mb-4">
                    <div class="d-flex flex-wrap align-items-center gap-2 mb-2">
                        <span class="badge bg-light-warning">{{ strtoupper($henkaten->status) }}</span>
                        <span class="badge bg-light-secondary">{{ strtoupper($henkaten->{'4M'}) }}</span>
                        <strong>{{ optional($henkaten->line)->name ?? '-' }}</strong>
                        <span class="text-muted">{{ \Carbon\Carbon::parse($henkaten->date)->translatedFormat('j F Y, H:i') }}</span>
                    </div>
                    <div>{{ $henkaten->abnormality ?: 'Abnormality tidak memiliki keterangan.' }}</div>
                </div>

                <div class="mb-4">
                    <label class="form-label fw-semibold" for="history-troubleshoot-{{ $henkaten->id }}">Troubleshoot</label>
                    <textarea class="form-control" rows="3" name="troubleshoot"
                        id="history-troubleshoot-{{ $henkaten->id }}" required>{{ $oldValue('troubleshoot') }}</textarea>
                </div>

                <div class="row g-3">
                    <div class="col-12 col-lg-6">
                        <section class="border rounded-3 p-3 h-100">
                            <h5 class="mb-3">Quality Inspection</h5>

                            <div class="hk-seksi">
                                <span class="hk-label">Abnormality Inspection Report</span>
                                <div class="hk-segment hk-segment-netral">
                                    <label class="hk-pilih">
                                        <input type="radio" name="inspection" value="need" required
                                            @checked($oldValue('inspection') === 'need')>
                                        <span>Need</span>
                                    </label>
                                    <label class="hk-pilih">
                                        <input type="radio" name="inspection" value="no need"
                                            @checked($oldValue('inspection') === 'no need')>
                                        <span>No Need</span>
                                    </label>
                                </div>
                            </div>

                            <div class="hk-seksi">
                                <label class="hk-label" for="history-part-{{ $henkaten->id }}">Part</label>
                                <input type="text" class="form-control" id="history-part-{{ $henkaten->id }}"
                                    name="part" value="{{ $oldValue('part') }}" required>
                            </div>

                            <div class="hk-grid hk-seksi">
                                <div>
                                    <span class="hk-label">Before Treatment</span>
                                    <div class="hk-segment hk-segment-nilai">
                                        <label class="hk-pilih is-ok">
                                            <input type="radio" name="beforeTreatment" value="ok" required
                                                @checked($oldValue('beforeTreatment') === 'ok')>
                                            <span><i class="ti ti-check"></i> OK</span>
                                        </label>
                                        <label class="hk-pilih is-ng">
                                            <input type="radio" name="beforeTreatment" value="ng"
                                                @checked($oldValue('beforeTreatment') === 'ng')>
                                            <span><i class="ti ti-x"></i> NG</span>
                                        </label>
                                    </div>
                                </div>
                                <div>
                                    <span class="hk-label">After Treatment</span>
                                    <div class="hk-segment hk-segment-nilai">
                                        <label class="hk-pilih is-ok">
                                            <input type="radio" name="afterTreatment" value="ok" required
                                                @checked($oldValue('afterTreatment') === 'ok')>
                                            <span><i class="ti ti-check"></i> OK</span>
                                        </label>
                                        <label class="hk-pilih is-ng">
                                            <input type="radio" name="afterTreatment" value="ng"
                                                @checked($oldValue('afterTreatment') === 'ng')>
                                            <span><i class="ti ti-x"></i> NG</span>
                                        </label>
                                    </div>
                                </div>
                            </div>

                            <div class="hk-seksi">
                                <label class="hk-label" for="history-pic-quality-{{ $henkaten->id }}">PIC Quality</label>
                                <input type="text" class="form-control" id="history-pic-quality-{{ $henkaten->id }}"
                                    name="picQuality" value="{{ $oldValue('picQuality') }}" required>
                            </div>
                        </section>
                    </div>

                    <div class="col-12 col-lg-6">
                        <section class="border rounded-3 p-3 h-100">
                            <h5 class="mb-3">Safety &amp; Pelaksana</h5>

                            <div class="hk-seksi">
                                <span class="hk-label">Result Check</span>
                                <div class="hk-segment hk-segment-nilai">
                                    <label class="hk-pilih is-ok">
                                        <input type="radio" name="resultCheck" value="ok" required
                                            @checked($oldValue('resultCheck') === 'ok')>
                                        <span><i class="ti ti-check"></i> OK</span>
                                    </label>
                                    <label class="hk-pilih is-ng">
                                        <input type="radio" name="resultCheck" value="ng"
                                            @checked($oldValue('resultCheck') === 'ng')>
                                        <span><i class="ti ti-x"></i> NG</span>
                                    </label>
                                </div>
                            </div>

                            <div class="hk-seksi">
                                <label class="hk-label" for="history-pic-safety-{{ $henkaten->id }}">PIC Safety</label>
                                <input type="text" class="form-control" id="history-pic-safety-{{ $henkaten->id }}"
                                    name="picSafety" value="{{ $oldValue('picSafety') }}" required>
                            </div>

                            <div class="hk-seksi">
                                <label class="hk-label" for="history-done-by-{{ $henkaten->id }}">Dikerjakan oleh</label>
                                @if ($henkaten->manPeriod)
                                    <select class="form-select" id="history-done-by-{{ $henkaten->id }}" name="doneBy" required>
                                        <option value="">Pilih petugas</option>
                                        @foreach ($employees as $employee)
                                            <option value="{{ $employee->id }}" @selected($oldValue('doneBy', $employees->firstWhere('npk', auth()->user()->npk)?->id) === $employee->id)>{{ $employee->name }}</option>
                                        @endforeach
                                    </select>
                                @else
                                    <input type="text" class="form-control" id="history-done-by-{{ $henkaten->id }}"
                                        name="doneBy" value="{{ $oldValue('doneBy') }}" required>
                                @endif
                            </div>

                            <div class="hk-seksi">
                                <label class="hk-label" for="history-photo-{{ $henkaten->id }}">Dokumen pendukung
                                    <span class="hk-opsional">opsional</span>
                                </label>
                                <input class="form-control" id="history-photo-{{ $henkaten->id }}" type="file" name="photo" data-henkaten-photo>
                            </div>
                        </section>
                    </div>
                </div>
            </div>

            <div class="modal-footer hk-footer">
                <button type="button" class="btn btn-light" data-bs-dismiss="modal">Batal</button>
                <button type="submit" class="btn btn-primary troubleshootSubmitButton">
                    <span class="spinner-border spinner-border-sm d-none" aria-hidden="true"></span>
                    <span class="button-text">Simpan penanganan</span>
                </button>
            </div>
        </form>
    </div>
</div>
