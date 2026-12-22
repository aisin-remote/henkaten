@php
    $replacementPic = $manHenkaten->last(fn ($man) => $man->pic_after_id && $man->pic_before_id === $activePic?->employee_id)?->picAfter;
@endphp
<div class="card-header">
    @php $filledPositions = $activeEmployees->reject(fn ($emp) => ($manBorrowed ?? collect())->has($emp->employee_id) && !isset($manAfterMap[$emp->employee_id]))->count(); @endphp
    <div><h4 class="card-title">Man power</h4><p class="card-subtitle">{{ $filledPositions }} dari {{ $line->total_emp }} pos terisi</p></div>
    <span class="badge {{ $filledPositions >= $line->total_emp ? 'bg-light-success' : 'bg-light-warning' }}">{{ max(0, $line->total_emp - $filledPositions) }} pos kosong</span>
</div>
<div class="card-body pt-0" style="max-height:360px;overflow-y:auto">
    @forelse ($activeEmployees as $emp)
        @php
            $shownEmployee = $manAfterMap[$emp->employee_id] ?? $emp->employee;
            $shownName = optional($shownEmployee)->name ?? '-';
            $initials = collect(explode(' ', $shownName))->take(2)->map(fn($part) => mb_substr($part, 0, 1))->implode('');
            $positionLabel = 'Pos ' . optional($emp->pos)->pos;
            if ($line->name === 'DSAA01-02' && optional($emp->pos)->pos == '1') $positionLabel = 'HAITO';
            if ($origin->name === 'ELECTRIC' && substr($line->name, 0, 2) === 'AS' && substr($line->name, 2, 1) !== '0' && optional($emp->pos)->pos == $line->total_emp && $line->total_emp !== 1) $positionLabel = 'LAST MAN';
            $borrowed = isset($manAfterMap[$emp->employee_id]) ? null : ($manBorrowed ?? collect())->get($emp->employee_id);
            $present = $isBody || isset($manAfterMap[$emp->employee_id]) || $attendance->contains('employee_active_id', $emp->id);
        @endphp
        <div class="person">
            @if (optional($shownEmployee)->photo && is_file(public_path('uploads/doc/' . $shownEmployee->photo)))
                <img src="{{ asset('uploads/doc/' . $shownEmployee->photo) }}" alt="{{ $shownName }}" class="av" style="object-fit:cover">
            @else
                <span class="av">{{ strtoupper($initials) }}</span>
            @endif
            <div class="me-auto"><b>{{ $shownName }}</b><small>{{ $positionLabel }} · {{ optional($shownEmployee)->npk }}</small></div>
            @if ($borrowed)
                <span class="badge bg-light-warning">Backup · {{ $borrowed->henkaten->line->name }}</span>
            @else
                <span class="badge {{ $present ? 'bg-light-success' : 'bg-light-warning' }}">{{ $present ? 'Hadir' : (($checkedOut ?? collect())->contains($emp->id) ? 'Pulang' : 'Belum scan') }}</span>
            @endif
        </div>
    @empty
        <div class="empty py-4"><i class="ti ti-users-off"></i><p>Belum ada planning operator.</p><a class="btn btn-primary planning-link" href="{{ route('employeePlanning.index', $origin->id ?? null) }}">Buat planning</a></div>
    @endforelse

    <div class="d-flex gap-2 flex-wrap mt-3 pt-3" style="border-top:1px solid var(--c-line)">
        <span class="badge {{ $activePic ? 'bg-light-success' : 'bg-light-warning' }}">JP: {{ $replacementPic?->name ?? $activePic?->employee?->name ?? 'belum diisi' }}</span>
        <span class="badge {{ $activeMh ? 'bg-light-success' : 'bg-light-warning' }}">MH: {{ optional(optional($activeMh)->employee)->name ?? 'belum diisi' }}</span>
    </div>
</div>
