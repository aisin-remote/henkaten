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
            <div class="sub">Riwayat abnormality dan persetujuan LDR, SPV, MGR</div>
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
                <small class="text-muted">{{ number_format($henkatenHistory->total()) }} kejadian · {{ $showAllHistory ? 'Semua data' : $historyPerPage.' data per halaman' }}</small>
            </div>
            <form action="{{ route('henkaten.export') }}" method="GET" class="history-export">
                <input type="date" name="start_date" class="form-control form-control-sm" aria-label="Tanggal mulai" required>
                <input type="date" name="end_date" class="form-control form-control-sm" aria-label="Tanggal akhir" required>
                <input type="hidden" name="origin_id" value="{{ $originId }}">
                <button type="submit" class="btn btn-light btn-sm"><i class="ti ti-file-export"></i> Export</button>
            </form>
        </div>

        <form class="history-filterbar" id="historyFilterForm" method="GET" action="{{ url()->current() }}#history-list">
            <input type="hidden" name="status" id="historyStatus" value="{{ request('status') }}">
            <input type="hidden" name="sort" value="{{ $historySort }}">
            <input type="hidden" name="direction" value="{{ $historyDirection }}">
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
            <input type="date" class="form-control form-control-sm" id="historyDate" name="date" value="{{ request('date') }}" aria-label="Filter tanggal">
            <select class="form-select form-select-sm" id="historyPerPage" name="per_page" aria-label="Jumlah data per halaman">
                @foreach (['10', '25', '50', '100'] as $jumlah)
                    <option value="{{ $jumlah }}" @selected($historyPerPage === $jumlah)>{{ $jumlah }} per halaman</option>
                @endforeach
                <option value="all" @selected($historyPerPage === 'all')>Semua data</option>
            </select>
            <a class="btn btn-light btn-sm" id="historyReset" href="{{ url()->current() }}#history-list"><i class="ti ti-filter-off"></i> Reset</a>
        </form>

        @php
            $historySortUrl = fn($column) => request()->fullUrlWithQuery([
                'sort' => $column,
                'direction' => $historySort === $column && $historyDirection === 'asc' ? 'desc' : 'asc',
                'page' => 1,
            ]).'#history-list';
            $historySortIcon = fn($column) => $historySort !== $column
                ? 'ti-arrows-sort'
                : ($historyDirection === 'asc' ? 'ti-sort-ascending' : 'ti-sort-descending');
            $reviewRecords = collect($henkatenHistory->items());
            if (($linkedIncident ?? null) && !$reviewRecords->contains('id', $linkedIncident->id)) {
                $reviewRecords->push($linkedIncident);
            }
            $historyReviews = $reviewRecords->mapWithKeys(function ($incident) {
                $troubleshoot = $incident->troubleshoot;
                $approval = $incident->getRelation('approval');
                $signed = fn($value) => filled($value) && $value !== '0';
                $steps = collect(['ldr' => 'Leader', 'spv' => 'Supervisor', 'mgr' => 'Manager'])
                    ->map(fn($label, $role) => [
                        'label' => $label, 'name' => $approval?->{$role},
                        'signed' => $signed($approval?->{$role}),
                    ]);
                $nextRole = $troubleshoot ? $steps->search(fn($step) => !$step['signed']) : false;
                $canApprove = $troubleshoot && $nextRole !== false && strtoupper($nextRole) === auth()->user()->role;
                return [$incident->id => [
                    'henkaten' => $incident, 'troubleshoot' => $troubleshoot, 'steps' => $steps,
                    'nextRole' => $nextRole, 'canApprove' => $canApprove,
                    'canHandle' => !$troubleshoot && (string) $incident->is_done !== '1' && in_array(auth()->user()->role, ['JP', 'LDR'], true),
                    'statusText' => !$troubleshoot ? 'Menunggu Troubleshoot' : ($nextRole !== false ? 'Menunggu Approval '.strtoupper($nextRole) : 'Selesai'),
                    'statusClass' => !$troubleshoot ? 'bg-light-danger' : ($nextRole !== false ? 'bg-light-warning' : 'bg-light-success'),
                ]];
            });
        @endphp

        <div class="history-list-toolbar" aria-label="Urutkan riwayat">
            <span class="text-muted">Urutkan</span>
            <a class="history-sort-link {{ $historySort === 'date' ? 'is-active' : '' }}" href="{{ $historySortUrl('date') }}"
                aria-label="Urutkan tanggal {{ $historySort === 'date' && $historyDirection === 'asc' ? 'menurun' : 'menaik' }}">
                Tanggal <i class="ti {{ $historySortIcon('date') }}" aria-hidden="true"></i>
            </a>
            <a class="history-sort-link {{ $historySort === 'status' ? 'is-active' : '' }}" href="{{ $historySortUrl('status') }}"
                aria-label="Urutkan status {{ $historySort === 'status' && $historyDirection === 'asc' ? 'menurun' : 'menaik' }}">
                Status <i class="ti {{ $historySortIcon('status') }}" aria-hidden="true"></i>
            </a>
        </div>
        <div class="history-incident-list" id="history-list">
            @forelse ($henkatenHistory as $henkaten)
                @php($review = $historyReviews[$henkaten->id])
                <article class="history-incident" aria-label="{{ optional($henkaten->line)->name }}: {{ $henkaten->abnormality }}">
                    <div class="history-incident-line">
                        <strong>{{ optional($henkaten->line)->name ?? '—' }}</strong>
                        <small>{{ strtoupper($henkaten->{'4M'} ?? '—') }}</small>
                    </div>
                    <div class="history-incident-copy">
                        @if ($henkaten->case_number)<span class="history-incident-number">{{ $henkaten->case_number }}</span>@endif
                        <p>{{ $henkaten->abnormality }}</p>
                        <div class="history-incident-meta">
                            <time datetime="{{ \Carbon\Carbon::parse($henkaten->date)->toIso8601String() }}">{{ \Carbon\Carbon::parse($henkaten->date)->translatedFormat('j M Y · H:i') }}</time>
                            @if ($henkaten->category)<span>{{ $henkaten->category }}</span>@endif
                            @if ($henkaten->machine_label)<span>{{ $henkaten->machine_label }}</span>@endif
                        </div>
                    </div>
                    <div class="history-incident-actions">
                        <span class="badge {{ $review['statusClass'] }}">{{ $review['statusText'] }}</span>
                        <button type="button" class="btn btn-sm {{ $review['canApprove'] || $review['canHandle'] ? 'btn-primary' : 'btn-light' }}"
                            data-bs-toggle="modal" data-bs-target="#historyReview-{{ $henkaten->id }}" data-history-review="historyReview-{{ $henkaten->id }}" aria-haspopup="dialog"
                            aria-label="{{ $review['canApprove'] ? 'Review' : 'Lihat detail' }} {{ optional($henkaten->line)->name }}">
                            {{ $review['canApprove'] ? 'Review' : 'Detail' }} <i class="ti ti-arrow-up-right" aria-hidden="true"></i>
                        </button>
                    </div>
                </article>
            @empty
                <div class="empty py-4"><i class="ti ti-database-off"></i><p>{{ request('status') === 'mine' ? 'Tidak ada pekerjaan yang menunggu tindakan Anda sesuai filter ini.' : 'Tidak ada riwayat yang sesuai dengan filter.' }}</p></div>
            @endforelse
        </div>
        @if ($henkatenHistory->total())
            <div class="history-table-footer history-list-footer">
                <span class="text-muted">Menampilkan {{ $henkatenHistory->firstItem() }}–{{ $henkatenHistory->lastItem() }} dari {{ number_format($henkatenHistory->total()) }} data</span>
                @unless ($showAllHistory)
                    {{ $henkatenHistory->onEachSide(1)->links('pagination::bootstrap-5') }}
                @endunless
            </div>
        @endif
    </div>

    @foreach ($historyReviews as $review)
        @include('pages.website.partials.history-review-modal', $review)
        @if ($review['canHandle'])
            @include('pages.website.partials.history-troubleshoot-modal', [
                'henkaten' => $review['henkaten'], 'originId' => $originId,
            ])
        @endif
    @endforeach

@endsection

@push('scripts')
    <script>
        $(function() {
            const filterForm = document.getElementById('historyFilterForm');
            window.addEventListener('click', function(event) {
                const trigger = event.target.closest('[data-history-review]');
                if (trigger) window.pastikanModal(trigger.dataset.historyReview);
            }, true);

            $('#historyLine, #historyType, #historyDate, #historyPerPage, #historyAction').on('change', function() {
                filterForm.submit();
            });
            $('[data-history-date]').on('click', function() {
                $('#historyDate').val(this.dataset.historyDate);
                filterForm.submit();
            });
            $('[data-saring]').on('click', function() {
                $('#historyStatus').val(this.dataset.saring);
                $('#historyAction').val('');
                filterForm.submit();
            });
            $(document).on('submit', '.henkatenApproval', function() {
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
                const detailId = @json('historyReview-'.$linkedIncident->id);
                window.pastikanModal(detailId);
                window.openBsModal(detailId);
            @endif
        });
    </script>
@endpush
