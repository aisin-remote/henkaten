@extends('layouts.root.main')

@section('main')
    <div class="toolbar">
        <div class="me-auto"><h1>{{ $machine->code }} · {{ $machine->name }}</h1><div class="sub">{{ $origin->name }} · Line saat ini: {{ $machine->line?->name ?? '—' }} · {{ $machine->is_active ? 'Aktif' : 'Nonaktif' }}</div></div>
        <a class="btn btn-light" href="{{ route('machines.index', $originId) }}"><i class="ti ti-arrow-left"></i> Master Mesin</a>
    </div>
    <section class="card">
        <div class="card-header"><div><h2 class="card-title">Riwayat mesin</h2><p class="card-subtitle">{{ $records->total() }} kejadian · Line dan identitas mesin mengikuti catatan saat kejadian</p></div></div>
        <div class="table-responsive"><table class="table">
            <thead><tr><th>Nomor kasus</th><th>Tanggal</th><th>Line saat kejadian</th><th>Abnormality</th><th>Status</th><th></th></tr></thead>
            <tbody>
                @forelse ($records as $record)
                    <tr>
                        <td class="text-nowrap"><b>{{ $record->case_number ?: '—' }}</b><small class="d-block text-muted">{{ $record->machine_label }}</small></td>
                        <td class="text-nowrap">{{ \Carbon\Carbon::parse($record->date)->format('d-m-Y H:i') }}</td>
                        <td>{{ $record->reference?->line_name ?? $record->line?->name ?? '—' }}</td><td>{{ $record->abnormality }}</td>
                        <td><span class="badge {{ $record->approval_lengkap ? 'bg-light-success' : 'bg-light-warning' }}">{{ $record->approval_lengkap ? 'Selesai' : ($record->troubleshoot ? 'Menunggu approval' : 'Menunggu troubleshoot') }}</span></td>
                        <td><a class="btn btn-sm btn-light" href="{{ route('henkaten.show', $record) }}">Lihat</a></td>
                    </tr>
                @empty
                    <tr><td colspan="6"><div class="empty"><p>Belum ada Henkaten yang dikaitkan ke mesin ini.</p></div></td></tr>
                @endforelse
            </tbody>
        </table></div>
        @if ($records->hasPages())<div class="card-body">{{ $records->links('pagination::bootstrap-5') }}</div>@endif
    </section>
@endsection
