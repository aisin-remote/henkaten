@extends('layouts.root.main')

@section('main')
    <div class="toolbar">
        <div class="me-auto">
            <h1>Riwayat attendance</h1>
            <div class="sub">{{ $origin->name }} · Kehadiran operator dan PIC / JP per shift</div>
        </div>
        <a class="btn btn-light" href="{{ route('attendance.index', $originId) }}"><i class="ti ti-arrow-left"></i> Attendance saat ini</a>
    </div>

    <div class="card mb-3">
        <div class="card-body">
            <form action="{{ route('attendance.history', $originId) }}" method="GET" class="attendance-history-filters position-relative row g-3 align-items-end">
                <div class="col-12 col-sm-6 col-lg-2">
                    <label class="form-label" for="attendanceHistoryDate">Tanggal mulai shift</label>
                    <input class="form-control" type="date" id="attendanceHistoryDate" name="date" required
                        max="{{ now()->toDateString() }}" value="{{ $attendanceFilters['date'] }}">
                </div>
                <div class="col-12 col-sm-6 col-lg-2">
                    <label class="form-label" for="attendanceHistoryShift">Shift</label>
                    <div class="position-relative attendance-history-select">
                    <select class="form-select" id="attendanceHistoryShift" name="shift">
                        <option value="">Semua shift</option>
                        @foreach ($shifts as $item)
                            <option value="{{ $item->id }}" @selected($attendanceFilters['shift'] === $item->id)>{{ $item->displayLabel() }}</option>
                        @endforeach
                    </select>
                    </div>
                </div>
                <div class="col-12 col-sm-6 col-lg-2">
                    <label class="form-label" for="attendanceHistoryLine">Line</label>
                    <div class="position-relative attendance-history-select">
                    <select class="form-select" id="attendanceHistoryLine" name="line">
                        <option value="">Semua line</option>
                        @foreach ($lines as $item)
                            <option value="{{ $item->id }}" @selected($attendanceFilters['line'] === $item->id)>{{ $item->name }}</option>
                        @endforeach
                    </select>
                    </div>
                </div>
                <div class="col-12 col-sm-6 col-lg-2">
                    <label class="form-label" for="attendanceHistoryStatus">Status</label>
                    <div class="position-relative attendance-history-select">
                    <select class="form-select" id="attendanceHistoryStatus" name="status">
                        <option value="">Semua status</option>
                        @foreach (['present' => 'Hadir', 'checked_out' => 'Sudah pulang', 'not_scanned' => 'Belum scan'] as $value => $label)
                            <option value="{{ $value }}" @selected($attendanceFilters['status'] === $value)>{{ $label }}</option>
                        @endforeach
                    </select>
                    </div>
                </div>
                <div class="col-12 col-lg-4">
                    <label class="form-label" for="attendanceHistorySearch">Karyawan</label>
                    <input class="form-control" type="search" id="attendanceHistorySearch" name="q" maxlength="100"
                        placeholder="Cari nama atau NPK" value="{{ $attendanceFilters['q'] }}">
                </div>
                <div class="col-12 d-flex flex-wrap gap-2 align-items-center">
                    <label class="text-muted mb-0" for="attendanceHistoryPerPage">Data per halaman</label>
                    <div class="position-relative attendance-history-select" style="width:120px">
                    <select class="form-select" id="attendanceHistoryPerPage" name="per_page">
                        @foreach (['10', '25', '50', '100', 'all'] as $size)
                            <option value="{{ $size }}" @selected($attendanceFilters['per_page'] === $size)>{{ $size === 'all' ? 'Semua' : $size }}</option>
                        @endforeach
                    </select>
                    </div>
                    <a class="btn btn-light ms-auto" href="{{ route('attendance.history', $originId) }}">Reset</a>
                    <button class="btn btn-primary" type="submit"><i class="ti ti-filter"></i> Terapkan</button>
                </div>
            </form>
        </div>
    </div>

    <div class="kpis">
        <div class="kpi"><div class="k">Dijadwalkan</div><div class="v">{{ $historySummary['scheduled'] }}</div><div class="d">{{ $attendanceDate->translatedFormat('j F Y') }}</div></div>
        <div class="kpi"><div class="k">Hadir</div><div class="v text-success">{{ $historySummary['present'] }}</div><div class="d">termasuk yang sudah pulang</div></div>
        <div class="kpi"><div class="k">Belum scan</div><div class="v {{ $historySummary['not_scanned'] ? 'text-warning' : '' }}">{{ $historySummary['not_scanned'] }}</div><div class="d">belum ada catatan absensi</div></div>
        <div class="kpi"><div class="k">Sudah pulang</div><div class="v">{{ $historySummary['checked_out'] }}</div><div class="d">memiliki catatan jam pulang</div></div>
    </div>

    <section class="card">
        <div class="card-header">
            <div><h4 class="card-title">Rincian kehadiran</h4><p class="card-subtitle">{{ number_format($historyRows->total(), 0, ',', '.') }} data · Shift malam mengikuti tanggal mulai shift</p></div>
        </div>
        <div class="table-responsive">
            <table class="table" id="attendanceHistoryTable">
                <thead><tr><th>Karyawan</th><th>Shift</th><th>Line</th><th>Penempatan</th><th>Masuk</th><th>Pulang</th><th>Status</th></tr></thead>
                <tbody>
                    @forelse ($historyRows as $row)
                        <tr>
                            <td><b>{{ $row->employee_name }}</b><div class="text-muted small">{{ $row->npk }}</div></td>
                            <td>{{ $row->shift_name }}</td>
                            <td>{{ $row->line_name ?: '—' }}</td>
                            <td>{{ $row->role === 'Operator' ? $row->position : $row->role }}</td>
                            <td class="text-nowrap">{{ $row->time_in ?: '—' }}</td>
                            <td class="text-nowrap">{{ $row->time_out ?: '—' }}</td>
                            <td>
                                <span @class(['badge', 'bg-light-success' => $row->status === 'present', 'bg-light-secondary' => $row->status === 'checked_out', 'bg-light-warning' => $row->status === 'not_scanned'])>
                                    {{ ['present' => 'Hadir', 'checked_out' => 'Sudah pulang', 'not_scanned' => 'Belum scan'][$row->status] }}
                                </span>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="7"><div class="empty"><i class="ti ti-calendar-off"></i><p>Tidak ada penempatan yang cocok dengan tanggal dan filter ini.</p></div></td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if ($historyRows->hasPages())
            <div class="card-body pb-0">{{ $historyRows->onEachSide(1)->links('pagination::bootstrap-5') }}</div>
        @endif
    </section>
@endsection
