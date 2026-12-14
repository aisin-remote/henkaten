@extends('layouts.root.main')

@section('main')
    @php
        /*
         * Papan line x shift untuk satu minggu.
         *
         * Bentuk tabel sebelumnya hanya menampilkan planning yang SUDAH ada,
         * sehingga "ASAN02 shift 1 belum ada yang jaga" tidak terlihat sama
         * sekali — harus dihafal. Di papan ini lubang itu justru yang paling
         * menonjol.
         *
         * $groupedArray berkunci "shift|line|start|end|line_id|shift_id".
         */
        $papan = [];
        $periode = null;

        foreach ($groupedArray as $kunci => $anggota) {
            [$namaShift, $namaLine, $mulai, $selesai, $lineId, $shiftId] = explode('|', $kunci);
            $papan[$lineId][$shiftId][] = [
                'anggota' => $anggota,
                'mulai' => $mulai,
                'selesai' => $selesai,
                'modalId' => Str::slug($namaShift . $namaLine . $mulai . $selesai . $lineId . $shiftId),
                'berjalan' => \Carbon\Carbon::parse($selesai)->endOfDay()->isFuture(),
            ];
            $periode ??= [$mulai, $selesai];
        }

        $totalOperator = collect($groupedArray)->sum(fn($a) => count($a));
        $berjalan = collect($papan)->flatten(2)->filter(fn($p) => $p['berjalan'])->count();
        $kedaluwarsa = count($groupedArray) - $berjalan;

        $rolePeriod = fn ($line, $shift, $start, $end) => implode('|', [$line, $shift, $start, $end]);
        $groupRoles = fn ($assignments) => $assignments->groupBy(fn ($row) =>
            $rolePeriod($row->line_id, $row->shift_id, $row->active_from, $row->expired_at));
        $jpByPeriod = $groupRoles($activePics);
        $mhByPeriod = $groupRoles($activeMhs);
        $roleNames = fn ($assignments) => collect($assignments)->pluck('employee.name')->filter()->unique()->implode(', ');
        $planningRoleOptions = ['jp' => $pics->map->only(['id', 'name'])->values(),
            'mh' => ($planningMhCandidates ?? $operators)->map->only(['id', 'name'])->values()];

        $inisial = fn($nama) => collect(explode(' ', (string) $nama))->take(2)->map(fn($p) => mb_substr($p, 0, 1))->implode('');
        $minimumPerPos = collect($minimumSkills ?? [])->groupBy(fn($minimum) => $minimum->line_id.'|'.$minimum->pos);
        $planningOperators = $operators->map(fn($operator) => ['id' => $operator->id, 'name' => $operator->name])->values();
        $planningMaps = $lines->mapWithKeys(fn($line) => [
            $line->id => [
                'name' => $line->name,
                'photo' => $line->photo ? asset('assets/images/'.$line->photo) : null,
                'positions' => $line->position->sortBy('pos')->values()->map(function ($position) use ($line, $operators, $minimumPerPos) {
                    $minimum = $minimumPerPos->get($line->id.'|'.$position->pos, collect());
                    return [
                        'pos' => $position->pos,
                        'size' => $position->size,
                        'top' => $position->top,
                        'left' => $position->left,
                        'minimumConfigured' => $minimum->isNotEmpty(),
                        'minimumValid' => $minimum->every(fn($requirement) => $requirement->skill !== null),
                        'recommended' => $minimum->isEmpty() ? [] : $operators->filter(fn($operator) =>
                            strtolower((string) $operator->status) === 'active'
                            && $operator->minimumSkillError($line, (string) $position->pos, $minimum) === null
                        )->pluck('id')->values()->all(),
                    ];
                })->all(),
            ],
        ])->all();
    @endphp

    <div class="toolbar">
        <div class="me-auto">
            <h1>Planning</h1>
            <div class="sub">Rencana penempatan operator per line &amp; shift</div>
        </div>

        @if ($periode)
            <div class="weekstep">
                <span class="range">
                    {{ \Carbon\Carbon::parse($periode[0])->translatedFormat('j M') }} &ndash;
                    {{ \Carbon\Carbon::parse($periode[1])->translatedFormat('j M Y') }}
                </span>
            </div>
        @endif

        <button type="button" class="btn btn-primary" data-drawer>
            <i class="ti ti-plus"></i> Buat planning
        </button>
    </div>

    <div class="kpis">
        <div class="kpi">
            <div class="k">Line terencana</div>
            <div class="v">{{ count($papan) }}<span
                    style="font-size:16px;font-weight:700;color:var(--c-ink-muted)">/{{ $lines->count() }}</span></div>
            <div class="d">{{ max(0, $lines->count() - count($papan)) }} line belum ada planning</div>
        </div>
        <div class="kpi">
            <div class="k">Operator</div>
            <div class="v">{{ $totalOperator }}</div>
            <div class="d">tersebar di {{ count($groupedArray) }} planning</div>
        </div>
        <div class="kpi">
            <div class="k">Berjalan</div>
            <div class="v text-success">{{ $berjalan }}</div>
            <div class="d">periode masih aktif</div>
        </div>
        <div class="kpi">
            <div class="k">Kedaluwarsa</div>
            <div class="v {{ $kedaluwarsa ? 'text-danger' : '' }}">{{ $kedaluwarsa }}</div>
            <div class="d">perlu diperbarui</div>
        </div>
    </div>

    <div class="board" style="--shift-count:{{ $shifts->count() }}">
        <div class="board-head">
            <div>Line</div>
            @foreach ($shifts as $shift)
                <div>{{ $shift->name }}</div>
            @endforeach
        </div>

        @forelse ($lines as $line)
            <div class="board-row">
                <div class="board-line">
                    <b>{{ $line->name }}</b>
                    <small>{{ optional($line->position)->count() ?? 0 }} pos</small>

                    @php
                        // periode yang benar-benar terpakai line ini; tiap shift bisa
                        // punya active_from sendiri, jadi dikirim semuanya
                        $periodeLine = collect($papan[$line->id] ?? [])->flatten(1)->pluck('mulai')->unique()->values();
                    @endphp
                    @if ($periodeLine->isNotEmpty())
                        <form action="{{ route('employee.planning.destroyLine') }}" method="post"
                            class="board-line-del"
                            data-confirm="Hapus planning {{ $line->name }} untuk semua shift pada periode ini?"
                            data-confirm-title="Hapus planning line" data-confirm-button="Hapus semua">
                            @csrf
                            @method('DELETE')
                            <input type="hidden" name="line" value="{{ $line->id }}">
                            @foreach ($periodeLine as $mulai)
                                <input type="hidden" name="active_from[]" value="{{ $mulai }}">
                            @endforeach
                            <button type="submit" class="btn btn-sm btn-icon"
                                title="Hapus planning line ini (semua shift)" aria-label="Hapus planning line ini">
                                <i class="ti ti-trash"></i>
                            </button>
                        </form>
                    @endif
                </div>

                @foreach ($shifts as $shift)
                    @php $periods = collect($papan[$line->id][$shift->id] ?? [])->sortBy(['mulai', 'selesai']); @endphp
                    <div class="board-cell" data-shift="{{ $shift->name }}">
                        @forelse ($periods as $sel)
                            <article class="plan{{ $loop->last ? '' : ' mb-2' }}" data-detail="#{{ $sel['modalId'] }}Detail">
                                <div class="small text-muted mb-1">
                                    {{ \Carbon\Carbon::parse($sel['mulai'])->translatedFormat('j M') }} &ndash;
                                    {{ \Carbon\Carbon::parse($sel['selesai'])->translatedFormat('j M') }}
                                </div>
                                <div class="plan-top">
                                    <span class="dot {{ $sel['berjalan'] ? 'dot-run' : 'dot-exp' }}"></span>
                                    <span class="plan-count">{{ count($sel['anggota']) }}</span>
                                    <span class="text-muted" style="font-size:12.5px">operator</span>
                                    <div class="avatars ms-auto">
                                        @foreach (array_slice($sel['anggota'], 0, 3) as $emp)
                                            <span class="av">{{ strtoupper($inisial($emp->name ?? '')) }}</span>
                                        @endforeach
                                        @if (count($sel['anggota']) > 3)
                                            <span class="av">+{{ count($sel['anggota']) - 3 }}</span>
                                        @endif
                                    </div>
                                </div>
                                @php
                                    $periodKey = $rolePeriod($line->id, $shift->id, $sel['mulai'], $sel['selesai']);
                                    $jpName = $roleNames($jpByPeriod->get($periodKey)) ?: 'belum diisi';
                                    $mhName = $roleNames($mhByPeriod->get($periodKey)) ?: 'belum diisi';
                                @endphp
                                <div class="plan-meta">
                                    <span>JP</span>
                                    <span title="{{ $jpName }}">{{ $jpName }}</span>
                                </div>
                                <div class="plan-meta">
                                    <span>MH</span>
                                    <span title="{{ $mhName }}">{{ $mhName }}</span>
                                </div>
                            </article>
                        @empty
                            <button type="button" class="plan-empty" data-drawer
                                data-line-id="{{ $line->id }}" data-shift-id="{{ $shift->id }}">
                                <i class="ti ti-plus"></i> Tambah
                            </button>
                        @endforelse
                    </div>
                @endforeach
            </div>
        @empty
            <div class="empty">
                <i class="ti ti-calendar-off"></i>
                <p>Belum ada line untuk origin ini.</p>
            </div>
        @endforelse
    </div>

    {{-- panel detail tim --}}
    @foreach ($groupedArray as $kunci => $anggota)
        @php
            [$namaShift, $namaLine, $mulai, $selesai, $lineId, $shiftId] = explode('|', $kunci);
            $modalId = Str::slug($namaShift . $namaLine . $mulai . $selesai . $lineId . $shiftId);
            $berjalan = \Carbon\Carbon::parse($selesai)->endOfDay()->isFuture();
            $periodKey = $rolePeriod($lineId, $shiftId, $mulai, $selesai);
            $roleAssignments = ['JP' => $jpByPeriod->get($periodKey, collect()), 'MH' => $mhByPeriod->get($periodKey, collect())];
            $data = [
                'employees_id' => collect($anggota)->pluck('employee_id')->all(),
                'shift' => $shiftId,
                'line' => $lineId,
                'active_from' => $mulai,
            ];
        @endphp
        <div class="drawer" id="{{ $modalId }}Detail">
            <div class="drawer-head">
                <div>
                    <h5 class="mb-0">{{ $namaLine }} &middot; {{ $namaShift }}</h5>
                    <small class="text-muted">
                        {{ \Carbon\Carbon::parse($mulai)->translatedFormat('j M') }} &ndash;
                        {{ \Carbon\Carbon::parse($selesai)->translatedFormat('j M Y') }} &middot;
                        <span class="{{ $berjalan ? 'text-success' : 'text-danger' }}">
                            {{ $berjalan ? 'Berjalan' : 'Kedaluwarsa' }}
                        </span>
                    </small>
                </div>
                <button type="button" class="btn btn-light btn-sm" data-close aria-label="Tutup">
                    <i class="ti ti-x"></i>
                </button>
            </div>

            <div class="drawer-body">
                <div class="d-flex align-items-center justify-content-between gap-2 mb-2">
                    <span class="d-label">Tim planning</span>
                    <button type="button" class="btn btn-light btn-sm" data-edit-planning-team
                        aria-controls="team-{{ $modalId }}" aria-expanded="false">
                        <i class="ti ti-pencil" aria-hidden="true"></i> Ubah tim
                    </button>
                </div>

                <div data-planning-team-summary>
                    <div class="kpi px-3 py-2 mb-3">
                        <div class="row g-2">
                            @foreach ($roleAssignments as $label => $assignments)
                                <div class="col-12 col-sm-6">
                                    <div class="k">{{ $label }}</div>
                                    <div class="small text-break">{{ $roleNames($assignments) ?: 'Belum diisi' }}</div>
                                </div>
                            @endforeach
                        </div>
                    </div>

                    <div class="d-label mb-2">Operator ({{ count($anggota) }})</div>
                    @foreach ($anggota as $emp)
                        <div class="person">
                            <span class="av">{{ strtoupper($inisial($emp->name ?? '')) }}</span>
                            <div class="me-auto">
                                <b>{{ $emp->name ?? '-' }}</b>
                                <small>
                                    {{ $emp->npk ?? '' }}
                                    @if ($emp->pos ?? null)
                                        &middot; Pos {{ $emp->pos }}
                                    @endif
                                </small>
                            </div>
                        </div>
                    @endforeach
                </div>

                @php
                    $positions = $lines->firstWhere('id', $lineId)?->position->sortBy('pos') ?? collect();
                    $operatorPerPos = collect($anggota)->unique('pos_id');
                    $hasDuplicateOperators = $operatorPerPos->count() < count($anggota);
                @endphp
                <form id="team-{{ $modalId }}" data-planning-team-form @if ($hasDuplicateOperators) data-duplicate-operators @endif
                    action="{{ route('planning.roles.update') }}" method="POST" hidden>
                    @csrf
                    @method('PATCH')
                    <input type="hidden" name="line" value="{{ $lineId }}">
                    <input type="hidden" name="shift" value="{{ $shiftId }}">
                    <input type="hidden" name="active_from" value="{{ $mulai }}">
                    <input type="hidden" name="expired_at" value="{{ $selesai }}">

                    <div class="row g-2 mb-3">
                        @foreach ($roleAssignments as $label => $assignments)
                            @php
                                $role = strtolower($label);
                                $currentIds = $assignments->pluck('employee_id')->unique();
                            @endphp
                            <div class="col-12 col-sm-6">
                                <label class="form-label" for="{{ $role }}-{{ $modalId }}">{{ $label }}</label>
                                <select class="form-select form-select-sm" id="{{ $role }}-{{ $modalId }}" name="{{ $role }}_id"
                                    data-planning-role="{{ $role }}" data-current-id="{{ $currentIds->count() === 1 ? $currentIds->first() : '' }}">
                                    <option value="__keep">{{ $roleNames($assignments) ?: 'Belum diisi' }}</option>
                                    @if ($assignments->isNotEmpty())
                                        <option value="">Kosongkan</option>
                                    @endif
                                </select>
                            </div>
                        @endforeach
                    </div>

                    @if ($positions->isNotEmpty())
                        <div class="d-label mb-2">Operator per pos</div>
                    @endif
                    @if ($hasDuplicateOperators)
                        <p class="text-warning" role="status">
                            Ada penempatan ganda. Pilih satu operator yang benar untuk setiap pos, lalu simpan.
                        </p>
                    @endif
                    @foreach ($positions as $position)
                        @php $emp = $operatorPerPos->firstWhere('pos_id', $position->id); @endphp
                        <div class="mb-2">
                            <label class="form-label" for="emp-{{ $modalId }}-{{ $loop->index }}">
                                Pos {{ $position->pos }}
                            </label>
                            <input type="hidden" name="pos_id[]" value="{{ $position->id }}">
                            <select class="form-select form-select-sm" name="employee_id[]"
                                id="emp-{{ $modalId }}-{{ $loop->index }}" data-operator-select data-current-id="{{ $emp?->employee_id ?? '' }}"
                                data-line-id="{{ $lineId }}" data-pos="{{ $position->pos }}"
                                aria-describedby="emp-{{ $modalId }}-{{ $loop->index }}-hint">
                                <option value="">Belum diisi</option>
                                @if ($emp)
                                    <option value="{{ $emp->employee_id }}" selected>{{ $emp->name }}</option>
                                @endif
                            </select>
                            <small class="text-muted" data-operator-hint id="emp-{{ $modalId }}-{{ $loop->index }}-hint"></small>
                        </div>
                    @endforeach

                    <div class="d-flex gap-2 mt-3">
                        <button type="submit" class="btn btn-primary btn-sm flex-fill">
                            <i class="ti ti-check" aria-hidden="true"></i> Simpan tim
                        </button>
                        <button type="button" class="btn btn-light btn-sm" data-cancel-planning-team>Batal</button>
                    </div>

                    @if ($positions->isNotEmpty())
                        <small class="text-muted d-block mt-2">
                            Pos boleh dikosongkan selama penempatannya belum memiliki riwayat kehadiran.
                        </small>
                    @endif
                </form>
            </div>

            <div class="drawer-body" style="border-top:1px solid var(--c-line);flex:none">
                <div class="d-label mb-2">Pindahkan planning</div>

                <div class="row g-2 align-items-end" data-ubah
                    data-line="{{ $lineId }}" data-shift="{{ $shiftId }}"
                    data-active-from="{{ $mulai }}" data-expired-at="{{ $selesai }}">
                    <div class="col-12 col-sm-5">
                        <label class="form-label" for="line-{{ $modalId }}">Line baru</label>
                        <select class="form-select form-select-sm" id="line-{{ $modalId }}" data-line-baru>
                            @foreach ($lines as $l)
                                @continue(!$l->is_active && $l->id !== $lineId)
                                <option value="{{ $l->id }}" @selected($l->id === $lineId)>{{ $l->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-12 col-sm-4">
                        <label class="form-label" for="shift-{{ $modalId }}">Shift baru</label>
                        <select class="form-select form-select-sm" id="shift-{{ $modalId }}" data-shift-baru>
                            @foreach ($shifts as $sh)
                                <option value="{{ $sh->id }}" @selected($sh->id === $shiftId)>{{ $sh->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-12 col-sm-3">
                        <button type="button" class="btn btn-primary btn-sm w-100" data-simpan-ubah>
                            <i class="ti ti-check"></i> Pindahkan
                        </button>
                    </div>
                </div>

                <small class="text-muted d-block mt-2">
                    Operator, JP, dan MH pada periode ini ikut pindah ke line &amp; shift yang dipilih.
                </small>
            </div>

            <div class="drawer-foot">
                <form action="{{ route('employee.planning.destroy', $data) }}" method="post" class="flex-fill"
                    data-confirm="Hapus planning ini beserta seluruh penempatan operatornya?"
                    data-confirm-title="Hapus planning" data-confirm-button="Hapus">
                    @csrf
                    @method('DELETE')
                    <button type="submit" class="btn btn-light-danger w-100">
                        <i class="ti ti-trash"></i> Hapus planning
                    </button>
                </form>
                <button type="button" class="btn btn-light" data-close>Tutup</button>
            </div>
        </div>
    @endforeach

    {{-- panel buat planning --}}
    <div class="drawer planning-drawer" data-form>
        <form action="{{ route('employeePlanning.store') }}" method="POST" class="d-flex flex-column h-100"
            id="planning-form">
            @csrf
            <input type="hidden" name="origin" id="origin">

            <div class="drawer-head">
                <div>
                    <h5 class="mb-0">Buat planning</h5>
                    <small class="text-muted">POS, JP, dan MH boleh dikosongkan</small>
                </div>
                <button type="button" class="btn btn-light btn-sm" data-close aria-label="Tutup">
                    <i class="ti ti-x"></i>
                </button>
            </div>

            <div class="drawer-body">
                <div class="mb-3">
                    <label class="form-label" for="planningShift">Shift</label>
                    <select class="select2 form-select" id="planningShift" name="shift" required>
                        <option value="">Pilih shift</option>
                        @foreach ($shifts as $s)
                            <option value="{{ $s->id }}">{{ $s->name }}</option>
                        @endforeach
                    </select>
                </div>

                <div class="mb-3">
                    <label class="form-label" for="planningLine">Line</label>
                    <select class="select2 form-select" id="planningLine" name="line" required>
                        <option value="">Pilih line</option>
                        @foreach ($lines as $l)
                            @continue(!$l->is_active)
                            <option value="{{ $l->id }}">{{ $l->name }}</option>
                        @endforeach
                    </select>
                </div>

                <div class="planning-map-card" data-planning-map hidden>
                    <div class="planning-map-head">
                        <div><strong data-planning-map-title>Peta area</strong><small>Klik marker untuk menuju pilihan operator pada pos tersebut.</small></div>
                        <span class="badge bg-light-secondary" data-planning-map-count>0 pos</span>
                    </div>
                    <div class="position-map-stage">
                        <div class="position-map-placeholder" data-planning-map-placeholder><i class="ti ti-photo-off"></i><span>Line ini belum memiliki foto peta.</span></div>
                        <div class="position-map-canvas" data-planning-map-canvas hidden>
                            <img data-planning-map-image alt="Peta area line">
                            <div class="position-map-layer" data-planning-map-layer></div>
                        </div>
                    </div>
                </div>

                <div class="mb-3">
                    <label class="form-label" for="pic_name">JP</label>
                    <select class="select2 form-select" id="pic_name" name="pic_name[]">
                        <option value="">Pilih JP</option>
                        @foreach ($pics as $pic)
                            <option value="{{ $pic->id }}">{{ $pic->name }}</option>
                        @endforeach
                    </select>
                </div>

                <div class="mb-3">
                    <label class="form-label" for="mh_name">MH</label>
                    <select class="select2 form-select" id="mh_name" name="mh_name">
                        <option value="">Pilih MH</option>
                        @foreach ($operators as $o)
                            <option value="{{ $o->id }}">{{ $o->name }}</option>
                        @endforeach
                    </select>
                </div>

                <div class="mb-3">
                    <label class="form-label" for="active_from">Aktif mulai</label>
                    <input type="date" class="form-control" id="active_from" name="active_from"
                        min="{{ date('Y-m-d') }}" required>
                </div>

                <div class="d-label mb-2">Penempatan operator</div>
                <p class="text-muted small">Rekomendasi berdasarkan minimum skill POS. Jadwal tetap diperiksa saat menyimpan.</p>
                <div class="repeater-mp-container"></div>
            </div>

            <div class="drawer-foot">
                <button type="submit" class="btn btn-primary flex-fill submit-planning">
                    <span class="spinner-border spinner-border-sm d-none" role="status" aria-hidden="true"></span>
                    <i class="ti ti-check"></i> Simpan
                </button>
                <button type="button" class="btn btn-light" data-close>Batal</button>
            </div>
        </form>
    </div>

    <div class="drawer-bd" data-bd></div>
@endsection

@push('scripts')
    <script>
        const employees = @json($planningOperators);
        const planningRoleOptions = @json($planningRoleOptions);
        const planningMaps = @json($planningMaps);
        const planningCoordinateScale = 10.8;

        function escapePlanningHtml(value) {
            const node = document.createElement('div');
            node.textContent = value ?? '';
            return node.innerHTML;
        }

        function planningSkillPosition(lineId, pos) {
            return planningMaps[lineId]?.positions.find(position => String(position.pos) === String(pos));
        }

        function planningSkillHint(position) {
            if (!position?.minimumConfigured) return 'Minimum skill POS belum diatur.';
            if (!position.minimumValid) return 'Data minimum skill POS perlu diperiksa.';
            return position.recommended.length
                ? position.recommended.length + ' operator aktif memenuhi seluruh minimum skill.'
                : 'Belum ada operator aktif yang memenuhi seluruh minimum skill.';
        }

        function planningEmployeeOptions(position) {
            const options = list => list.map(employee => `<option value="${escapePlanningHtml(employee.id)}">${escapePlanningHtml(employee.name)}</option>`).join('');
            if (!position?.minimumConfigured) return options(employees);
            const ids = new Set(position.recommended);
            const recommended = employees.filter(employee => ids.has(employee.id));
            const others = employees.filter(employee => !ids.has(employee.id));
            return (recommended.length ? `<optgroup label="Direkomendasikan berdasarkan skill">${options(recommended)}</optgroup>` : '')
                + (others.length ? `<optgroup label="Operator lain">${options(others)}</optgroup>` : '');
        }

        function syncPlanningMarkers() {
            document.querySelectorAll('[data-planning-marker]').forEach(marker => {
                const row = [...document.querySelectorAll('[data-plan-pos]')]
                    .find(item => item.dataset.planPos === marker.dataset.planningMarker);
                marker.classList.toggle('is-filled', Boolean(row?.querySelector('.employee_id')?.value));
            });
        }

        function activatePlanningPosition(pos) {
            document.querySelectorAll('[data-plan-pos]').forEach(row => row.classList.remove('is-active'));
            document.querySelectorAll('[data-planning-marker]').forEach(marker => marker.classList.remove('is-active'));
            const row = [...document.querySelectorAll('[data-plan-pos]')]
                .find(item => item.dataset.planPos === String(pos));
            const marker = [...document.querySelectorAll('[data-planning-marker]')]
                .find(item => item.dataset.planningMarker === String(pos));
            if (!row) return;
            row.classList.add('is-active');
            marker?.classList.add('is-active');
            row.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
            const select = row.querySelector('.employee_id');
            if ($(select).hasClass('select2-hidden-accessible')) $(select).select2('open');
            else select?.focus();
        }

        function drawPlanningMarkers(map) {
            const shell = document.querySelector('[data-planning-map]');
            const image = shell.querySelector('[data-planning-map-image]');
            const layer = shell.querySelector('[data-planning-map-layer]');
            if (!image.complete || !image.naturalWidth) return;
            layer.replaceChildren();
            map.positions
                .filter(position => position.top !== null && position.left !== null)
                .forEach(position => {
                    const marker = document.createElement('button');
                    marker.type = 'button';
                    marker.className = 'position-map-marker';
                    marker.dataset.planningMarker = position.pos;
                    marker.textContent = position.pos;
                    marker.style.left = (Number(position.left) * planningCoordinateScale / image.naturalWidth * 100) + '%';
                    marker.style.top = (Number(position.top) * planningCoordinateScale / image.naturalHeight * 100) + '%';
                    marker.setAttribute('aria-label', 'Pilih operator untuk pos ' + position.pos);
                    marker.addEventListener('click', () => activatePlanningPosition(position.pos));
                    layer.append(marker);
                });
            syncPlanningMarkers();
        }

        function renderPlanningMap(map) {
            const shell = document.querySelector('[data-planning-map]');
            const canvas = shell.querySelector('[data-planning-map-canvas]');
            const placeholder = shell.querySelector('[data-planning-map-placeholder]');
            const image = shell.querySelector('[data-planning-map-image]');
            const mapped = map.positions.filter(position => position.top !== null && position.left !== null).length;
            shell.hidden = false;
            shell.querySelector('[data-planning-map-title]').textContent = 'Peta ' + map.name;
            shell.querySelector('[data-planning-map-count]').textContent = mapped === map.positions.length
                ? map.positions.length + ' pos'
                : mapped + '/' + map.positions.length + ' pos dipetakan';

            if (!map.photo) {
                canvas.hidden = true;
                placeholder.hidden = false;
                return;
            }

            placeholder.hidden = true;
            canvas.hidden = false;
            image.alt = 'Peta area ' + map.name;
            image.onload = () => drawPlanningMarkers(map);
            image.src = map.photo;
            if (image.complete) drawPlanningMarkers(map);
        }

        function renderPlanningPositions(map) {
            const container = document.querySelector('.repeater-mp-container');
            if (!map?.positions?.length) {
                container.innerHTML = '<div class="empty py-3"><i class="ti ti-map-pin-off"></i><p>Pos line ini belum disiapkan.</p></div>';
                return;
            }

            container.innerHTML = map.positions.map((position, index) => {
                const pos = escapePlanningHtml(position.pos);
                const options = planningEmployeeOptions(position);
                return `<div class="planning-pos-row" data-plan-pos="${pos}">
                    <div class="planning-pos-label"><span>${pos}</span><b>Pos ${pos}</b></div>
                    <input type="hidden" name="pos[]" value="${pos}">
                    <select class="select2 form-select employee_id" name="employee_id[]" aria-label="Operator untuk pos ${pos}"
                        aria-describedby="planning-operator-hint-${index}">
                        <option value="">Pilih operator</option>${options}
                    </select>
                    <small class="text-muted" id="planning-operator-hint-${index}">${planningSkillHint(position)}</small>
                </div>`;
            }).join('');

            const wadah = $('.repeater-mp-container');
            if (window.pasangSelect2) window.pasangSelect2(wadah);
        }

        (function() {
            function bd() {
                return document.querySelector('[data-bd]');
            }

            function tutup() {
                document.querySelectorAll('.drawer').forEach(d => d.classList.remove('open'));
                if (bd()) bd().classList.remove('open');
            }

            function buka(sel) {
                const d = document.querySelector(sel);
                if (!d) return;
                d.classList.add('open');
                if (bd()) bd().classList.add('open');
            }

            document.addEventListener('click', e => {
                const kartu = e.target.closest('[data-detail]');
                if (kartu) return buka(kartu.dataset.detail);
                const pemicuForm = e.target.closest('[data-drawer]');
                if (pemicuForm) {
                    if (pemicuForm.dataset.lineId) $('#planningLine').val(pemicuForm.dataset.lineId).trigger('change');
                    if (pemicuForm.dataset.shiftId) $('#planningShift').val(pemicuForm.dataset.shiftId).trigger('change');
                    return buka('[data-form]');
                }
                if (e.target.closest('[data-close]')) tutup();
                if (e.target.matches('[data-bd]')) tutup();
            });
            document.addEventListener('keydown', e => {
                if (e.key === 'Escape') tutup();
            });
        })();

        document.addEventListener('click', function(e) {
            const edit = e.target.closest('[data-edit-planning-team]');
            const cancel = e.target.closest('[data-cancel-planning-team]');
            if (!edit && !cancel) return;

            const panel = e.target.closest('.drawer');
            const summary = panel.querySelector('[data-planning-team-summary]');
            const form = panel.querySelector('[data-planning-team-form]');
            const button = panel.querySelector('[data-edit-planning-team]');

            if (edit) {
                form.querySelectorAll('[data-planning-role]:not([data-loaded])').forEach(select => {
                    for (const employee of planningRoleOptions[select.dataset.planningRole]) {
                        if (employee.id !== select.dataset.currentId) select.add(new Option(employee.name, employee.id));
                    }
                    select.dataset.loaded = '1';
                });

                form.querySelectorAll('[data-operator-select]:not([data-loaded])').forEach(select => {
                    const current = select.value;
                    const currentLabel = select.selectedOptions[0]?.textContent;
                    const position = planningSkillPosition(select.dataset.lineId, select.dataset.pos);
                    select.innerHTML = '<option value="">Belum diisi</option>' + planningEmployeeOptions(position);
                    if (current && !employees.some(employee => employee.id === current)) {
                        select.add(new Option(currentLabel, current));
                    }
                    const currentOption = [...select.options].find(option => option.value === current);
                    if (currentOption) currentOption.defaultSelected = true;
                    select.value = current;
                    select.parentElement.querySelector('[data-operator-hint]').textContent = planningSkillHint(position);
                    select.dataset.loaded = '1';
                });
            } else {
                form.reset();
            }

            summary.hidden = Boolean(edit);
            form.hidden = !edit;
            button.hidden = Boolean(edit);
            button.setAttribute('aria-expanded', String(Boolean(edit)));
            (edit ? form.querySelector('select') : button).focus();
        });

        document.addEventListener('formdata', function(e) {
            const form = e.target;
            if (!form.matches('[data-planning-team-form]')) return;

            const operatorsChanged = [...form.querySelectorAll('[data-operator-select]')]
                .some(select => select.value !== select.dataset.currentId);
            const rolesChanged = [...form.querySelectorAll('[data-planning-role]')]
                .some(select => select.value !== '__keep');

            if (!operatorsChanged && (rolesChanged || !form.hasAttribute('data-duplicate-operators'))) {
                e.formData.delete('pos_id[]');
                e.formData.delete('employee_id[]');
            }
        }, true);

        document.addEventListener('click', function(e) {
            var tombol = e.target.closest('[data-simpan-ubah]');
            if (!tombol) return;

            var kotak = tombol.closest('[data-ubah]');
            var lineBaru = kotak.querySelector('[data-line-baru]').value;
            var shiftBaru = kotak.querySelector('[data-shift-baru]').value;

            tombol.disabled = true;

            fetch(@json(route('planning.edit')), {
                    method: 'PATCH',
                    headers: {
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content
                    },
                    body: new URLSearchParams({
                        line: kotak.dataset.line,
                        shift: kotak.dataset.shift,
                        active_from: kotak.dataset.activeFrom,
                        expired_at: kotak.dataset.expiredAt,
                        new_line: lineBaru,
                        new_shift: shiftBaru
                    })
                })
                .then(function(r) {
                    return r.json();
                })
                .then(function(d) {
                    if (d.status !== 'success') {
                        tombol.disabled = false;
                        return iziToast.error({
                            title: 'Gagal',
                            message: d.message,
                            position: 'bottomRight'
                        });
                    }
                    iziToast.success({
                        title: 'Berhasil',
                        message: d.message,
                        position: 'bottomRight'
                    });
                    // papan disusun di server, jadi dimuat ulang agar selnya pindah
                    setTimeout(function() {
                        location.reload();
                    }, 700);
                })
                .catch(function(err) {
                    tombol.disabled = false;
                    iziToast.error({
                        title: 'Gagal',
                        message: err.message,
                        position: 'bottomRight'
                    });
                });
        });

        /*
         * Kolom wajib yang di-select2 itu lebarnya 1px (select2-hidden-accessible).
         * Kalau kosong, browser menolak submit dan menempelkan pesannya ke elemen
         * 1px itu — tidak terlihat di mana pun, dan tombol Simpan terasa mati.
         * Pesannya dipindahkan ke toast, sekalian membuka pilihan yang kosong.
         */
        document.getElementById('planning-form').addEventListener('invalid', function (e) {
            var kontrol = e.target;

            if (Math.round(kontrol.getBoundingClientRect().width) > 4) return;

            e.preventDefault();

            var label = document.querySelector('label[for="' + kontrol.id + '"]');
            iziToast.error({
                title: 'Belum lengkap',
                message: 'Isi dulu ' + (label ? label.textContent.trim() : 'kolom yang wajib') + '.',
                position: 'bottomRight'
            });

            var widget = kontrol.nextElementSibling;
            if (widget && widget.classList.contains('select2')) {
                widget.scrollIntoView({ block: 'center' });
                $(kontrol).select2('open');
            }
        }, true);

        $(function() {
            // origin dibawa dari penyimpanan lokal, sama seperti halaman lain
            $('#planning-form').on('submit', function() {
                $('#origin').val(localStorage.getItem('origin_id'));
            });

            $('#planningLine').on('change', function() {
                const map = planningMaps[this.value];
                const shell = document.querySelector('[data-planning-map]');
                if (!map) {
                    shell.hidden = true;
                    document.querySelector('.repeater-mp-container').replaceChildren();
                    return;
                }
                renderPlanningPositions(map);
                renderPlanningMap(map);
            });

            $(document).on('change', '.employee_id', syncPlanningMarkers);
        });
    </script>
@endpush
