@php
    $detail = $coverage['detail'];
    $states = [
        'covered' => ['Ada cadangan', 'bg-light-success'],
        'single' => ['Belum ada cadangan', 'bg-light-warning'],
        'none' => ['Belum ada yang memenuhi', 'bg-light-danger'],
        'unconfigured' => ['Syarat belum diatur', 'bg-light-secondary'],
        'invalid' => ['Perlu cek syarat', 'bg-light-warning'],
    ];
@endphp

<div @class(['skill-coverage', 'has-detail' => $detail])>
    @if ($detail)
        <section class="card skill-coverage-detail" id="detail-cadangan" aria-labelledby="skill-coverage-detail-title">
            <div class="card-header">
                <div>
                    <h2 class="card-title" id="skill-coverage-detail-title">{{ $detail['line']->name }} · Pos {{ $detail['pos'] }}</h2>
                    <span class="badge {{ $states[$detail['state']][1] }}">{{ $states[$detail['state']][0] }}</span>
                </div>
                <a class="btn btn-sm btn-icon btn-light" href="{{ $matrixUrl }}" aria-label="Tutup detail"><i class="ti ti-x" aria-hidden="true"></i></a>
            </div>
            <div class="card-body">
                @if ($detail['count'] === null)
                    <p class="mb-2">{{ $detail['state'] === 'unconfigured' ? 'Pos ini belum memiliki syarat skill.' : 'Ada syarat skill yang perlu diperiksa.' }}</p>
                    <a class="btn btn-light btn-sm" href="{{ route('skill.minimum.index', $matrixRoute) }}">Buka Minimum Skill</a>
                @else
                    <h3>Syarat minimum</h3>
                    <ul class="skill-coverage-list skill-coverage-requirements">
                        @foreach ($detail['required'] as $skill)
                            <li>{{ $skill->name }} <span class="badge bg-light-secondary">Level {{ $skill->level }}</span></li>
                        @endforeach
                    </ul>

                    <h3>Memenuhi syarat <span class="tabular">{{ $detail['count'] }}</span></h3>
                    @if ($detail['qualified'])
                        <ul class="skill-coverage-list skill-coverage-people">
                            @foreach ($detail['qualified'] as $employee)
                                <li>
                                    <a href="{{ route('detailEmployee', $employee) }}">{{ $employee->name }}</a>
                                    <small>{{ $employee->npk }} · {{ $employee->role }}</small>
                                </li>
                            @endforeach
                        </ul>
                    @else
                        <p class="skill-coverage-note">Belum ada operator yang memenuhi semua syarat.</p>
                    @endif

                    @if ($detail['training']->isNotEmpty())
                        <h3>Prioritas training</h3>
                        <ul class="skill-coverage-list skill-coverage-people">
                            @foreach ($detail['training'] as $candidate)
                                <li>
                                    <a href="{{ route('detailEmployee', $candidate['employee']) }}">{{ $candidate['employee']->name }}</a>
                                    <small>{{ $candidate['employee']->npk }} · {{ $candidate['employee']->role }}</small>
                                    <ul class="skill-coverage-gaps">
                                        @foreach ($candidate['gaps'] as $gap)
                                            <li>
                                                <span>{{ $gap['name'] }}</span>
                                                <small>
                                                    {{ $gap['actual'] === null ? 'Belum punya skill' : 'Level '.$gap['actual'] }}
                                                    <span aria-hidden="true"> → </span><span class="visually-hidden"> menuju </span>minimum {{ $gap['minimum'] }}
                                                </small>
                                            </li>
                                        @endforeach
                                    </ul>
                                </li>
                            @endforeach
                        </ul>
                    @endif
                @endif
            </div>
        </section>
    @endif

    <section class="card skill-coverage-overview" aria-labelledby="skill-coverage-title">
        <div class="card-header">
            <div>
                <h2 class="card-title" id="skill-coverage-title">Cakupan per pos</h2>
                <p class="card-subtitle">Operator aktif dan JP yang memenuhi minimum skill, lintas shift.</p>
            </div>
            @if ($coverage['rows'])
                <div class="search skill-coverage-search">
                    <i class="ti ti-search" aria-hidden="true"></i>
                    <input type="search" class="form-control form-control-sm" id="skillCoverageSearch"
                        placeholder="Cari line atau pos..." aria-label="Cari line atau pos" aria-controls="skillCoverageRows">
                </div>
            @endif
        </div>

        @if ($coverage['rows'])
            <ul class="skill-coverage-list skill-coverage-rows" id="skillCoverageRows" role="list">
                @foreach ($coverage['rows'] as $row)
                    @php
                        $active = $detail && $row['line']->id === $detail['line']->id && $row['pos'] === $detail['pos'];
                        [$label, $badge] = $states[$row['state']];
                    @endphp
                    <li data-skill-coverage-search="{{ $row['line']->name }} Pos {{ $row['pos'] }}">
                        <a class="skill-coverage-row" href="{{ route('skillMatrix.index', $matrixRoute + ['line' => $row['line']->id, 'pos' => $row['pos']]) }}#detail-cadangan"
                            @if ($active) aria-current="true" @endif>
                            <span class="skill-coverage-pos"><strong>{{ $row['line']->name }}</strong><span>Pos {{ $row['pos'] }}</span></span>
                            <span class="skill-coverage-result">
                                @if ($row['count'] !== null)
                                    <span class="skill-coverage-count tabular">{{ $row['count'] }} operator</span>
                                @endif
                                <span class="badge {{ $badge }}">{{ $label }}</span>
                            </span>
                            <i class="ti ti-chevron-right" aria-hidden="true"></i>
                        </a>
                    </li>
                @endforeach
            </ul>
            <p class="empty mb-0" id="skillCoverageNoResults" role="status" hidden>Tidak ada line atau pos yang cocok.</p>
        @else
            <div class="empty">Belum ada pos pada origin ini.</div>
        @endif
    </section>
</div>

@if ($coverage['rows'])
    @push('scripts')
        <script>
            (() => {
                const search = document.getElementById('skillCoverageSearch');
                const rows = document.querySelectorAll('[data-skill-coverage-search]');
                const empty = document.getElementById('skillCoverageNoResults');

                function filter() {
                    const query = search.value.trim().toLowerCase();
                    let hasResults = false;
                    for (const row of rows) {
                        const matches = row.dataset.skillCoverageSearch.toLowerCase().includes(query);
                        row.hidden = !matches;
                        hasResults ||= matches;
                    }
                    empty.hidden = hasResults;
                }

                search.addEventListener('input', filter);
                filter();
            })();
        </script>
    @endpush
@endif
