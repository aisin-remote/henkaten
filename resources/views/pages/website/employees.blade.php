@extends('layouts.root.main')

@section('main')
    @php
        $byLine = $employees->groupBy('line_id');
        $totalPositions = $lines->sum(fn($line) => $line->position->count());
        $filledPositions = $employees->whereNotNull('pos_id')->count();
        $fullLines = $lines->filter(fn($line) => $byLine->get($line->id, collect())->whereNotNull('pos_id')->count() >= $line->position->count())->count();
    @endphp

    <div class="toolbar">
        <div class="me-auto"><h1>Active Employee</h1><div class="sub">Operator yang sedang bertugas · {{ $shift->name ?? 'Shift aktif' }}</div></div>
        <div class="search"><i class="ti ti-search"></i><input class="form-control form-control-sm" type="search" id="employeeSearch" placeholder="Cari operator..."></div>
        <a href="{{ route('employeePlanning.index', request()->route('originId')) }}" class="btn btn-primary"><i class="ti ti-calendar-plus"></i> Atur planning</a>
    </div>

    <div class="kpis">
        <div class="kpi"><div class="k">Operator bertugas</div><div class="v">{{ $employees->count() }}</div><div class="d">{{ $shift->name ?? 'shift aktif' }}</div></div>
        <div class="kpi"><div class="k">Pos terisi</div><div class="v {{ $filledPositions < $totalPositions ? 'text-warning' : 'text-success' }}">{{ $filledPositions }} / {{ $totalPositions }}</div><div class="d">{{ max(0, $totalPositions - $filledPositions) }} pos kosong</div></div>
        <div class="kpi"><div class="k">Line penuh</div><div class="v text-success">{{ $fullLines }}</div><div class="d">dari {{ $lines->count() }} line</div></div>
        <div class="kpi"><div class="k">Belum ditempatkan</div><div class="v {{ $employees->whereNull('pos_id')->count() ? 'text-danger' : '' }}">{{ $employees->whereNull('pos_id')->count() }}</div><div class="d">perlu dicek</div></div>
    </div>

    <div class="row g-3" id="activeEmployeeGrid">
        @forelse ($lines as $line)
            @php
                $lineEmployees = $byLine->get($line->id, collect())->sortBy(fn($active) => (int) optional($active->pos)->pos);
                $lineShifts = $lineEmployees->pluck('shift')->filter()->unique('id');
                $capacity = $line->position->count();
                $gap = max(0, $capacity - $lineEmployees->whereNotNull('pos_id')->count());
            @endphp
            <div class="col-12 col-xl-6 active-line" data-search="{{ strtolower($line->name.' '.$lineEmployees->pluck('employee.name')->implode(' ')) }}">
                <div class="card h-100">
                    <div class="card-header">
                        <div>
                            <div class="d-flex align-items-center flex-wrap gap-2">
                                <h4 class="card-title">{{ $line->name }}</h4>
                                @foreach ($lineShifts as $lineShift)
                                    <span class="badge bg-light-info">{{ $lineShift->displayLabel() }}</span>
                                @endforeach
                            </div>
                            <p class="card-subtitle">{{ $lineEmployees->count() }} dari {{ $capacity }} pos terisi</p>
                        </div>
                        <span class="badge {{ $gap ? 'bg-light-warning' : 'bg-light-success' }}">{{ $gap ? $gap.' pos kosong' : 'Lengkap' }}</span>
                    </div>
                    <div class="card-body pt-0">
                        @forelse ($lineEmployees as $active)
                            @php
                                $name = $active->employee->name ?? '-';
                                $initials = collect(explode(' ', $name))->take(2)->map(fn($p) => mb_substr($p, 0, 1))->implode('');
                            @endphp
                            <a class="person" href="{{ route('detailEmployee', $active->employee_id) }}">
                                @if (optional($active->employee)->photo && is_file(public_path('uploads/doc/'.$active->employee->photo)))
                                    <img src="{{ asset('uploads/doc/'.$active->employee->photo) }}" alt="{{ $name }}" style="width:40px;height:40px;border-radius:50%;object-fit:cover">
                                @else
                                    <span class="av">{{ strtoupper($initials) }}</span>
                                @endif
                                <span class="me-auto"><b>{{ $name }}</b><small>{{ optional($active->pos)->pos ? 'Pos '.optional($active->pos)->pos : 'Belum ada pos' }}</small></span>
                                <span class="badge bg-light-success">Aktif</span>
                            </a>
                        @empty
                            <div class="empty"><i class="ti ti-users-off"></i><p>Belum ada operator pada line ini.</p></div>
                        @endforelse
                    </div>
                </div>
            </div>
        @empty
            <div class="col-12"><div class="card"><div class="empty"><i class="ti ti-layout-grid-remove"></i><p>Belum ada line untuk origin ini.</p></div></div></div>
        @endforelse
    </div>
@endsection

@push('scripts')
    <script>
        document.getElementById('employeeSearch')?.addEventListener('input', function() {
            const query = this.value.trim().toLowerCase();
            document.querySelectorAll('.active-line').forEach(card => card.hidden = !card.dataset.search.includes(query));
        });
    </script>
@endpush
