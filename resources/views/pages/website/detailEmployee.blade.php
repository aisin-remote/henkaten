@extends('layouts.root.main')

@section('main')
    @php
        $skillRows = $skills->map(fn($employeeSkill) => $allSkills->firstWhere('id', $employeeSkill->skill_id))->filter();
        $avgLevel = $skillRows->count() ? number_format($skillRows->avg(fn($s) => (int) $s->level), 1) : '0.0';
        $initials = collect(explode(' ', $employee->name))->take(2)->map(fn($p) => mb_substr($p, 0, 1))->implode('');
    @endphp

    <div class="toolbar">
        <div class="me-auto"><h1>Detail Employee</h1><div class="sub">Profil lengkap operator</div></div>
        <a href="{{ route('editEmployee', $employee->id) }}" class="btn btn-primary"><i class="ti ti-pencil"></i> Ubah</a>
    </div>

    @if (session()->has('success'))
        <div class="alert alert-success alert-dismissible fade show" role="alert">{{ session('success') }}<button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Tutup"></button></div>
    @endif

    <div class="card">
        <div class="card-body d-flex align-items-center gap-3 flex-wrap">
            @if ($employee->photo && is_file(public_path('uploads/doc/'.$employee->photo)))
                <img src="{{ asset('uploads/doc/'.$employee->photo) }}" alt="{{ $employee->name }}" style="width:72px;height:72px;border-radius:50%;object-fit:cover">
            @else
                <span class="av" style="width:72px;height:72px;border-radius:50%;background:var(--c-accent);color:#fff;display:grid;place-items:center;font-size:22px;font-weight:800">{{ strtoupper($initials) }}</span>
            @endif
            <div class="me-auto">
                <div style="font-size:1.25rem;font-weight:800">{{ $employee->name }}</div>
                <div class="text-muted">NPK {{ $employee->npk }} · {{ $employee->role }}</div>
                <div class="d-flex gap-1 mt-2"><span class="badge bg-light-info">{{ $employee->origin->name ?? 'Henkaten' }}</span><span class="badge {{ strtolower($employee->status ?? '') === 'active' ? 'bg-light-success' : 'bg-light-secondary' }}">{{ $employee->status ?? '-' }}</span></div>
            </div>
            <div class="d-flex gap-4 text-center">
                <div><div class="text-muted" style="font-size:12px">Skill</div><div style="font-size:1.4rem;font-weight:800">{{ $skillRows->count() }}</div></div>
                <div><div class="text-muted" style="font-size:12px">Rata-rata level</div><div style="font-size:1.4rem;font-weight:800">{{ $avgLevel }}</div></div>
            </div>
        </div>
    </div>

    <div class="tabs mt-3"><a class="on" href="#profil">Profil</a><a href="#skill">Skill</a></div>
    <div class="row g-3" id="profil">
        <div class="col-12 col-lg-5">
            <div class="card h-100"><div class="card-header"><h4 class="card-title">Data diri</h4></div><div class="card-body">
                <div class="mb-3"><div class="form-label">Nama</div><b>{{ $employee->name }}</b></div>
                <div class="mb-3"><div class="form-label">NPK</div><span>{{ $employee->npk }}</span></div>
                <div class="mb-3"><div class="form-label">Role</div><span>{{ $employee->role }}</span></div>
                <div><div class="form-label">Status</div><span>{{ $employee->status ?? '-' }}</span></div>
            </div></div>
        </div>
        <div class="col-12 col-lg-7" id="skill">
            <div class="card h-100"><div class="card-header"><h4 class="card-title">Skill</h4></div><div class="table-responsive"><table class="table"><tbody>
                @forelse ($skillRows as $skill)
                    <tr><td><b>{{ $skill->name }}</b></td><td style="width:180px"><div class="bar"><span style="width:{{ min(100, ((int) $skill->level) * 25) }}%"></span></div></td><td class="text-end"><span class="badge bg-light-info">Level {{ $skill->level }}</span></td></tr>
                @empty
                    <tr><td><div class="empty"><i class="ti ti-certificate-off"></i><p>Belum ada skill yang ditetapkan.</p></div></td></tr>
                @endforelse
            </tbody></table></div></div>
        </div>
    </div>
@endsection
