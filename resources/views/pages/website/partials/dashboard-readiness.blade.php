@php
    $totalPositions = $lines->sum(fn($line) => $line->position->count());
    $missingMh = $lines->pluck('id')->diff($activeMhs->pluck('line_id'))->count();
@endphp
<div><div class="d-label">Pos terisi</div><b>{{ $activeEmployees->count() }}<span class="unit">/{{ $totalPositions }}</span></b></div>
<div><div class="d-label">JP</div><b>{{ $activePics->count() }}<span class="unit">/{{ $lines->count() }}</span></b></div>
<div><div class="d-label">MH</div><b>{{ $lines->count() - $missingMh }}<span class="unit">/{{ $lines->count() }}</span></b></div>
@if ($missingMh > 0)
    <div class="topcard-warning"><div class="text-muted">{{ $missingMh }} line belum ada MH</div><a href="{{ route('employeePlanning.index', request()->route('originId')) }}" class="fw-bold text-decoration-underline">Atur sekarang</a></div>
@endif
