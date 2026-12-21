@extends('layouts.root.main')

@push('styles')
    <style>
        .report-bars { display: grid; gap: 14px; }
        .report-bar-row { display: grid; grid-template-columns: minmax(90px, 150px) minmax(80px, 1fr) 42px; align-items: center; gap: 12px; color: var(--c-ink-soft); font-size: 13px; }
        .report-bar-label { min-width: 0; overflow: hidden; color: var(--c-ink-soft); text-overflow: ellipsis; white-space: nowrap; }
        .report-bar-label:hover { color: var(--c-ink); }
        .report-bar-track { height: 10px; overflow: hidden; border-radius: 999px; background: var(--c-surface); }
        .report-bar-fill { display: block; height: 100%; min-width: 3px; border-radius: inherit; background: var(--c-accent); }
        .report-bar-fill.is-warn { background: var(--c-warn); }
        .report-bar-total { color: var(--c-ink); font-weight: 800; text-align: right; }
        .report-panel-title { display: flex; align-items: flex-start; justify-content: space-between; gap: 12px; }
        .report-panel-title small { color: var(--c-ink-muted); }
        .report-daily { display: flex; align-items: flex-end; gap: 7px; min-width: 680px; height: 190px; padding: 8px 0 0; }
        .report-day { display: flex; min-width: 14px; flex: 1 0 14px; height: 100%; flex-direction: column; align-items: center; justify-content: flex-end; gap: 7px; color: var(--c-ink-muted); font-size: 10px; }
        .report-day:hover { color: var(--c-ink); }
        .report-day-track { display: flex; width: 100%; height: calc(100% - 20px); align-items: flex-end; border-radius: 6px 6px 0 0; background: var(--c-surface); }
        .report-day-fill { width: 100%; border-radius: 6px 6px 0 0; background: var(--c-accent); }
        .report-repeat-list { display: grid; gap: 0; }
        .report-repeat { display: flex; align-items: flex-start; justify-content: space-between; gap: 18px; padding: 14px 0; border-bottom: 1px solid var(--c-line); }
        .report-repeat:last-child { border-bottom: 0; }
        .report-repeat-main { min-width: 0; }
        .report-repeat-main strong { display: block; overflow-wrap: anywhere; }
        .report-repeat-main small { display: block; margin-top: 4px; color: var(--c-ink-muted); }
        .report-repeat-count { flex: none; border-radius: 999px; padding: 5px 10px; background: var(--c-warn-soft); color: var(--c-warn); font-size: 12px; font-weight: 800; }
        .report-table-link { color: inherit; text-decoration: none; }
        .report-table-link:hover { color: var(--c-accent); }
        .report-kpis { grid-template-columns: repeat(3, minmax(0, 1fr)); }
        .report-kpis .kpi { min-width: 0; }
        .report-duration-value { font-size: 30px; }
        .report-duration-note { margin: -4px 0 24px; font-size: 12px; color: var(--c-ink-muted); }
        .table.report-case-table > thead > tr > th,
        .table.report-case-table > tbody > tr > td { padding: 12px; }
        .report-case-table > thead > tr > th { white-space: normal; }
        .report-man-metrics { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 18px; padding-bottom: 20px; border-bottom: 1px solid var(--c-line); }
        .report-man-metrics > div + div { border-left: 1px solid var(--c-line); padding-left: 18px; }
        .report-man-metrics small { display: block; color: var(--c-ink-muted); }
        .report-man-value { display: block; margin: 5px 0; font-size: 24px; font-weight: 800; }
        .report-man-ranking { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 24px; padding-top: 20px; }
        .report-man-ranking > section { min-width: 0; }
        .report-man-ranking .table > thead > tr > th, .report-man-ranking .table > tbody > tr > td { padding: 10px 5px; }
        .report-man-ranking td:first-child { overflow-wrap: anywhere; }
        .report-man-ranking th:not(:first-child), .report-man-ranking td:not(:first-child) { text-align: right; white-space: nowrap; }
        @media (max-width: 767.98px) { .report-kpis { grid-template-columns: 1fr; } }
        @media (max-width: 767.98px) {
            .report-man-metrics, .report-man-ranking { grid-template-columns: 1fr; gap: 16px; }
            .report-man-metrics > div + div { border-left: 0; padding-left: 0; border-top: 1px solid var(--c-line); padding-top: 12px; }
        }
        @media (max-width: 575.98px) {
            .report-bar-row { grid-template-columns: minmax(72px, 105px) minmax(60px, 1fr) 30px; gap: 8px; font-size: 12px; }
            .report-repeat { gap: 10px; }
        }
    </style>
@endpush

@section('main')
    @php
        $types = ['man' => 'MAN', 'machine' => 'MACHINE', 'method' => 'METHOD', 'material' => 'MATERIAL'];
        $daily = collect(range(1, $start->daysInMonth))->map(function ($day) use ($dailyCounts, $start) {
            $date = $start->copy()->day($day);
            return ['date' => $date->toDateString(), 'label' => $day, 'count' => (int) ($dailyCounts[$date->toDateString()] ?? 0)];
        });
        $dailyPeak = max(1, (int) $daily->max('count'));
        $max4M = max(1, (int) $pareto4M->max('total'));
        $maxLine = max(1, (int) $paretoLines->max('total'));
        $maxCategory = max(1, (int) $paretoCategories->max('total'));
        $historyUrl = fn ($filters = []) => route('history', ['originId' => $origin->id, 'month' => $start->format('Y-m')] + $filters);
        $durationLabel = fn ($seconds) => $seconds !== null ? number_format($seconds / 3600, 1, ',', '.') . ' jam' : '—';
    @endphp

    <div class="toolbar">
        <div class="me-auto">
            <h1>Analitik Henkaten</h1>
            <div class="sub">Pola kejadian dan waktu penyelesaian · {{ $origin->name }}</div>
        </div>
        <div class="weekstep" aria-label="Pilih bulan laporan">
            <a href="{{ route('dashboard.report', ['originId' => $origin->id, 'month' => $start->copy()->subMonth()->format('Y-m')]) }}" aria-label="Bulan sebelumnya"><i class="ti ti-chevron-left"></i></a>
            <span class="range">{{ $start->translatedFormat('F Y') }}</span>
            <a href="{{ route('dashboard.report', ['originId' => $origin->id, 'month' => $start->copy()->addMonth()->format('Y-m')]) }}" aria-label="Bulan berikutnya"><i class="ti ti-chevron-right"></i></a>
        </div>
        <a href="{{ route('henkaten.export', ['origin_id' => $origin->id, 'start_date' => $start->toDateString(), 'end_date' => $end->toDateString()]) }}" class="btn btn-light"><i class="ti ti-download"></i> Export</a>
    </div>

    <div class="kpis report-kpis">
        <div class="kpi"><div class="k">Total kejadian</div><div class="v">{{ number_format($totalRecords, 0, ',', '.') }}</div><div class="d">pada {{ $start->translatedFormat('F Y') }}</div></div>
        <div class="kpi"><div class="k">Line terdampak</div><div class="v">{{ number_format($affectedLines, 0, ',', '.') }}</div><div class="d">line berbeda</div></div>
        <div class="kpi"><div class="k">Selesai</div><div class="v">{{ number_format($resolvedRecords->count(), 0, ',', '.') }}</div><div class="d">approval selesai</div></div>
    </div>

    <section class="kpis report-kpis" aria-label="Rata-rata durasi tiap tahap">
        @foreach ([
            'handling' => ['Rata-rata hingga penanganan', 'Kejadian → troubleshoot tercatat'],
            'approval' => ['Rata-rata tunggu approval', 'Troubleshoot → approval selesai'],
            'resolution' => ['Rata-rata penyelesaian', 'Kejadian → approval selesai'],
        ] as $stage => [$title, $description])
            @php $metric = $reportDurations['averages'][$stage]; @endphp
            <div class="kpi">
                <div class="k">{{ $title }}</div>
                <div class="v report-duration-value">{{ $metric['hours'] !== null ? number_format($metric['hours'], 1, ',', '.') . ' jam' : '—' }}</div>
                <div class="d">{{ $description }} · {{ $metric['count'] }} kejadian</div>
            </div>
        @endforeach
    </section>
    <p class="report-duration-note">Rata-rata hingga penanganan mencakup kasus yang sudah ditroubleshoot; tunggu approval dan total mencakup kasus dengan approval lengkap. Durasi mengikuti waktu pencatatan troubleshoot dan pembaruan terakhir approval. Waktu kerja perbaikan di lapangan memerlukan pencatatan mulai dan selesai tersendiri.</p>

    <div class="row g-3">
        <div class="col-12 col-xl-6">
            <section class="card h-100">
                <div class="card-header report-panel-title"><div><h4 class="card-title">Pareto 4M</h4><small>Klik kategori untuk melihat riwayatnya</small></div></div>
                <div class="card-body">
                    @if ($pareto4M->isNotEmpty())
                        <div class="report-bars">
                            @foreach ($pareto4M as $item)
                                @php $type = strtolower((string) $item->label); @endphp
                                <div class="report-bar-row">
                                    <a class="report-bar-label" href="{{ $historyUrl(['type' => $type]) }}">{{ $types[$type] ?? strtoupper($type ?: 'LAINNYA') }}</a>
                                    <a class="report-bar-track" href="{{ $historyUrl(['type' => $type]) }}" aria-label="Lihat {{ $item->total }} riwayat {{ $types[$type] ?? $type }}"><span class="report-bar-fill {{ $type === 'method' ? 'is-warn' : '' }}" style="width:{{ max(2, round($item->total / $max4M * 100)) }}%"></span></a>
                                    <span class="report-bar-total">{{ $item->total }}</span>
                                </div>
                            @endforeach
                        </div>
                    @else
                        <div class="empty py-4"><i class="ti ti-chart-bar"></i><p>Belum ada kejadian pada periode ini.</p></div>
                    @endif
                </div>
            </section>
        </div>

        <div class="col-12 col-xl-6">
            <section class="card h-100">
                <div class="card-header report-panel-title"><div><h4 class="card-title">Pareto per line</h4><small>8 line dengan kejadian terbanyak</small></div></div>
                <div class="card-body">
                    @if ($paretoLines->isNotEmpty())
                        <div class="report-bars">
                            @foreach ($paretoLines as $item)
                                <div class="report-bar-row">
                                    <a class="report-bar-label" href="{{ $historyUrl(['line' => $item->line_id]) }}" title="{{ $item->label }}">{{ $item->label }}</a>
                                    <a class="report-bar-track" href="{{ $historyUrl(['line' => $item->line_id]) }}" aria-label="Lihat {{ $item->total }} riwayat di {{ $item->label }}"><span class="report-bar-fill" style="width:{{ max(2, round($item->total / $maxLine * 100)) }}%"></span></a>
                                    <span class="report-bar-total">{{ $item->total }}</span>
                                </div>
                            @endforeach
                        </div>
                    @else
                        <div class="empty py-4"><i class="ti ti-chart-bar"></i><p>Belum ada kejadian pada periode ini.</p></div>
                    @endif
                </div>
            </section>
        </div>

        <div class="col-12 col-xl-6">
            <section class="card h-100">
                <div class="card-header report-panel-title"><div><h4 class="card-title">Pareto kategori</h4><small>Satu kejadian dapat masuk beberapa kategori</small></div></div>
                <div class="card-body">
                    @if ($paretoCategories->isNotEmpty())
                        <div class="report-bars">
                            @foreach ($paretoCategories as $item)
                                <div class="report-bar-row">
                                    <a class="report-bar-label" href="{{ $historyUrl(['category' => $item->label]) }}" title="{{ $item->label }}">{{ $item->label }}</a>
                                    <a class="report-bar-track" href="{{ $historyUrl(['category' => $item->label]) }}" aria-label="Lihat {{ $item->total }} kasus kategori {{ $item->label }}"><span class="report-bar-fill is-warn" style="width:{{ max(2, round($item->total / $maxCategory * 100)) }}%"></span></a>
                                    <span class="report-bar-total">{{ $item->total }}</span>
                                </div>
                            @endforeach
                        </div>
                    @else
                        <div class="empty py-4"><i class="ti ti-chart-bar"></i><p>Belum ada kategori untuk periode ini.</p></div>
                    @endif
                </div>
            </section>
        </div>

        <div class="col-12 col-xl-6">
            <section class="card h-100">
                <div class="card-header report-panel-title"><div><h4 class="card-title">Kejadian per hari</h4><small>Klik tanggal untuk membuka History</small></div></div>
                <div class="card-body" style="overflow-x:auto">
                    <div class="report-daily" role="list" aria-label="Grafik kejadian per tanggal">
                        @foreach ($daily as $item)
                            <a class="report-day" href="{{ $historyUrl(['date' => $item['date']]) }}" role="listitem" title="{{ $item['date'] }} · {{ $item['count'] }} kejadian">
                                <span class="report-day-track"><span class="report-day-fill" style="height:{{ $item['count'] ? max(4, round($item['count'] / $dailyPeak * 100)) : 0 }}%"></span></span>
                                <span>{{ $item['label'] }}</span>
                            </a>
                        @endforeach
                    </div>
                </div>
            </section>
        </div>
    </div>

    <section class="card mt-3 mb-3">
        <div class="card-header report-panel-title">
            <div><h4 class="card-title">Manpower Analytics</h4><small>Pergantian operator dan JP selama bulan terpilih</small></div>
        </div>
        <div class="card-body">
            @php
                $backupDuration = function ($seconds) {
                    if ($seconds > 0 && $seconds < 60) return '< 1 menit';
                    $minutes = intdiv($seconds, 60);
                    $hours = intdiv($minutes, 60);
                    return trim(($hours ? $hours.' jam' : '').($minutes % 60 ? ' '.($minutes % 60).' menit' : '')) ?: '0 menit';
                };
            @endphp
            <div class="report-man-metrics">
                <div><small>Total kasus backup</small><strong class="report-man-value">{{ $manpowerReport['cases'] }}</strong><small>Kasus utama</small></div>
                <div><small>Karyawan backup</small><strong class="report-man-value">{{ $manpowerReport['people'] }}</strong><small>Orang berbeda</small></div>
                <div><small>Total durasi backup</small><strong class="report-man-value">{{ $backupDuration($manpowerReport['seconds']) }}</strong><small>Akumulasi waktu per karyawan</small></div>
            </div>
            <div class="report-man-ranking">
                <section aria-labelledby="man-line-rank">
                    <h5 id="man-line-rank" class="fw-bold mb-2">Line paling sering membutuhkan backup</h5>
                    <table class="table mb-0">
                        <thead><tr><th>Line</th><th>Kasus</th><th>Durasi</th></tr></thead>
                        <tbody>
                            @forelse ($manpowerReport['lines']->take(8) as $item)
                                <tr><td class="fw-semibold">{{ $item['name'] }}</td><td>{{ $item['count'] }}</td><td>{{ $backupDuration($item['seconds']) }}</td></tr>
                            @empty
                                <tr><td colspan="3" class="text-muted text-center py-3">Belum ada backup pada bulan ini.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </section>
                <section aria-labelledby="man-employee-rank">
                    <h5 id="man-employee-rank" class="fw-bold mb-2">Karyawan paling sering menjadi backup</h5>
                    <table class="table mb-0">
                        <thead><tr><th>Karyawan</th><th>Kasus</th><th>Durasi</th></tr></thead>
                        <tbody>
                            @forelse ($manpowerReport['employees']->take(8) as $item)
                                <tr>
                                    <td><span class="fw-semibold">{{ $item['name'] }}</span>@if ($item['npk'])<small class="d-block text-muted">{{ $item['npk'] }}</small>@endif</td>
                                    <td>{{ $item['count'] }}</td><td>{{ $backupDuration($item['seconds']) }}</td>
                                </tr>
                            @empty
                                <tr><td colspan="3" class="text-muted text-center py-3">Belum ada karyawan backup.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </section>
            </div>
            <small class="text-muted d-block mt-3">Berdasarkan kasus dengan periode dan karyawan pengganti tercatat. Durasi dihitung dalam bulan terpilih, termasuk backup aktif hingga laporan dibuka. Dua karyawan backup selama 30 menit dihitung sebagai 1 jam.</small>
        </div>
    </section>

    <section class="card mt-3">
        <div class="card-header report-panel-title"><div><h4 class="card-title">Masalah yang berulang</h4><small>Abnormality sama pada line dan 4M yang sama, minimal dua kali di periode ini</small></div></div>
        <div class="card-body">
            @if ($repeatIssues->isNotEmpty())
                <div class="report-repeat-list">
                    @foreach ($repeatIssues as $issue)
                        <a class="report-table-link report-repeat" href="{{ $historyUrl(['line' => $issue->line_id, 'type' => strtolower((string) $issue->type), 'q' => $issue->abnormality]) }}">
                            <span class="report-repeat-main"><strong>{{ $issue->abnormality }}</strong><small>{{ $issue->line_name }} · {{ $types[strtolower((string) $issue->type)] ?? strtoupper((string) $issue->type) }}</small></span>
                            <span class="report-repeat-count">{{ $issue->total }} kali</span>
                        </a>
                    @endforeach
                </div>
            @else
                <div class="empty py-4"><i class="ti ti-repeat-off"></i><p>Belum ditemukan abnormality berulang pada periode ini.</p></div>
            @endif
        </div>
    </section>

    <section class="card mt-3">
        <div class="card-header report-panel-title"><div><h4 class="card-title">Kejadian terbaru</h4><small>20 kejadian terakhir pada periode terpilih · durasi yang masih menunggu dihitung saat laporan dibuka</small></div></div>
        <div class="table-responsive">
            <table class="table report-case-table">
                <thead><tr><th>Tanggal</th><th>Line</th><th>Shift</th><th>4M</th><th>Abnormality</th><th>Status</th><th>Hingga penanganan</th><th>Tunggu approval</th></tr></thead>
                <tbody>
                    @forelse ($records as $item)
                        @php
                            $statusLabel = \App\Models\Henkaten::reportStatusLabel($item->approval_lengkap, $item->sudah_ditangani);
                            $statusClass = $item->approval_lengkap ? 'bg-light-success' : ($item->sudah_ditangani ? 'bg-light-warning' : 'bg-light-danger');
                            $times = $reportDurations['records'][$item->id];
                        @endphp
                        <tr>
                            <td class="text-nowrap"><a class="report-table-link" href="{{ $historyUrl(['date' => \Carbon\Carbon::parse($item->date)->toDateString()]) }}"><span class="d-block">{{ \Carbon\Carbon::parse($item->date)->translatedFormat('j M Y') }}</span><small class="text-muted">{{ \Carbon\Carbon::parse($item->date)->format('H:i') }}</small></a></td>
                            <td><a class="report-table-link" href="{{ $historyUrl(['line' => $item->line_id]) }}"><span class="badge bg-light-primary">{{ optional($item->line)->name ?? '—' }}</span></a></td>
                            <td>{{ optional($item->shift)->name ?? '—' }}</td>
                            <td><a class="report-table-link" href="{{ $historyUrl(['type' => strtolower((string) $item->{'4M'})]) }}"><span class="badge bg-light-info">{{ $types[strtolower((string) $item->{'4M'})] ?? strtoupper((string) $item->{'4M'}) }}</span></a></td>
                            <td>@if ($item->case_number)<a class="d-block small fw-semibold mb-1" href="{{ route('henkaten.show', $item) }}">{{ $item->case_number }}</a>@endif{{ $item->abnormality ?: '—' }}@if ($item->machine_label)<small class="d-block text-muted mt-1">{{ $item->machine_label }}</small>@endif</td>
                            <td><span class="badge {{ $statusClass }}">{{ $statusLabel }}</span></td>
                            <td class="text-nowrap">{{ $durationLabel($times['handling']) }}</td>
                            <td class="text-nowrap">
                                {{ $durationLabel($times['approval']) }}
                                @if ($times['approval_pending'] && $times['approval'] !== null)
                                    <small class="d-block text-muted">masih menunggu</small>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="8"><div class="empty"><i class="ti ti-report-off"></i><p>Belum ada data laporan pada periode ini.</p></div></td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>
@endsection
