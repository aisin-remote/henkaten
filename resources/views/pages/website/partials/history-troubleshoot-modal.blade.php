@php
    $modalId = 'historyTroubleshoot-' . $henkaten->id;
    $isRetry = (string) old('history_henkaten_id') === (string) $henkaten->id;
    $oldValue = fn ($key, $default = null) => $isRetry ? old($key, $default) : $default;
@endphp

<div class="modal fade" id="{{ $modalId }}" tabindex="-1" aria-labelledby="{{ $modalId }}Label" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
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
                    <p class="text-muted mb-0">Lengkapi penanganan Produksi &amp; Safety. Quality Inspection diisi terpisah.</p>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
            </div>

            <div class="modal-body">
                <div class="border rounded-3 p-3 mb-3">
                    <div class="d-flex flex-wrap align-items-center gap-2 mb-2">
                        <span class="badge bg-light-warning">{{ strtoupper($henkaten->status) }}</span>
                        <span class="badge bg-light-secondary">{{ strtoupper($henkaten->{'4M'}) }}</span>
                        <strong>{{ optional($henkaten->line)->name ?? '-' }}</strong>
                        <span class="text-muted">{{ \Carbon\Carbon::parse($henkaten->date)->translatedFormat('j F Y, H:i') }}</span>
                    </div>
                    <div>{{ $henkaten->abnormality ?: 'Abnormality tidak memiliki keterangan.' }}</div>
                </div>

                <div class="alert bg-light-secondary border py-2 px-3 small mb-3">
                    <i class="ti ti-shield-check me-1"></i>
                    Kolom <strong>Quality Inspection</strong> kini terpisah dari form ini dan diisi melalui tombol <strong>Quality</strong>.
                </div>

                <div class="mb-3">
                    <label class="form-label fw-semibold" for="history-troubleshoot-{{ $henkaten->id }}">Troubleshoot</label>
                    <textarea class="form-control" rows="3" name="troubleshoot"
                        id="history-troubleshoot-{{ $henkaten->id }}" required>{{ $oldValue('troubleshoot') }}</textarea>
                </div>

                <section class="border rounded-3 p-3">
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

                    <div class="hk-seksi mb-0">
                        <label class="hk-label" for="history-photo-{{ $henkaten->id }}">Dokumen pendukung
                            <span class="hk-opsional">opsional</span>
                        </label>
                        <input class="form-control" id="history-photo-{{ $henkaten->id }}" type="file" name="photo" data-henkaten-photo>
                    </div>
                </section>
            </div>

            <div class="modal-footer hk-footer">
                <button type="button" class="btn btn-light" data-bs-dismiss="modal">Batal</button>
                <button type="submit" class="btn btn-primary troubleshootSubmitButton">
                    <span class="spinner-border spinner-border-sm d-none" role="status" aria-hidden="true"></span>
                    <span class="button-text">Simpan</span>
                </button>
            </div>
        </form>
    </div>
</div>
