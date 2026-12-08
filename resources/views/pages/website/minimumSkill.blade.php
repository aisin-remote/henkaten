@extends('layouts.root.main')

@section('main')
    @php
        $requirementsByLine = $minimumSkills->groupBy('line_id');
        $orderedLines = $lines->sortBy('name', SORT_NATURAL | SORT_FLAG_CASE);
    @endphp

    @component('pages.website.partials.list-page', [
        'title' => 'Minimum Skill',
        'subtitle' => 'Syarat skill minimum tiap pos',
        'rows' => $minimumSkills,
        'searchable' => false,
        'addLabel' => 'Tambah syarat',
        'formAction' => route('skill.minimum.regist'),
        'fields' => [
            ['Line', 'line[]', 'select', $orderedLines->pluck('name', 'id')->all()],
            ['Pos', 'pos[]'],
            ['Skill', 'skill[]', 'select', $skills->pluck('name', 'name')->all()],
            ['Level minimum', 'level[]', 'select', [1 => 'Level 1', 2 => 'Level 2', 3 => 'Level 3', 4 => 'Level 4']],
        ],
        'kpis' => [
            ['Total syarat', $minimumSkills->count(), '', 'tercatat'],
            ['Line diatur', $requirementsByLine->count(), '', 'dari ' . $lines->count() . ' line'],
            ['Skill dipakai', $minimumSkills->pluck('skill.name')->filter()->unique()->count(), '', 'jenis skill'],
        ],
    ])
        @slot('toolbarExtra')
            @if ($orderedLines->isNotEmpty())
                <div class="search minimum-skill-search">
                    <i class="ti ti-search" aria-hidden="true"></i>
                    <input type="search" id="minimumSkillSearch" class="form-control form-control-sm"
                        placeholder="Cari line atau skill..." aria-label="Cari line atau skill" aria-controls="minimumSkillGroups">
                </div>
            @endif
        @endslot

        <div class="card minimum-skill-tree" id="minimumSkillGroups">
            @forelse ($orderedLines as $line)
                @php
                    $requirementsByPosition = $requirementsByLine->get($line->id, collect())->groupBy('pos');
                    $registeredPositions = $line->position->pluck('pos')->map(fn ($pos) => (string) $pos)->uniqueStrict();
                    $positions = $registeredPositions->concat($requirementsByPosition->keys()->map(fn ($pos) => (string) $pos))
                        ->uniqueStrict()->sort(SORT_NATURAL | SORT_FLAG_CASE);
                @endphp
                <section class="minimum-tree-line" data-minimum-line="{{ $line->name }}" aria-labelledby="minimum-line-{{ $line->id }}">
                    <details open>
                        <summary>
                            <h2 class="card-title minimum-line-header" id="minimum-line-{{ $line->id }}">
                                <span>{{ $line->name }}</span>
                                <span class="badge bg-light-primary minimum-position-count">{{ $registeredPositions->count() }} pos</span>
                                <i class="ti ti-chevron-down minimum-tree-chevron" aria-hidden="true"></i>
                            </h2>
                        </summary>

                        <ul class="minimum-positions" role="list">
                            @forelse ($positions as $position)
                                <li class="minimum-tree-branch minimum-position" data-minimum-pos="{{ $position }}">
                                    <details open>
                                        <summary>
                                            <h3 class="minimum-position-heading">
                                                <span>Pos {{ $position !== '' ? $position : 'tanpa nama' }}</span>
                                                <i class="ti ti-chevron-down minimum-tree-chevron" aria-hidden="true"></i>
                                                @unless ($registeredPositions->containsStrict($position))
                                                    <small>Di luar Master Line</small>
                                                @endunless
                                            </h3>
                                        </summary>
                                        @if ($requirementsByPosition->has($position))
                                            <ul class="minimum-skill-list" role="list">
                                                @foreach ($requirementsByPosition->get($position)->sortBy('skill.name', SORT_NATURAL | SORT_FLAG_CASE) as $requirement)
                                                    @php
                                                        $skillName = $requirement->skill?->name ?? 'Skill tidak ditemukan';
                                                    @endphp
                                                    <li class="minimum-tree-branch minimum-skill-row" data-minimum-skill="{{ $skillName }}">
                                                        <strong>{{ $skillName }}</strong>
                                                        <span class="minimum-skill-level">
                                                            {{ $requirement->skill?->level !== null ? 'Level '.$requirement->skill->level : 'Level tidak tersedia' }}
                                                        </span>
                                                        <div class="row-act">
                                                            <a href="{{ route('minimumSkill.edit', $requirement->id) }}"
                                                                class="btn btn-sm btn-icon btn-light-secondary" aria-label="Ubah syarat {{ $skillName }}" title="Ubah syarat">
                                                                <i class="ti ti-pencil" aria-hidden="true"></i>
                                                            </a>
                                                            <form action="{{ route('minimumSkill.destroy', $requirement->id) }}" method="POST"
                                                                data-confirm="Hapus syarat minimum skill ini?" data-confirm-title="Hapus syarat" data-confirm-button="Hapus">
                                                                @csrf
                                                                @method('DELETE')
                                                                <button class="btn btn-sm btn-icon btn-light-danger" type="submit"
                                                                    aria-label="Hapus syarat {{ $skillName }}" title="Hapus syarat">
                                                                    <i class="ti ti-trash" aria-hidden="true"></i>
                                                                </button>
                                                            </form>
                                                        </div>
                                                    </li>
                                                @endforeach
                                            </ul>
                                        @else
                                            <p class="minimum-tree-branch minimum-position-empty">Belum ada syarat skill.</p>
                                        @endif
                                    </details>
                                </li>
                            @empty
                                <li class="minimum-tree-branch minimum-position-empty">Belum ada pos pada line ini.</li>
                            @endforelse
                        </ul>
                    </details>
                </section>
            @empty
                <div class="empty">Belum ada syarat skill minimum.</div>
            @endforelse
            <p class="empty mb-0" id="minimumSkillNoResults" role="status" hidden>Tidak ada line atau skill yang cocok.</p>
        </div>
    @endcomponent
@endsection

@push('scripts')
    <script>
        (() => {
            const search = document.getElementById('minimumSkillSearch');
            if (!search) return;
            const groups = document.getElementById('minimumSkillGroups');
            const lines = groups.querySelectorAll('[data-minimum-line]');
            const branches = Array.from(groups.querySelectorAll('details'));
            const noResults = document.getElementById('minimumSkillNoResults');
            let expandedBeforeSearch = null;

            function filter() {
                const query = search.value.trim().toLowerCase();
                if (query && !expandedBeforeSearch) {
                    expandedBeforeSearch = new Set(branches.filter(branch => branch.open));
                } else if (!query && expandedBeforeSearch) {
                    for (const branch of branches) {
                        branch.open = expandedBeforeSearch.has(branch);
                    }
                    expandedBeforeSearch = null;
                }

                let hasResults = false;

                for (const line of lines) {
                    const matchesLine = line.dataset.minimumLine.toLowerCase().includes(query);
                    let showLine = matchesLine;

                    for (const position of line.querySelectorAll('[data-minimum-pos]')) {
                        let showPosition = matchesLine;

                        for (const skill of position.querySelectorAll('[data-minimum-skill]')) {
                            const matches = matchesLine || skill.dataset.minimumSkill.toLowerCase().includes(query);
                            skill.hidden = !matches;
                            showPosition ||= matches;
                        }

                        position.hidden = !showPosition;
                        if (query && showPosition) position.firstElementChild.open = true;
                        showLine ||= showPosition;
                    }

                    line.hidden = !showLine;
                    if (query && showLine) line.firstElementChild.open = true;
                    hasResults ||= showLine;
                }

                noResults.hidden = hasResults;
            }

            search.addEventListener('input', filter);
            filter();
        })();
    </script>
@endpush
