@extends('layouts.root.main')

@section('main')
    @php
        $priority = ['off' => 0, 'running' => 1, 'henkaten' => 2, 'stop' => 3];
        $statusMeta = [
            'running' => ['label' => 'RUNNING', 'class' => 'is-running'],
            'henkaten' => ['label' => 'HENKATEN', 'class' => 'is-henkaten'],
            'stop' => ['label' => 'STOP', 'class' => 'is-stop'],
            'off' => ['label' => 'OFF', 'class' => 'is-off'],
        ];

        $resolveStatus = function ($line) use ($priority) {
            return collect(['man', 'method', 'machine', 'material'])
                ->map(fn ($type) => strtolower((string) $line->{'status_' . $type}))
                ->filter(fn ($status) => array_key_exists($status, $priority))
                ->sortByDesc(fn ($status) => $priority[$status])
                ->first() ?? 'off';
        };

        $statuses = $lines->mapWithKeys(fn ($line) => [$line->id => $resolveStatus($line)]);
        $statusType = fn ($line, $status) => collect(['man', 'method', 'machine', 'material'])
            ->first(fn ($type) => strtolower((string) $line->{'status_' . $type}) === $status);
        $counts = $statuses->countBy();
        $sortedLines = $lines->sort(function ($left, $right) use ($statuses, $priority) {
            $byStatus = $priority[$statuses[$right->id]] <=> $priority[$statuses[$left->id]];
            return $byStatus ?: strnatcasecmp($left->name, $right->name);
        })->values();
        $priorityLine = $sortedLines->first(fn ($line) => $priority[$statuses[$line->id]] >= 2);
        $priorityStatus = $priorityLine ? $statuses[$priorityLine->id] : 'running';
        $priorityProblem = $priorityLine ? $activeProblems->get($priorityLine->id) : null;
        $priorityType = $priorityLine ? $statusType($priorityLine, $priorityStatus) : null;
        $currentShiftName = $currentShift?->name ?? 'Tidak ada shift';
    @endphp

    <section class="line-tv" id="lineTv" data-rotate-seconds="15" data-refresh-seconds="60">
        <header class="line-tv-head">
            <div class="line-tv-title">
                <span class="line-tv-kicker">LIVE FLOOR STATUS</span>
                <h1>{{ strtoupper($lineGroups ?? 'LINE MONITOR') }}</h1>
                <p>Status seluruh line diperbarui otomatis</p>
            </div>

            <div class="line-tv-context" aria-label="Konteks monitor">
                <span><i class="ti ti-building-factory-2"></i>{{ strtoupper($lineGroups ?? '—') }}</span>
                <strong><i class="ti ti-clock-hour-4"></i>{{ $currentShiftName }}</strong>
                <span><i class="ti ti-refresh"></i>Rotasi 15 detik</span>
            </div>

            <div class="line-tv-actions">
                <div class="line-tv-clock">
                    <strong class="tabular-nums" data-line-clock>{{ now()->format('H:i:s') }}</strong>
                    <span>{{ now()->translatedFormat('l, j F Y') }}</span>
                </div>
                <button type="button" class="btn btn-light" data-fs>
                    <i class="ti ti-maximize"></i> Layar penuh
                </button>
                <button type="button" class="btn btn-light line-tv-refresh" onclick="location.reload()">
                    <i class="ti ti-refresh"></i><span>Segarkan</span>
                </button>
            </div>
        </header>

        <div class="line-tv-overview">
            <div>
                <span class="line-tv-kicker">SEMUA LINE</span>
                <strong>{{ $lines->count() }} line dipantau</strong>
            </div>
            <div class="line-tv-counts" aria-label="Ringkasan status line">
                @foreach (['running', 'henkaten', 'stop', 'off'] as $status)
                    <span class="{{ $statusMeta[$status]['class'] }}">
                        @include('pages.website.partials.status-4m', ['status' => $status, 'size' => 10])
                        <b>{{ $counts[$status] ?? 0 }}</b> {{ $statusMeta[$status]['label'] }}
                    </span>
                @endforeach
            </div>
        </div>

        @if ($priorityLine)
            <a class="line-tv-alert {{ $statusMeta[$priorityStatus]['class'] }}"
                href="{{ route('dashboard.line', array_filter(['lineId' => $priorityLine->id, 'originId' => $origin?->id])) }}">
                <span class="line-tv-alert-icon">
                    @include('pages.website.partials.status-4m', ['status' => $priorityStatus, 'size' => 20])
                </span>
                <span class="line-tv-alert-copy">
                    <small>PRIORITAS UTAMA</small>
                    <strong>{{ $priorityLine->name }} · {{ $statusMeta[$priorityStatus]['label'] }}</strong>
                </span>
                <span class="line-tv-alert-note">
                    @if ($priorityProblem)
                        {{ strtoupper($priorityProblem->{'4M'} ?? '4M') }} · {{ $priorityProblem->abnormality ?: $priorityProblem->category }}
                    @else
                        {{ strtoupper($priorityType ?? '4M') }} · Status abnormal membutuhkan pengecekan
                    @endif
                </span>
                @if ($priorityProblem?->date)
                    <b class="line-tv-alert-time tabular-nums"
                        data-elapsed-start="{{ \Carbon\Carbon::parse($priorityProblem->date)->toIso8601String() }}">00:00:00</b>
                @endif
                <i class="ti ti-chevron-right line-tv-alert-arrow"></i>
            </a>
        @elseif ($lines->isNotEmpty())
            <div class="line-tv-alert is-running" role="status">
                <span class="line-tv-alert-icon">
                    @include('pages.website.partials.status-4m', ['status' => 'running', 'size' => 20])
                </span>
                <span class="line-tv-alert-copy">
                    <small>STATUS AREA</small>
                    <strong>Seluruh line berjalan normal</strong>
                </span>
                <span class="line-tv-alert-note">Tidak ada STOP atau HENKATEN aktif</span>
            </div>
        @endif

        @if ($lines->isEmpty())
            <div class="line-tv-empty">
                <span class="ibadge"><i class="ti ti-topology-star-3"></i></span>
                <strong>Belum ada line untuk origin ini</strong>
                <p>Tambahkan line dan posisi dari menu Master Line.</p>
                <a class="btn btn-primary" href="{{ url('/lines/' . ($origin?->id ?? '')) }}">
                    <i class="ti ti-plus"></i> Atur master line
                </a>
            </div>
        @else
            <div class="line-tv-grid" data-line-grid>
                @foreach ($sortedLines as $line)
                    @php
                        $status = $statuses[$line->id];
                        $problem = $activeProblems->get($line->id);
                        $lineStatusType = $statusType($line, $status);
                        $activeAssignments = $line->employeeActive;
                        $assignments = $activeAssignments
                            ->unique(fn ($assignment) => $assignment->pos_id ?: $assignment->employee_id)
                            ->values();
                        $employees = $assignments->pluck('employee.name')->filter()->unique()->values();
                        $lineShifts = $activeAssignments->pluck('shift')->filter()->unique('id');
                        $filledPositions = $assignments->count();
                        $requiredPositions = (int) ($line->total_emp ?: $line->position_count);
                        $issueText = match ($status) {
                            'running' => 'Operasi normal',
                            'off' => 'Belum aktif pada shift ini',
                            'stop' => $problem?->abnormality ?: 'Line berhenti dan membutuhkan penanganan',
                            default => $problem?->abnormality ?: 'Status ' . strtoupper($lineStatusType ?? '4M') . ' sedang ditangani',
                        };
                    @endphp
                    <a class="line-tv-card {{ $statusMeta[$status]['class'] }}"
                        href="{{ route('dashboard.line', array_filter(['lineId' => $line->id, 'originId' => $origin?->id])) }}">
                        <span class="line-tv-card-bar"></span>
                        <span class="line-tv-card-head">
                            <small>{{ strtoupper($lineGroups ?? 'LINE') }}</small>
                            <b>
                                @include('pages.website.partials.status-4m', ['status' => $status, 'size' => 10])
                                {{ $statusMeta[$status]['label'] }}
                            </b>
                        </span>
                        <span class="line-tv-card-title">
                            <strong>{{ $line->name }}</strong>
                            @if ($problem?->date && in_array($status, ['stop', 'henkaten']))
                                <b class="tabular-nums"
                                    data-elapsed-start="{{ \Carbon\Carbon::parse($problem->date)->toIso8601String() }}">00:00:00</b>
                            @else
                                <span class="line-tv-card-state">
                                    <i class="ti {{ $status === 'running' ? 'ti-check' : 'ti-player-pause' }}"></i>
                                </span>
                            @endif
                        </span>
                        <span class="line-tv-card-issue">
                            @if ($problem && in_array($status, ['stop', 'henkaten']))
                                <small>{{ strtoupper($problem->{'4M'} ?? '4M') }}</small>
                            @endif
                            {{ \Illuminate\Support\Str::limit($issueText, 76) }}
                        </span>
                        <span class="line-tv-card-foot">
                            <span><i class="ti ti-users"></i>{{ $filledPositions }}/{{ $requiredPositions }} pos</span>
                            @if ($lineShifts->isNotEmpty())
                                <span class="d-flex gap-1">
                                    @foreach ($lineShifts as $lineShift)
                                        <span class="badge bg-light-info">{{ $lineShift->displayLabel() }}</span>
                                    @endforeach
                                </span>
                            @endif
                            <span class="line-tv-operators">
                                {{ $employees->isNotEmpty() ? $employees->take(2)->join(' · ') : 'Belum ada operator' }}
                            </span>
                        </span>
                    </a>
                @endforeach
            </div>

            <div class="line-tv-pagination" data-line-pagination hidden>
                <button type="button" data-line-page="-1" aria-label="Halaman line sebelumnya">
                    <i class="ti ti-chevron-left"></i>
                </button>
                <div data-line-dots aria-hidden="true"></div>
                <span data-line-page-label>Halaman 1</span>
                <button type="button" data-line-page="1" aria-label="Halaman line berikutnya">
                    <i class="ti ti-chevron-right"></i>
                </button>
            </div>
        @endif

        <footer class="line-tv-foot">
            <span><i class="ti ti-device-tv"></i> TV Mode · pembaruan otomatis setiap 60 detik</span>
            <span>Update terakhir <b class="tabular-nums">{{ now()->format('H:i:s') }}</b></span>
        </footer>
    </section>
@endsection

@push('scripts')
    <script>
        (function() {
            var root = document.getElementById('lineTv');
            if (!root) return;

            var grid = root.querySelector('[data-line-grid]');
            var pagination = root.querySelector('[data-line-pagination]');
            var cards = grid ? Array.from(grid.children) : [];
            var page = 0;
            var totalPages = 1;
            var paused = false;

            function pageSize() {
                if (!grid) return 6;
                if (window.innerWidth <= 575) return 3;
                if (window.innerWidth <= 1199) return 4;
                return 6;
            }

            function renderPage() {
                if (!cards.length) return;
                var size = pageSize();
                totalPages = Math.max(1, Math.ceil(cards.length / size));
                page = Math.min(page, totalPages - 1);

                cards.forEach(function(card, index) {
                    card.hidden = index < page * size || index >= (page + 1) * size;
                });

                pagination.hidden = totalPages === 1;
                pagination.querySelector('[data-line-page-label]').textContent = 'Halaman ' + (page + 1) + '/' + totalPages;
                pagination.querySelector('[data-line-dots]').innerHTML = Array.from({ length: totalPages }, function(_, index) {
                    return '<i class="' + (index === page ? 'is-active' : '') + '"></i>';
                }).join('');
            }

            function movePage(direction) {
                page = (page + direction + totalPages) % totalPages;
                renderPage();
            }

            function updateTime() {
                var now = new Date();
                var clock = root.querySelector('[data-line-clock]');
                if (clock) clock.textContent = now.toLocaleTimeString('id-ID', { hour12: false });

                root.querySelectorAll('[data-elapsed-start]').forEach(function(node) {
                    var elapsed = Math.max(0, Math.floor((now.getTime() - new Date(node.dataset.elapsedStart).getTime()) / 1000));
                    var hours = String(Math.floor(elapsed / 3600)).padStart(2, '0');
                    var minutes = String(Math.floor((elapsed % 3600) / 60)).padStart(2, '0');
                    var seconds = String(elapsed % 60).padStart(2, '0');
                    node.textContent = hours + ':' + minutes + ':' + seconds;
                });
            }

            if (pagination) {
                pagination.addEventListener('click', function(event) {
                    var button = event.target.closest('[data-line-page]');
                    if (button) movePage(Number(button.dataset.linePage));
                });
            }

            root.addEventListener('focusin', function() { paused = true; });
            root.addEventListener('focusout', function() { paused = false; });
            window.addEventListener('resize', renderPage);

            renderPage();
            updateTime();
            setInterval(updateTime, 1000);
            setInterval(function() {
                if (!paused && totalPages > 1) movePage(1);
            }, Number(root.dataset.rotateSeconds) * 1000);
            setInterval(function() {
                if (!document.hidden) location.reload();
            }, Number(root.dataset.refreshSeconds) * 1000);
        })();
    </script>
@endpush
