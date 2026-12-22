@extends('layouts.root.main')

@section('main')
    @php
        $peta4M = [
            'man' => ['MAN', 'bg-light-info'],
            'method' => ['METHOD', 'bg-light-warning'],
            'machine' => ['MACHINE', 'bg-light-danger'],
            'material' => ['MATERIAL', 'bg-light-success'],
        ];

        $kategori4M = fn($h) => strtolower((string) $h->{'4M'});
        $historyRole = auth()->user()->role;
        $canQuality = auth()->user()->canApproveQuality();
        $approvalLabel = match ($historyRole) {
            'JP' => 'JP / Mengetahui',
            'LDR' => 'Leader',
            'SPV' => 'Supervisor',
            'MGR' => 'Manager',
            default => null,
        };
        $approvalField = strtolower($historyRole);
        $signed = fn ($value) => filled($value) && $value !== '0';
        $waitingFor = function ($approval) use ($historyRole, $signed) {
            if (! $approval) {
                return $historyRole === 'JP' ? null : 'JP';
            }
            if ($approval->is_legacy) {
                return match (true) {
                    $historyRole === 'JP' => 'LEGACY',
                    in_array($historyRole, ['SPV', 'MGR'], true) && ! $signed($approval->ldr) => 'LDR',
                    $historyRole === 'MGR' && ! $signed($approval->spv) => 'SPV',
                    default => null,
                };
            }

            // Kasus baru: JP approve duluan; LDR/SPV/MGR "Mengetahui" independen (tidak saling menunggu)
            return $historyRole !== 'JP' && ! $signed($approval->jp) ? 'JP' : null;
        };
        $canApprove = fn ($incident) => $approvalLabel && $incident->troubleshoot
            && ! $signed($incident->getRelation('approval')?->{$approvalField})
            && ! $waitingFor($incident->getRelation('approval'));

        $sebaran = $historyDistribution;
        $terbanyak = $sebaran->keys()->first();

        // 14 hari terakhir untuk grafik batang
        $harian = collect(range(13, 0))->map(function ($mundur) use ($recentHistory) {
            $tgl = \Carbon\Carbon::today()->subDays($mundur);
            $kejadian = $recentHistory->filter(fn($h) => \Carbon\Carbon::parse($h->date)->isSameDay($tgl));

            return [
                'label' => $tgl->translatedFormat('j M'),
                'tanggal' => $tgl->translatedFormat('j F Y'),
                'value' => $tgl->toDateString(),
                'henkaten' => $kejadian->filter(fn($h) => strtolower((string) $h->status) === 'henkaten')->count(),
                'stop' => $kejadian->filter(fn($h) => strtolower((string) $h->status) === 'stop')->count(),
                'jumlah' => $kejadian->count(),
            ];
        });
        $puncak = max(1, $harian->max('jumlah'));
    @endphp

    <div class="toolbar">
        <div class="me-auto">
            <h1>History &amp; Approval</h1>
            <div class="sub">Riwayat abnormality, Quality Inspection, Approval JP &amp; Mengetahui (LDR/SPV/MGR)</div>
        </div>

        <div class="search">
            <i class="ti ti-search"></i>
            <input type="search" class="form-control form-control-sm" name="q" form="historyFilterForm"
                value="{{ request('q') }}"
                placeholder="Cari nomor kasus, mesin, line, atau abnormality..." aria-label="Cari riwayat">
        </div>

        <div class="seg" role="group" aria-label="Saring status">
            <button type="button" class="{{ request('status') === 'mine' ? 'on' : '' }}" data-saring="mine">Perlu tindakan saya <span class="badge bg-light-warning">{{ $myActionTotal }}</span></button>
            <button type="button" class="{{ request('status') ? '' : 'on' }}" data-saring="">Semua</button>
            <button type="button" class="{{ request('status') === 'belum' ? 'on' : '' }}" data-saring="belum">Belum selesai</button>
            <button type="button" class="{{ request('status') === 'approval' ? 'on' : '' }}" data-saring="approval">Menunggu approval</button>
            <button type="button" class="{{ request('status') === 'quality_pending' ? 'on' : '' }}" data-saring="quality_pending">Perlu Quality <span class="badge bg-light-warning">{{ $qualityPendingTotal }}</span></button>
            <button type="button" class="{{ request('status') === 'plant_only' ? 'on' : '' }}" data-saring="plant_only">Internal Only <span class="badge bg-light-danger">{{ $plantOnlyTotal }}</span></button>
        </div>
    </div>

    <div class="kpis">
        <div class="kpi">
            <div class="k">Kejadian</div>
            <div class="v">{{ number_format($historyTotal) }}</div>
            <div class="d">seluruh riwayat</div>
        </div>
        <div class="kpi">
            <div class="k">Bulan ini</div>
            <div class="v">{{ number_format($historyMonthTotal) }}</div>
            <div class="d">{{ \Carbon\Carbon::now()->translatedFormat('F Y') }}</div>
        </div>
        <div class="kpi">
            <div class="k">Belum selesai</div>
            <div class="v {{ $historyUnfinishedTotal ? 'text-warning' : '' }}">{{ number_format($historyUnfinishedTotal) }}</div>
            <div class="d">menunggu troubleshoot</div>
        </div>
        <div class="kpi">
            <div class="k">Terbanyak</div>
            <div class="v" style="font-size:24px">
                {{ $terbanyak && isset($peta4M[$terbanyak]) ? $peta4M[$terbanyak][0] : '—' }}
            </div>
            <div class="d">kategori paling sering</div>
        </div>
    </div>

    <div class="row g-3">
        <div class="col-12 col-xl-7">
            <div class="card h-100">
                <div class="card-header">
                    <div>
                        <h4 class="card-title">Kejadian 14 hari terakhir</h4>
                        <p class="card-subtitle">Total HENKATEN dan STOP berdasarkan tanggal kejadian · klik batang untuk melihat rinciannya</p>
                    </div>
                    <div class="history-chart-legend" aria-label="Legenda grafik">
                        <span><i class="is-henkaten"></i> Henkaten</span>
                        <span><i class="is-stop"></i> Stop</span>
                    </div>
                </div>
                <div class="card-body">
                    <div class="history-chart-scroll">
                        <div class="chart history-chart" aria-label="Grafik kejadian Henkaten dan Stop selama 14 hari terakhir">
                            @foreach ($harian as $h)
                                <button type="button" class="history-chart-day {{ request('date') === $h['value'] ? 'active' : '' }}" data-history-date="{{ $h['value'] }}"
                                    title="{{ $h['tanggal'] }}: {{ $h['jumlah'] }} kejadian ({{ $h['henkaten'] }} Henkaten, {{ $h['stop'] }} Stop)"
                                    aria-label="{{ $h['tanggal'] }}, {{ $h['jumlah'] }} kejadian: {{ $h['henkaten'] }} Henkaten dan {{ $h['stop'] }} Stop"
                                    aria-pressed="{{ request('date') === $h['value'] ? 'true' : 'false' }}" @disabled($h['jumlah'] === 0)>
                                    <strong class="history-chart-value">{{ $h['jumlah'] }}</strong>
                                    <span class="history-chart-track" aria-hidden="true">
                                        @if ($h['henkaten'])
                                            <span class="history-chart-segment is-henkaten" style="height:{{ ($h['henkaten'] / $puncak) * 100 }}%"></span>
                                        @endif
                                        @if ($h['stop'])
                                            <span class="history-chart-segment is-stop" style="height:{{ ($h['stop'] / $puncak) * 100 }}%"></span>
                                        @endif
                                    </span>
                                    <small>{{ $h['label'] }}</small>
                                </button>
                            @endforeach
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <div class="col-12 col-xl-5">
            <div class="card h-100">
                <div class="card-header">
                    <h4 class="card-title">Komposisi 4M</h4>
                </div>
                <div class="card-body">
                    @forelse ($sebaran as $kunci => $jumlah)
                        @php
                            $persen = $historyTotal ? round(($jumlah / $historyTotal) * 100) : 0;
                            $warna = ['man' => 'var(--c-live)', 'method' => 'var(--c-warn)', 'machine' => 'var(--c-ng)', 'material' => 'var(--c-ok)'][$kunci] ?? 'var(--c-ink-muted)';
                        @endphp
                        <div class="mb-3">
                            <div class="d-flex justify-content-between mb-1">
                                <span>{{ $peta4M[$kunci][0] ?? strtoupper($kunci) }}</span>
                                <b>{{ $persen }}%</b>
                            </div>
                            <div class="bar"><span style="width:{{ $persen }}%;background:{{ $warna }}"></span></div>
                        </div>
                    @empty
                        <p class="text-muted mb-0">Belum ada data.</p>
                    @endforelse
                </div>
            </div>
        </div>
    </div>

    <div class="card mt-3 history-card">
        <div class="card-header">
            <div>
                <h4 class="card-title">Rincian history</h4>
                <small class="text-muted">{{ number_format($henkatenHistory->total()) }} kejadian
                    @if ($historyMonth ?? null) · {{ \Carbon\Carbon::parse($historyMonth.'-01')->translatedFormat('F Y') }}@endif
                </small>
            </div>
            <form action="{{ route('henkaten.export') }}" method="GET" class="history-export">
                <input type="date" name="start_date" class="form-control form-control-sm" aria-label="Tanggal mulai" required>
                <input type="date" name="end_date" class="form-control form-control-sm" aria-label="Tanggal akhir" required>
                <input type="hidden" name="origin_id" value="{{ $originId }}">
                <button type="submit" class="btn btn-light btn-sm"><i class="ti ti-file-export"></i> Export</button>
            </form>
        </div>

        @if ($errors->has('start_date') || $errors->has('end_date'))
            <p class="text-danger mb-0 px-3 pt-2" role="alert">{{ $errors->first('start_date') ?: $errors->first('end_date') }}</p>
        @endif

        <form class="history-filterbar" id="historyFilterForm" method="GET" action="{{ url()->current() }}#history-list">
            <input type="hidden" name="status" id="historyStatus" value="{{ request('status') }}">
            @if(request('status') === 'mine')
                <select class="form-select form-select-sm" id="historyAction" name="action" aria-label="Filter tindakan saya">
                    <option value="">Semua tindakan saya</option>
                    <option value="troubleshoot" @selected(request('action') === 'troubleshoot')>Menunggu troubleshoot</option>
                    <option value="approval" @selected(request('action') === 'approval')>Menunggu approval</option>
                </select>
            @endif
            <select class="form-select form-select-sm" id="historyLine" name="line" aria-label="Filter line">
                <option value="">Semua line</option>
                @foreach ($lines as $line)
                    <option value="{{ $line->id }}" @selected(request('line') === $line->id)>{{ $line->name }}</option>
                @endforeach
            </select>
            <select class="form-select form-select-sm" id="historyType" name="type" aria-label="Filter 4M">
                <option value="">Semua 4M</option>
                @foreach (['man', 'method', 'material', 'machine'] as $type)
                    <option value="{{ $type }}" @selected(request('type') === $type)>{{ strtoupper($type) }}</option>
                @endforeach
            </select>
            <select class="form-select form-select-sm" id="historyCategory" name="category" aria-label="Filter kategori">
                <option value="">Semua kategori</option>
                @foreach (\App\Models\Henkaten::CATEGORIES as $category)
                    <option value="{{ $category }}" @selected(($historyCategory ?? null) === $category)>{{ $category }}</option>
                @endforeach
            </select>
            <input type="month" class="form-control form-control-sm" id="historyMonth" name="month" value="{{ $historyMonth ?? '' }}" aria-label="Filter bulan">
            <input type="date" class="form-control form-control-sm" id="historyDate" name="date" value="{{ request('date') }}" aria-label="Filter tanggal">
            <select class="form-select form-select-sm" id="historyPerPage" name="per_page" aria-label="Jumlah data per halaman">
                @foreach (['10', '25', '50', '100'] as $jumlah)
                    <option value="{{ $jumlah }}" @selected($historyPerPage === $jumlah)>{{ $jumlah }} per halaman</option>
                @endforeach
                <option value="all" @selected($historyPerPage === 'all')>Semua data</option>
            </select>
            <a class="btn btn-light btn-sm" id="historyReset" href="{{ url()->current() }}#history-list"><i class="ti ti-filter-off"></i> Reset</a>
        </form>

        <div class="history-table-wrap" id="history-list">
            @php
                $historySortUrl = fn($column) => request()->fullUrlWithQuery([
                    'sort' => $column,
                    'direction' => $historySort === $column && $historyDirection === 'asc' ? 'desc' : 'asc',
                    'page' => 1,
                ]).'#history-list';
                $historySortIcon = fn($column) => $historySort !== $column
                    ? 'ti-arrows-sort'
                    : ($historyDirection === 'asc' ? 'ti-sort-ascending' : 'ti-sort-descending');
            @endphp
            <table class="table history-detail-table" id="tabelHistory">
                <thead>
                    <tr>
                        <th rowspan="2" class="align-middle history-sticky" aria-sort="{{ $historySort === 'date' ? ($historyDirection === 'asc' ? 'ascending' : 'descending') : 'none' }}">
                            <a class="history-sort-link" href="{{ $historySortUrl('date') }}" title="Urutkan tanggal">
                                Tanggal <i class="ti {{ $historySortIcon('date') }}" aria-hidden="true"></i>
                            </a>
                        </th>
                        <th rowspan="2" class="align-middle">Tipe</th>
                        <th rowspan="2" class="align-middle">Line</th>
                        <th rowspan="2" class="align-middle">Waktu</th>
                        <th rowspan="2" class="align-middle">Abnormality</th>
                        <th rowspan="2" class="align-middle">Dokumen Henkaten</th>
                        <th rowspan="2" class="align-middle">Kategori</th>
                        <th rowspan="2" class="align-middle">Tabel No.</th>
                        <th rowspan="2" class="align-middle">Troubleshoot</th>
                        <th rowspan="2" class="align-middle">Dokumen Troubleshoot</th>
                        <th rowspan="2" class="align-middle">Waktu Troubleshoot</th>
                        <th rowspan="2" class="align-middle" aria-sort="{{ $historySort === 'status' ? ($historyDirection === 'asc' ? 'ascending' : 'descending') : 'none' }}">
                            <a class="history-sort-link" href="{{ $historySortUrl('status') }}" title="Urutkan status">
                                Status <i class="ti {{ $historySortIcon('status') }}" aria-hidden="true"></i>
                            </a>
                        </th>
                        <th class="text-center">Safety</th>
                        <th colspan="5" class="text-center">Quality Inspection</th>
                        <th rowspan="2" class="align-middle">Dikerjakan oleh</th>
                        @if ($approvalLabel)
                            <th rowspan="2" scope="col" class="align-middle text-center history-approval">Approval <span>{{ $approvalLabel }}</span></th>
                        @endif
                    </tr>
                    <tr>
                        <th>Result Check</th>
                        <th>Report Abnormality</th>
                        <th>Part</th>
                        <th>Before</th>
                        <th>After</th>
                        <th>Status Quality</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($henkatenHistory as $henkaten)
                        @php
                            $troubleshoot = $henkaten->troubleshoot;
                            $approval = $henkaten->getRelation('approval');
                            $quality = $henkaten->qualitySummary();
                            $isLegacy = (bool) $approval?->is_legacy;
                            $opApproved = $approval?->isOperationallyApproved() ?? false;
                            $statusText = !$troubleshoot ? 'Menunggu Troubleshoot' : ($opApproved ? 'Solved' : 'Pending Approval');
                            $statusClass = !$troubleshoot ? 'bg-light-danger' : ($opApproved ? 'bg-light-success' : 'bg-light-warning');
                            if (request('status') === 'mine' && $troubleshoot) {
                                $statusText = $isLegacy ? 'Menunggu Approval ' . $historyRole : ($historyRole === 'JP' ? 'Perlu Aksi JP' : 'Mengetahui ' . $historyRole);
                                $statusClass = 'bg-light-warning';
                            }
                            $qBadgeClass = match ($quality['state']) {
                                'approved' => 'bg-light-success text-success',
                                'ng_hold' => 'bg-light-danger text-danger',
                                'legacy' => 'bg-light-secondary text-secondary',
                                default => 'bg-light-warning text-warning',
                            };
                        @endphp
                        <tr>
                            <td class="text-nowrap history-sticky">{{ \Carbon\Carbon::parse($henkaten->date)->format('Y-m-d') }}</td>
                            <td><span class="badge {{ $peta4M[$kategori4M($henkaten)][1] ?? 'bg-light-secondary' }}">{{ strtoupper($henkaten->{'4M'} ?? '-') }}</span></td>
                            <td><b>{{ optional($henkaten->line)->name ?? '-' }}</b></td>
                            <td class="text-nowrap">{{ \Carbon\Carbon::parse($henkaten->date)->format('H:i:s') }}</td>
                            <td class="history-copy">
                                @if ($henkaten->case_number)<a class="d-block fw-semibold mb-1" href="{{ route('henkaten.show', $henkaten) }}">{{ $henkaten->case_number }}</a>@endif
                                {{ $henkaten->abnormality }}
                                @if ($henkaten->machine_label)<small class="d-block text-muted mt-1">{{ $henkaten->machine_label }}</small>@endif
                            </td>
                            <td class="text-center">
                                @if ($henkaten->photo)
                                    <a class="btn btn-light btn-sm" href="{{ asset('uploads/ts_henkaten/'.$henkaten->photo) }}" data-attachment="{{ $henkaten->photo }}" target="_blank" rel="noopener"><i class="ti ti-eye"></i> Lihat</a>
                                @else
                                    <span class="text-muted">Tidak ada</span>
                                @endif
                            </td>
                            <td>{{ $henkaten->category ?: '—' }}</td>
                            <td class="text-center">{{ $henkaten->table_numbers ?: '—' }}</td>
                            <td class="history-copy">{{ $troubleshoot?->troubleshoot ?: 'N/A' }}</td>
                            <td class="text-center">
                                @if ($troubleshoot?->photo)
                                    <a class="btn btn-light btn-sm" href="{{ asset('uploads/ts_henkaten/'.$troubleshoot->photo) }}" data-attachment="{{ $troubleshoot->photo }}" target="_blank" rel="noopener"><i class="ti ti-eye"></i> Lihat</a>
                                @else
                                    <span class="text-muted">N/A</span>
                                @endif
                            </td>
                            <td class="text-nowrap">{{ $troubleshoot ? \Carbon\Carbon::parse($troubleshoot->created_at)->format('Y-m-d H:i:s') : 'N/A' }}</td>
                            <td class="text-nowrap">
                                @if ($troubleshoot)
                                    <span class="badge {{ $statusClass }}">{{ $statusText }}</span>
                                @else
                                    <button type="button" class="btn btn-primary btn-sm"
                                        data-bs-toggle="modal" data-bs-target="#historyTroubleshoot-{{ $henkaten->id }}">
                                        <i class="ti ti-tool"></i> Tangani
                                    </button>
                                @endif
                            </td>
                            <td class="text-center">{{ $troubleshoot?->result_check ? strtoupper($troubleshoot->result_check) : 'N/A' }}</td>
                            <td>{{ $quality['inspection_report'] ?: 'N/A' }}</td>
                            <td>{{ $quality['part'] ?: 'N/A' }}</td>
                            <td class="text-center">{{ $quality['before_treatment'] ? strtoupper($quality['before_treatment']) : 'N/A' }}</td>
                            <td class="text-center">{{ $quality['after_treatment'] ? strtoupper($quality['after_treatment']) : 'N/A' }}</td>
                            <td class="text-center">
                                @php $hasQualityDraft = $quality['source'] === 'quality_table' && $quality['state'] === 'pending'; @endphp
                                <span class="badge {{ $qBadgeClass }} mb-1">{{ $quality['badge_label'] }}</span>
                                @if ($hasQualityDraft)
                                    <div><span class="badge bg-light-secondary text-secondary mb-1">Draft tersimpan</span></div>
                                @endif
                                @if ($canQuality && ! $isLegacy)
                                    <div class="mt-1">
                                        <button type="button" class="btn btn-outline-primary btn-sm"
                                            data-bs-toggle="modal" data-bs-target="#qualityInspection-{{ $henkaten->id }}">
                                            <i class="ti ti-shield-check"></i> {{ $hasQualityDraft ? 'Lanjutkan Draft' : ($quality['state'] === 'pending' ? 'Isi Quality' : 'Ubah Quality') }}
                                        </button>
                                    </div>
                                @endif
                            </td>
                            <td>{{ optional($troubleshoot?->employee)->name ?? $troubleshoot?->done_by ?? 'N/A' }}</td>
                            @if ($approvalLabel)
                                @php
                                    $approver = $approval?->{$approvalField};
                                    $pendingRole = $waitingFor($approval);
                                    $isAckFlow = ! $isLegacy && $historyRole !== 'JP';
                                @endphp
                                <td class="text-center history-approval">
                                    @if (!$troubleshoot)
                                        <span class="text-muted">N/A</span>
                                    @elseif ($signed($approver))
                                        <span class="badge bg-light-success approval-state" title="{{ $isAckFlow ? 'Mengetahui' : 'Approved' }} by {{ $approver }}">
                                            <i class="ti ti-check"></i> {{ $isAckFlow ? 'Mengetahui' : 'Approved' }}
                                        </span>
                                    @elseif ($pendingRole === 'LEGACY')
                                        <span class="badge bg-light-secondary approval-state">Legacy</span>
                                    @elseif ($pendingRole)
                                        <span class="badge bg-light-secondary approval-state">
                                            <i class="ti ti-clock"></i> Waiting {{ $pendingRole }}
                                        </span>
                                    @else
                                        @if (!$isLegacy && $approval?->approved_without_quality && $historyRole === 'MGR')
                                            <div class="mb-1"><span class="badge bg-light-danger text-danger">Eskalasi Quality</span></div>
                                        @endif
                                        <button class="btn btn-primary btn-sm approval-state" type="button" data-bs-toggle="modal" data-bs-target="#{{ $henkaten->id }}Approve">
                                            <i class="ti ti-check"></i> {{ $isAckFlow ? 'Mengetahui' : 'Approve' }}
                                        </button>
                                    @endif
                                </td>
                            @endif
                        </tr>
                    @empty
                        <tr>
                            <td colspan="{{ $approvalLabel ? 20 : 19 }}">
                                <div class="empty py-4"><i class="ti ti-database-off"></i><p>{{ request('status') === 'mine' ? 'Tidak ada pekerjaan yang menunggu tindakan Anda sesuai filter ini.' : 'Tidak ada riwayat yang sesuai dengan filter.' }}</p></div>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
            @if ($henkatenHistory->total())
                <div class="history-table-footer">
                    <span class="text-muted">Menampilkan {{ $henkatenHistory->firstItem() }}–{{ $henkatenHistory->lastItem() }} dari {{ number_format($henkatenHistory->total()) }} data</span>
                    @unless ($showAllHistory)
                        {{ $henkatenHistory->onEachSide(1)->links('pagination::bootstrap-5') }}
                    @endunless
                </div>
            @endif
        </div>
    </div>

    @foreach (($linkedIncident ?? null) ? collect([$linkedIncident]) : $henkatenHistory as $henkaten)
        @if (!$henkaten->troubleshoot)
            @include('pages.website.partials.history-troubleshoot-modal', [
                'henkaten' => $henkaten,
                'originId' => $originId,
            ])
        @endif

        @if ($canQuality && ! $henkaten->getRelation('approval')?->is_legacy)
            @include('pages.website.partials.quality-inspection-modal', ['henkaten' => $henkaten])
        @endif

        @continue(!$canApprove($henkaten))
        @php
            $mApproval = $henkaten->getRelation('approval');
            $mLegacy = (bool) $mApproval?->is_legacy;
            $mAckFlow = ! $mLegacy && $historyRole !== 'JP';
            $mQuality = $henkaten->qualitySummary();
            $mOrigin = mb_strtoupper(trim((string) ($mQuality['origin_name'] ?? 'PLANT')));
        @endphp
        <div class="modal fade" id="{{ $henkaten->id }}Approve" tabindex="-1" aria-hidden="true">
            <div class="modal-dialog modal-dialog-centered">
                <form action="{{ route('dashboard.troubleshootApproval') }}" method="POST" class="modal-content henkatenApproval">
                    @csrf
                    <input type="hidden" name="origin" class="origin-approval" value="{{ $originId }}">
                    <input type="hidden" name="henkaten_id" value="{{ $henkaten->id }}">
                    <input type="hidden" name="line" value="{{ $henkaten->line_id }}">
                    <input type="hidden" name="4M" value="{{ $henkaten->{'4M'} }}">
                    <input type="hidden" name="status" value="{{ $henkaten->status }}">
                    <div class="modal-header">
                        <h5 class="modal-title">{{ $mAckFlow ? 'Konfirmasi Mengetahui' : 'Konfirmasi approval' }}</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
                    </div>
                    <div class="modal-body">
                        @if ($mAckFlow)
                            Tandai bahwa Anda telah <strong>mengetahui</strong> penanganan kasus Henkaten ini?
                        @elseif (!$mLegacy && $historyRole === 'JP' && $mQuality['state'] === 'pending')
                            <div class="alert alert-warning small mb-3">
                                <i class="ti ti-alert-triangle me-1"></i>
                                <strong>Quality belum approve!</strong> Jika Anda lanjut approve sekarang, judgement dibatasi <strong>INTERNAL {{ $mOrigin }} ONLY</strong> dan notifikasi eskalasi otomatis dikirim ke Manager.
                            </div>
                            Yakin tetap menyetujui penanganan henkaten ini tanpa menunggu Quality/Manager?
                        @else
                            Yakin ingin menyetujui penanganan henkaten ini?
                        @endif
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-light" data-bs-dismiss="modal">Batal</button>
                        <button type="submit" class="btn btn-primary approveSubmitButton">
                            <span class="spinner-border spinner-border-sm d-none" aria-hidden="true"></span>
                            <span class="button-text">{{ $mAckFlow ? 'Mengetahui' : 'Approve' }}</span>
                        </button>
                    </div>
                </form>
            </div>
        </div>

    @endforeach

    @if ($linkedIncident ?? null)
        @php
            $linkedApproval = $linkedIncident->getRelation('approval');
            $linkedIsLegacy = (bool) $linkedApproval?->is_legacy;
            $linkedComplete = $linkedIsLegacy
                ? match ($linkedApproval?->status) {
                    'Leader' => $signed($linkedApproval->ldr),
                    'Supervisor' => $signed($linkedApproval->ldr) && $signed($linkedApproval->spv),
                    'Manager' => $signed($linkedApproval->ldr) && $signed($linkedApproval->spv) && $signed($linkedApproval->mgr),
                    default => false,
                }
                : $signed($linkedApproval?->jp);
            $canHandleLinked = !$linkedIncident->troubleshoot && in_array($historyRole, ['JP', 'LDR'], true);
            $canApproveLinked = $canApprove($linkedIncident) && ($linkedIsLegacy ? !$linkedComplete : true);
            $linkedActionLabel = $canHandleLinked ? 'Tangani' : (!$linkedIsLegacy && $historyRole !== 'JP' ? 'Mengetahui' : 'Approve');
        @endphp
        @include('pages.website.partials.henkaten-detail-modal', [
            'henkaten' => $linkedIncident, 'namaLine' => $linkedIncident->line->name,
            'approvalRecord' => $linkedApproval, 'showTimeline' => true,
            'detailActionTarget' => $canHandleLinked ? 'historyTroubleshoot-'.$linkedIncident->id : ($canApproveLinked ? $linkedIncident->id.'Approve' : null),
            'detailActionLabel' => $linkedActionLabel,
        ])
    @endif
@endsection

@push('scripts')
    <script src="{{ asset('js/henkaten-photo-upload.js') }}?v={{ filemtime(public_path('js/henkaten-photo-upload.js')) }}"></script>
    <script>
        $(function() {
            const filterForm = document.getElementById('historyFilterForm');

            const month = document.getElementById('historyMonth');
            const date = document.getElementById('historyDate');
            const conflictingDates = () => month.value && date.value && !date.value.startsWith(month.value + '-');

            $('#historyLine, #historyType, #historyCategory, #historyMonth, #historyDate, #historyPerPage, #historyAction').on('change', function() {
                if (conflictingDates()) {
                    if (this === month) date.value = '';
                    if (this === date) month.value = '';
                }
                filterForm.submit();
            });
            $('[data-history-date]').on('click', function() {
                date.value = this.dataset.historyDate;
                if (conflictingDates()) month.value = '';
                filterForm.submit();
            });
            $('[data-saring]').on('click', function() {
                $('#historyStatus').val(this.dataset.saring);
                $('#historyAction').val('');
                filterForm.submit();
            });
            $('.henkatenApproval').on('submit', function() {
                $(this).find('.approveSubmitButton').prop('disabled', true).find('.spinner-border').removeClass('d-none');
                $(this).find('.button-text').text('Memproses...');
            });
            $('.historyTroubleshoot').on('submit', function() {
                $(this).find('.troubleshootSubmitButton').prop('disabled', true).find('.spinner-border').removeClass('d-none');
                $(this).find('.button-text').text('Menyimpan...');
            });

            @if ($errors->any() && old('history_henkaten_id'))
                const failedModal = document.getElementById(@json('historyTroubleshoot-' . old('history_henkaten_id')));
                if (failedModal) bootstrap.Modal.getOrCreateInstance(failedModal).show();
            @elseif ($linkedIncident ?? null)
                const detailId = @json($linkedIncident->id.'Detail');
                window.pastikanModal(detailId);
                window.openBsModal(detailId);
            @endif
        });
    </script>
@endpush
