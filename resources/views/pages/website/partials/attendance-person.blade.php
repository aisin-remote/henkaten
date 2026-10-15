@php
    $record = optional($active->attendance)->first();
    $name = $active->employee->name ?? '-';
    $initials = collect(explode(' ', $name))->take(2)->map(fn($part) => mb_substr($part, 0, 1))->implode('');
    $status = !$record ? 'Belum Hadir' : ($record->time_out ? 'Pulang' : 'Hadir');
    $time = $record ? \Carbon\Carbon::parse($record->time_out ?: $record->time_in)->format('H:i') : null;
@endphp
<div class="person">
    @if (optional($active->employee)->photo && is_file(public_path('uploads/doc/'.$active->employee->photo)))
        <img src="{{ asset('uploads/doc/'.$active->employee->photo) }}" alt="{{ $name }}" style="width:40px;height:40px;border-radius:50%;object-fit:cover">
    @else
        <span class="av">{{ strtoupper($initials) }}</span>
    @endif
    <div class="me-auto"><b>{{ $name }}</b><small>{{ $active->employee->npk ?? '-' }} · {{ $positionLabel }}</small></div>
    <div class="dropdown">
        <button class="btn btn-sm dropdown-toggle {{ $status === 'Hadir' ? 'btn-light-success' : ($status === 'Pulang' ? 'btn-light-secondary' : 'btn-light-danger') }}" type="button" data-bs-toggle="dropdown" data-attendance-button data-id="{{ $record->id ?? '' }}" data-active-id="{{ $active->id }}" data-npk="{{ $active->employee->npk ?? '' }}">
            {{ $status }} @if ($time) · {{ $time }} @endif
        </button>
        <ul class="dropdown-menu dropdown-menu-end">
            @if (!$record || $status === 'Pulang')<li><a class="dropdown-item attendance-action" href="#" data-value="Hadir">Tandai hadir</a></li>@endif
            @if ($status === 'Hadir')<li><a class="dropdown-item attendance-action" href="#" data-value="Pulang">Tandai pulang</a></li>@endif
            @if ($record)<li><a class="dropdown-item attendance-action text-danger" href="#" data-value="Belum Hadir">Batalkan absensi</a></li>@endif
        </ul>
    </div>
</div>
