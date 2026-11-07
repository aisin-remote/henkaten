@php
    $priority = ['off' => 0, 'running' => 1, 'henkaten' => 2, 'stop' => 3];
    $lineStatus = function ($line) use ($priority) {
        return collect(['man', 'machine', 'method', 'material'])
            ->map(fn($item) => strtolower($line->{'status_'.$item} ?? 'off'))
            ->sortByDesc(fn($status) => $priority[$status] ?? -1)
            ->first() ?? 'off';
    };
    $lineStatuses = $lines->mapWithKeys(fn($line) => [$line->id => $lineStatus($line)]);
    $overall = $lineStatuses->sortByDesc(fn($status) => $priority[$status] ?? -1)->first() ?? 'off';
    $worstLine = $lines->first(fn($line) => $lineStatuses->get($line->id) === $overall);
    $statusLabels = ['running' => 'RUNNING', 'henkaten' => 'HENKATEN', 'stop' => 'STOP', 'off' => 'OFF'];
    $overallLabel = $statusLabels[$overall];
    $shape = ['running' => 'sh-circle', 'henkaten' => 'sh-triangle', 'stop' => 'sh-x', 'off' => 'sh-zzz'];
    $statusClass = ['running' => 'is-run', 'henkaten' => 'is-hen', 'stop' => 'is-stop', 'off' => 'is-off'];
    $m4Statuses = collect(['man', 'machine', 'method', 'material'])->mapWithKeys(function ($item) use ($lines, $priority) {
        $status = $lines
            ->map(fn($line) => strtolower($line->{'status_'.$item} ?? 'off'))
            ->sortByDesc(fn($value) => $priority[$value] ?? -1)
            ->first() ?? 'off';

        return [$item => $status];
    });
    /*
     * Line yang punya model ISO. tersedia() cuma satu stat() per line -- peta
     * nya sendiri (50..350 KB SVG) baru diambil saat modalnya dibuka, satu line
     * sekaligus; lihat skrip di dashboard.blade.php.
     */
    $petaLines = $lines->filter(fn($line) => \App\Services\LineMapLayout::tersedia($line->photo))->values();
    $m4Labels = ['man' => 'Man', 'machine' => 'Machine', 'method' => 'Method', 'material' => 'Material'];
    $m4ProblemLines = collect($m4Labels)->mapWithKeys(function ($label, $item) use ($lines, $active4mProblems) {
        $problemLineIds = $active4mProblems
            ->filter(fn($problem) => strtolower($problem->{'4M'} ?? '') === $item)
            ->pluck('line_id');

        return [$item => $lines->filter(function ($line) use ($item, $problemLineIds) {
            $status = strtolower($line->{'status_'.$item} ?? 'off');

            return in_array($status, ['henkaten', 'stop'], true) || $problemLineIds->contains($line->id);
        })];
    });
@endphp

<div class="panel">
    <div class="hero">
        <div class="hero-main">
            <span class="sh {{ $shape[$overall] }}"></span>
            <div class="hero-word">{{ $overallLabel }}</div>
        </div>
        <div class="hero-where">{{ $worstLine?->name ?? 'Belum ada line' }} · diperbarui {{ now()->format('H:i') }}</div>
    </div>

    <section class="dashboard-m4" aria-labelledby="dashboard-m4-title">
        <div class="dashboard-m4-head">
            <h2 id="dashboard-m4-title">Status 4M </h2>
        </div>
        <div class="dashboard-m4-grid">
            @foreach ($m4Labels as $item => $label)
                @php
                    $itemStatus = $m4Statuses->get($item, 'off');
                    $problemCount = $m4ProblemLines->get($item, collect())->count();
                @endphp
                <button type="button"
                    class="dashboard-m4-item {{ $statusClass[$itemStatus] ?? 'is-off' }}"
                    data-bs-toggle="modal"
                    data-bs-target="#dashboardM4{{ ucfirst($item) }}Modal"
                    aria-label="Lihat detail status {{ $label }}">
                    <span class="dashboard-m4-label">{{ $label }}</span>
                    <span class="dashboard-m4-value">
                        <strong><i class="sh {{ $shape[$itemStatus] ?? 'sh-zzz' }}"></i>{{ $statusLabels[$itemStatus] ?? strtoupper($itemStatus) }}</strong>
                        <i class="ti ti-chevron-right" aria-hidden="true"></i>
                    </span>
                    <small>{{ $problemCount ? $problemCount.' line perlu perhatian' : 'Tidak ada problem aktif' }}</small>
                </button>
            @endforeach
        </div>
    </section>

    <div class="panel-sep"></div>
    <div class="section-head"><h2>Kejadian terakhir</h2><span class="note">2 kejadian terbaru · yang selesai tampil sampai akhir shift</span></div>
    @forelse ($histories as $history)
        @php
            $historyStatus = strtolower($history->status ?? 'henkaten');
            $isStop = $historyStatus === 'stop';
            $duration = \Carbon\Carbon::parse($history->date ?? $history->created_at)->diffForHumans(short: true);
        @endphp
        <div class="d-issue">
            <span class="sh {{ $isStop ? 'sh-x' : 'sh-triangle' }}" style="--s:30px"></span>
            <div class="me-auto"><div class="d-issue-title">{{ strtoupper($historyStatus) }} · {{ $history->line->name ?? '-' }} <span class="badge {{ $history->is_done === '1' ? 'bg-light-success' : 'bg-light-warning' }}">{{ $history->is_done === '1' ? 'Selesai' : 'Belum selesai' }}</span></div><div class="d-issue-sub">{{ $history->{'4M'} ?? '-' }} · {{ $history->abnormality ?? '-' }}</div></div>
            <div class="d-issue-dur">{{ $duration }}</div>
            <a class="btn btn-light btn-sm" href="{{ route('dashboard.line', ['lineId' => $history->line_id, 'originId' => $origin->id]) }}">Lihat</a>
        </div>
    @empty
        <div class="empty py-4"><i class="ti ti-circle-check"></i><p>Belum ada kejadian yang perlu ditampilkan.</p></div>
    @endforelse

    <div class="panel-sep"></div>
    <div class="section-head">
        <h2>Semua line</h2><span class="note">Status 4M dan kesiapan operator</span>
        <div class="line-status-distribution" aria-label="Distribusi status line">
            <span class="line-status-distribution-label">Distribusi status</span>
            <div class="d-counts">
                @foreach (['running', 'henkaten', 'stop', 'off'] as $status)
                    <span><i class="sh {{ $shape[$status] }}" style="--s:12px"></i><b>{{ $lineStatuses->filter(fn($value) => $value === $status)->count() }}</b>{{ $status }}</span>
                @endforeach
            </div>
        </div>
        @if ($petaLines->isNotEmpty())
            <button type="button" class="btn btn-light btn-sm" data-peta-line="{{ $petaLines->first()->id }}"
                data-peta-url="{{ route('dashboard.line', ['lineId' => $petaLines->first()->id, 'originId' => $origin->id]) }}">
                <i class="ti ti-map-2"></i> Peta area
            </button>
        @endif
        <div class="car-nav"><button type="button" data-car="-1" aria-label="Sebelumnya"><i class="ti ti-chevron-left"></i></button><button type="button" data-car="1" aria-label="Berikutnya"><i class="ti ti-chevron-right"></i></button></div>
    </div>
    <div class="carousel" style="margin-inline:-24px">
        @forelse ($lines as $line)
            @php
                $status = $lineStatuses->get($line->id, 'off');
                $pic = $activePics->firstWhere('line_id', $line->id);
                $mh = $activeMhs->firstWhere('line_id', $line->id);
                $lineAssignments = $activeEmployees->where('line_id', $line->id);
                $lineShifts = $lineAssignments->pluck('shift')->filter()->unique('id');
            @endphp
            <article class="lcard dc-card" id="{{ $line->id }}" tabindex="0">
                <div class="d-flex align-items-center justify-content-between gap-2"><div class="lcard-name">{{ $line->name }}</div><span class="badge {{ $status === 'running' ? 'bg-light-success' : ($status === 'henkaten' ? 'bg-light-warning' : ($status === 'stop' ? 'bg-light-danger' : 'bg-light-secondary')) }}">{{ strtoupper($status) }}</span></div>
                @if ($lineShifts->isNotEmpty())
                    <div class="d-flex flex-wrap gap-1 mt-2">
                        @foreach ($lineShifts as $lineShift)
                            <span class="badge bg-light-info">{{ $lineShift->displayLabel() }}</span>
                        @endforeach
                    </div>
                @endif
                <div class="lcard-marks">
                    @foreach (['man', 'machine', 'method', 'material'] as $item)
                        @php $itemStatus = strtolower($line->{'status_'.$item} ?? 'off'); @endphp
                        <span title="{{ ucfirst($item) }}: {{ $itemStatus }}"><i class="sh {{ $shape[$itemStatus] ?? 'sh-zzz' }}"></i></span>
                    @endforeach
                </div>
                <div class="d-flex justify-content-between gap-2 text-muted" style="font-size:12px"><span>{{ $lineAssignments->count() }} operator</span><span>JP {{ optional($pic?->employee)->name ? explode(' ', $pic->employee->name)[0] : '—' }}</span><span>MH {{ optional($mh?->employee)->name ? explode(' ', $mh->employee->name)[0] : '—' }}</span></div>
                @if ($petaLines->contains('id', $line->id))
                    <button type="button" class="lcard-peta" data-peta-line="{{ $line->id }}"
                        data-peta-url="{{ route('dashboard.line', ['lineId' => $line->id, 'originId' => $origin->id]) }}">
                        <i class="ti ti-map-2"></i> Lihat peta area
                    </button>
                @endif
            </article>
        @empty
            <div class="empty w-100"><i class="ti ti-layout-grid-remove"></i><p>Belum ada line pada origin ini.</p></div>
        @endforelse
    </div>
</div>

@foreach ($m4Labels as $item => $label)
    @php $problemLines = $m4ProblemLines->get($item, collect()); @endphp
    <div class="modal fade" id="dashboardM4{{ ucfirst($item) }}Modal" tabindex="-1"
        aria-labelledby="dashboardM4{{ ucfirst($item) }}ModalTitle" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable">
            <div class="modal-content dashboard-m4-modal">
                <div class="modal-header">
                    <div>
                        <h5 class="modal-title" id="dashboardM4{{ ucfirst($item) }}ModalTitle">Detail {{ $label }}</h5>
                        <small class="text-muted">Line dengan status HENKATEN atau STOP</small>
                    </div>
                    <button class="btn-close" type="button" data-bs-dismiss="modal" aria-label="Tutup"></button>
                </div>
                <div class="modal-body">
                    @forelse ($problemLines as $line)
                        @php
                            $lineItemStatus = strtolower($line->{'status_'.$item} ?? 'off');
                            $lineProblems = $active4mProblems->filter(fn($problem) =>
                                $problem->line_id === $line->id
                                && strtolower($problem->{'4M'} ?? '') === $item
                            );
                        @endphp
                        <article class="dashboard-m4-problem">
                            <div class="dashboard-m4-problem-head">
                                <strong>{{ $line->name }}</strong>
                                <span class="badge {{ $lineItemStatus === 'stop' ? 'bg-light-danger' : 'bg-light-warning' }}">
                                    {{ $statusLabels[$lineItemStatus] ?? strtoupper($lineItemStatus) }}
                                </span>
                            </div>
                            <div class="dashboard-m4-abnormalities">
                                @forelse ($lineProblems as $problem)
                                    <p>
                                        <span>{{ $problem->abnormality ?: 'Abnormality belum diberi keterangan' }}</span>
                                        @if ($problem->is_done === '1')
                                            <span class="badge bg-light-success">Selesai</span>
                                            <small>Status dipertahankan sampai akhir shift.</small>
                                        @endif
                                        @if ($problem->date)
                                            <small>{{ \Carbon\Carbon::parse($problem->date)->translatedFormat('j M, H:i') }}</small>
                                        @endif
                                    </p>
                                @empty
                                    <p><span>Status line masih {{ strtoupper($lineItemStatus) }}, tetapi tidak ada abnormality aktif yang tercatat.</span></p>
                                @endforelse
                            </div>
                            <a class="btn btn-light btn-sm" href="{{ route('dashboard.line', ['lineId' => $line->id, 'originId' => $origin->id]) }}">
                                Lihat detail line <i class="ti ti-arrow-right"></i>
                            </a>
                        </article>
                    @empty
                        <div class="empty py-4">
                            <i class="ti ti-circle-check"></i>
                            <p>Tidak ada problem {{ $label }} yang masih aktif.</p>
                        </div>
                    @endforelse
                </div>
                <div class="modal-footer">
                    <button class="btn btn-light" type="button" data-bs-dismiss="modal">Tutup</button>
                </div>
            </div>
        </div>
    </div>
@endforeach
