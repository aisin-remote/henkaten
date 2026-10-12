@extends('layouts.root.main')

@section('main')
    @php
        $types = ['man' => 'MAN', 'method' => 'METHOD', 'machine' => 'MACHINE', 'material' => 'MATERIAL'];
        $topType = $distribution->sortDesc()->keys()->first();
        $isCurrentMonth = $start->isSameMonth(now());
        $elapsedDays = max(1, $isCurrentMonth ? now()->day : $start->daysInMonth);
        $daily = collect(range(1, $start->daysInMonth))->map(function ($day) use ($dailyCounts, $start) {
            $date = $start->copy()->day($day);
            return ['label' => $day, 'count' => $dailyCounts[$date->toDateString()] ?? 0];
        });
        $dailyPeak = max(1, $daily->max('count'));
    @endphp

    <div class="toolbar">
        <div class="me-auto"><h1>Report</h1><div class="sub">Rekap abnormality bulanan · {{ $origin->name ?? 'Origin' }}</div></div>
        <div class="weekstep">
            <a href="{{ route('dashboard.report', ['originId' => optional($origin)->id, 'month' => $start->copy()->subMonth()->format('Y-m')]) }}" aria-label="Bulan sebelumnya"><i class="ti ti-chevron-left"></i></a>
            <span class="range">{{ $start->translatedFormat('F Y') }}</span>
            <a href="{{ route('dashboard.report', ['originId' => optional($origin)->id, 'month' => $start->copy()->addMonth()->format('Y-m')]) }}" aria-label="Bulan berikutnya"><i class="ti ti-chevron-right"></i></a>
        </div>
        <a href="{{ route('henkaten.export', ['origin_id' => optional($origin)->id, 'start_date' => $start->toDateString(), 'end_date' => $end->toDateString()]) }}" class="btn btn-light"><i class="ti ti-download"></i> Export</a>
    </div>

    <div class="kpis">
        <div class="kpi"><div class="k">Kejadian</div><div class="v">{{ $totalRecords }}</div><div class="d">bulan ini</div></div>
        <div class="kpi"><div class="k">Line terdampak</div><div class="v">{{ $affectedLines }}</div><div class="d">line berbeda</div></div>
        <div class="kpi"><div class="k">Terbanyak</div><div class="v text-warning" style="font-size:24px">{{ $types[$topType] ?? '—' }}</div><div class="d">kategori 4M</div></div>
        <div class="kpi"><div class="k">Rata-rata/hari</div><div class="v">{{ number_format($totalRecords / $elapsedDays, 1, ',', '.') }}</div><div class="d">sampai hari ini</div></div>
    </div>

    <div class="row g-3">
        <div class="col-12 col-xl-7">
            <div class="card h-100">
                <div class="card-header"><h4 class="card-title">Kejadian per hari</h4></div>
                <div class="card-body" style="overflow-x:auto">
                    <div class="chart" style="min-width:680px">
                        @foreach ($daily as $item)
                            <div title="Tanggal {{ $item['label'] }}: {{ $item['count'] }} kejadian">
                                <div class="col" style="height:100%"><i style="height:{{ $item['count'] ? max(6, $item['count'] / $dailyPeak * 100) : 0 }}%"></i></div>
                                <small>{{ $item['label'] }}</small>
                            </div>
                        @endforeach
                    </div>
                </div>
            </div>
        </div>

        <div class="col-12 col-xl-5">
            <div class="card h-100">
                <div class="card-header"><h4 class="card-title">Komposisi 4M</h4></div>
                <div class="card-body d-flex flex-column gap-3">
                    @foreach ($types as $key => $label)
                        @php $count = $distribution[$key] ?? 0; $percent = $totalRecords ? round($count / $totalRecords * 100) : 0; @endphp
                        <div><div class="d-flex justify-content-between mb-1"><span>{{ $label }}</span><b>{{ $percent }}%</b></div><div class="bar"><span style="width:{{ $percent }}%;{{ $key === 'method' ? 'background:var(--c-warn)' : ($key === 'machine' ? 'background:var(--c-ng)' : ($key === 'material' ? 'background:var(--c-live)' : '')) }}"></span></div></div>
                    @endforeach
                    @if (!$totalRecords)
                        <div class="empty py-3"><i class="ti ti-chart-donut-off"></i><p>Belum ada kejadian bulan ini.</p></div>
                    @endif
                </div>
            </div>
        </div>
    </div>

    <div class="card mt-3">
        <div class="card-header"><div><h4 class="card-title">Rincian terbaru</h4><p class="card-subtitle">Maksimal 20 kejadian terakhir bulan ini</p></div></div>
        <div class="table-responsive">
            <table class="table">
                <thead><tr><th>Tanggal</th><th>Line</th><th>Shift</th><th>4M</th><th>Abnormality</th><th>Status</th></tr></thead>
                <tbody>
                    @forelse ($records as $item)
                        <tr>
                            <td class="text-nowrap">{{ \Carbon\Carbon::parse($item->date)->translatedFormat('j M Y, H:i') }}</td>
                            <td><span class="badge bg-light-primary">{{ optional($item->line)->name ?? '—' }}</span></td>
                            <td>{{ optional($item->shift)->name ?? '—' }}</td>
                            <td><span class="badge bg-light-info">{{ $types[strtolower((string) $item->{'4M'})] ?? strtoupper((string) $item->{'4M'}) }}</span></td>
                            <td>{{ $item->abnormality ?: '—' }}</td>
                            <td><span class="badge {{ (string) $item->is_done === '1' ? 'bg-light-success' : 'bg-light-warning' }}">{{ (string) $item->is_done === '1' ? 'Selesai' : 'Proses' }}</span></td>
                        </tr>
                    @empty
                        <tr><td colspan="6"><div class="empty"><i class="ti ti-report-off"></i><p>Belum ada data laporan bulan ini.</p></div></td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
@endsection
