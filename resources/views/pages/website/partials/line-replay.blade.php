<section class="card line-replay" id="lineReplay" tabindex="-1" aria-labelledby="replay-title"
    @unless ($trialFrame ?? false)
        data-timezone="{{ config('app.timezone') }}"
        data-url-state="{{ route('line.replay.state', $line->id) }}"
        data-url-range="{{ route('line.replay.range', $line->id) }}"
    @endunless>
    <div class="card-header gap-2 flex-wrap">
        <h4 class="card-title" id="replay-title"><i class="ti ti-history" aria-hidden="true"></i> Putar ulang</h4>
        @unless ($trialFrame ?? false)
            <button type="button" class="btn btn-light" data-replay-now><i class="ti ti-clock" aria-hidden="true"></i> Sekarang</button>
        @endunless
    </div>

    <div class="card-body">
        @if ($trialFrame ?? false)
            <p class="mb-0 text-muted">Riwayat putar ulang tidak tersedia di mode trial.</p>
        @else
            <div class="replay-controls">
                <div class="btn-group" role="group" aria-label="Rentang shift">
                    <button type="button" class="btn btn-light" data-replay-period="current" aria-pressed="true">Shift ini</button>
                    <button type="button" class="btn btn-light" data-replay-period="previous" aria-pressed="false">Shift sebelumnya</button>
                </div>
                <form class="replay-date" data-replay-form>
                    <label for="replayTime" class="form-label mb-1">Tanggal dan jam (WIB)</label>
                    <div class="replay-date-fields">
                        <input type="datetime-local" class="form-control" id="replayTime" step="1" required data-replay-date>
                        <button type="submit" class="btn btn-light">Lihat</button>
                    </div>
                </form>
            </div>

            <div data-replay-timeline class="mt-3" hidden>
                <div class="replay-summary">
                    <strong data-replay-time></strong>
                    <span class="text-muted" data-replay-scope></span>
                </div>
                <input type="range" class="form-range" id="replaySlider" min="0" max="1" value="0" step="1" disabled aria-label="Waktu putar ulang">
                <div class="replay-bounds text-muted"><span data-replay-start></span><span data-replay-end></span></div>
            </div>

            <div class="replay-content mt-3">
                <div class="replay-result">
                    <div class="replay-summary">
                        <p class="mb-0" data-replay-message role="status" tabindex="-1">Memuat riwayat...</p>
                        <button type="button" class="btn btn-light" data-replay-retry hidden><i class="ti ti-refresh" aria-hidden="true"></i> Coba lagi</button>
                    </div>
                    <div data-replay-result hidden>
                        <div class="m4 replay-m4">
                            @foreach (['man' => 'MAN', 'method' => 'METHOD', 'machine' => 'MACHINE', 'material' => 'MATERIAL'] as $key => $label)
                                <div class="of" data-replay-type="{{ $key }}">
                                    <span>{{ $label }}</span>
                                    <span class="replay-status"><i class="sh sh-kosong" aria-hidden="true"></i> <span data-replay-status></span></span>
                                </div>
                            @endforeach
                        </div>
                        <p class="text-muted mt-2 mb-0" data-replay-empty hidden>Belum ada status 4M tercatat pada waktu ini.</p>
                        <h5 class="mt-3 mb-2">Operator terjadwal</h5>
                        <div class="d-flex flex-wrap gap-2" data-replay-roster></div>
                    </div>
                </div>

                <div class="replay-events" data-replay-events-panel hidden>
                    <div class="replay-summary mb-2">
                        <h5 class="mb-0">Perubahan status 4M</h5>
                        <label class="form-check mb-0"><input class="form-check-input" type="checkbox" data-replay-stop> Hanya STOP</label>
                    </div>
                    <ul class="replay-opening list-unstyled mb-2" data-replay-opening hidden></ul>
                    <ul class="list-unstyled mb-0" data-replay-events></ul>
                    <p class="text-muted mt-2 mb-0" data-replay-events-note></p>
                </div>
            </div>
        @endif
    </div>
</section>

@unless ($trialFrame ?? false)
    @push('scripts')
        <script src="{{ asset('js/line-replay.js') }}?v={{ filemtime(public_path('js/line-replay.js')) }}"></script>
    @endpush
@endunless
