@extends('layouts.root.main')

@section('main')
    @if ($errors->any())
        <div class="alert alert-danger"><b>Data belum dapat disimpan.</b><ul class="mb-0 mt-2">@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>
    @endif

    <div class="toolbar">
        <div class="me-auto"><h1>Master Employee</h1><div class="sub">Seluruh karyawan terdaftar</div></div>
        <form class="search" method="GET" action="{{ url()->current() }}"><i class="ti ti-search"></i><input type="search" class="form-control form-control-sm" name="q" value="{{ request('q') }}" placeholder="Cari karyawan..."></form>
        <button class="btn btn-primary" type="button" data-drawer-open><i class="ti ti-plus"></i> Tambah karyawan</button>
    </div>

    <div class="kpis">
        <div class="kpi"><div class="k">Total</div><div class="v">{{ $totalEmployees }}</div><div class="d">terdaftar</div></div>
        <div class="kpi"><div class="k">Aktif</div><div class="v text-success">{{ $activeCount }}</div><div class="d">dipakai sekarang</div></div>
        <div class="kpi"><div class="k">Ditambah bulan ini</div><div class="v">{{ $newThisMonth }}</div><div class="d">entri baru</div></div>
        <div class="kpi"><div class="k">Tanpa skill</div><div class="v {{ $withoutSkill ? 'text-warning' : '' }}">{{ $withoutSkill }}</div><div class="d">perlu dilengkapi</div></div>
    </div>

    <div class="card">
        <div class="table-responsive"><table class="table" id="employeeTable">
            <thead><tr><th>Nama</th><th>NPK</th><th>Role</th><th>Status</th><th>Skill</th><th class="text-end">Aksi</th></tr></thead>
            <tbody>
                @forelse ($masterEmployee as $emp)
                    @php
                        $initials = collect(explode(' ', $emp->name))->take(2)->map(fn($part) => mb_substr($part, 0, 1))->implode('');
                        $isActive = strtolower($emp->status ?? '') === 'active';
                        $statusAction = $isActive ? 'Nonaktifkan' : 'Aktifkan';
                    @endphp
                    <tr>
                        <td><div class="d-flex align-items-center gap-2">@if ($emp->photo && is_file(public_path('uploads/doc/'.$emp->photo)))<img src="{{ asset('uploads/doc/'.$emp->photo) }}" alt="{{ $emp->name }}" style="width:34px;height:34px;border-radius:50%;object-fit:cover">@else<span class="av" style="width:34px;height:34px;border-radius:50%;background:var(--c-surface);display:grid;place-items:center;font-size:11px;font-weight:800">{{ strtoupper($initials) }}</span>@endif<b>{{ $emp->name }}</b></div></td>
                        <td><span class="text-muted">{{ $emp->npk }}</span></td>
                        <td>{{ $emp->role }}</td>
                        <td><span class="badge {{ $isActive ? 'bg-light-success' : 'bg-light-secondary' }}">{{ $isActive ? 'Aktif' : 'Nonaktif' }}</span></td>
                        <td>{{ $emp->employee_skill_count }}</td>
                        <td class="text-end text-nowrap"><span class="row-act">
                            <a class="btn btn-sm btn-light" href="{{ route('detailEmployee', $emp->id) }}" title="Detail"><i class="ti ti-eye"></i></a>
                            <a class="btn btn-sm btn-light-secondary" href="{{ route('editEmployee', $emp->id) }}" title="Ubah"><i class="ti ti-pencil"></i></a>
                            <form action="{{ route('employee.status', $emp->id) }}" method="POST" class="d-inline"
                                data-confirm="{{ $statusAction }} karyawan {{ $emp->name }}? Riwayat tetap tersimpan."
                                data-confirm-title="{{ $statusAction }} karyawan" data-confirm-button="{{ $statusAction }}">@csrf @method('PATCH')
                                <input type="hidden" name="is_active" value="{{ (int) !$isActive }}">
                                <button class="btn btn-sm btn-light" type="submit" title="{{ $statusAction }}" aria-label="{{ $statusAction }} {{ $emp->name }}"><i class="ti {{ $isActive ? 'ti-ban' : 'ti-player-play' }}"></i></button>
                            </form>
                            <form action="{{ route('employee.destroy', $emp->id) }}" method="POST" class="d-inline"
                                data-confirm="Hapus karyawan {{ $emp->name }}? Data ini tidak dapat dikembalikan."
                                data-confirm-title="Hapus karyawan" data-confirm-button="Hapus">@csrf @method('DELETE')<button class="btn btn-sm btn-light-danger" type="submit" title="Hapus"><i class="ti ti-trash"></i></button></form>
                        </span></td>
                    </tr>
                @empty
                    <tr><td colspan="6"><div class="empty"><i class="ti ti-users-off"></i><p>Belum ada karyawan terdaftar.</p><button class="btn btn-primary" type="button" data-drawer-open><i class="ti ti-plus"></i> Tambah karyawan</button></div></td></tr>
                @endforelse
            </tbody>
        </table></div>
        @if ($masterEmployee->hasPages() || $masterEmployee->isNotEmpty())
            <div class="card-header gap-3 flex-wrap" style="border-bottom:0;border-top:1px solid var(--c-line)">
                <small class="text-muted me-auto">Menampilkan {{ $masterEmployee->firstItem() }}–{{ $masterEmployee->lastItem() }} dari {{ $masterEmployee->total() }} data</small>
                {{ $masterEmployee->onEachSide(1)->links('pagination::bootstrap-5') }}
            </div>
        @endif
    </div>

    <div class="drawer {{ $errors->any() ? 'open' : '' }}" id="employeeDrawer">
        <form action="{{ route('employee.store') }}" method="POST" enctype="multipart/form-data" class="d-flex flex-column h-100" id="employeeForm">@csrf
            <div class="drawer-head"><div><h5 class="mb-0">Tambah karyawan</h5><small class="text-muted">Isi profil dan skill awal</small></div><button class="btn btn-light btn-sm" type="button" data-drawer-close aria-label="Tutup"><i class="ti ti-x"></i></button></div>
            <div class="drawer-body">
                <input type="hidden" name="origin" id="employeeOrigin">
                <div class="mb-3"><label class="form-label" for="newEmployeeName">Nama karyawan</label><input class="form-control" id="newEmployeeName" name="name" value="{{ old('name') }}" required></div>
                <div class="mb-3"><label class="form-label" for="newEmployeeNpk">NPK</label><input class="form-control" id="newEmployeeNpk" name="npk" value="{{ old('npk') }}" minlength="6" maxlength="6" required></div>
                <div class="mb-3"><label class="form-label" for="newEmployeeRole">Role</label><select class="form-select" id="newEmployeeRole" name="role" required><option value="">Pilih role</option>@foreach (['Operator', 'JP', 'Leader', 'SPV'] as $role)<option value="{{ $role }}" @selected(old('role') === $role)>{{ $role }}</option>@endforeach</select></div>
                <div class="mb-4"><label class="form-label" for="newEmployeePhoto">Foto</label><input class="form-control" type="file" id="newEmployeePhoto" name="photo" accept="image/*" required><small class="text-muted">JPG, PNG, atau WebP. Maksimal 3 MB.</small></div>
                <div class="d-flex align-items-center justify-content-between mb-2"><div><h6 class="mb-0">Skill</h6><small class="text-muted">Minimal satu skill bila sudah tersedia</small></div><button class="btn btn-sm btn-light" type="button" id="addEmployeeSkill"><i class="ti ti-plus"></i> Tambah</button></div>
                <div id="employeeSkillRows">
                    <div class="skill-row row g-2 align-items-end mb-3">
                        <div class="col"><label class="form-label">Skill</label><select class="form-select" name="skill_name[]"><option value="0">Pilih skill</option>@foreach ($skills as $skill)<option value="{{ $skill }}">{{ $skill }}</option>@endforeach</select></div>
                        <div class="col-4"><label class="form-label">Level</label><select class="form-select" name="level[]"><option value="0">Pilih</option>@foreach (range(1, 4) as $level)<option value="{{ $level }}">{{ $level }}</option>@endforeach</select></div>
                        <div class="col-auto"><button class="btn btn-light-danger remove-employee-skill" type="button"><i class="ti ti-trash"></i></button></div>
                    </div>
                </div>
            </div>
            <div class="drawer-foot"><button class="btn btn-primary flex-fill" type="submit"><i class="ti ti-check"></i> Simpan</button><button class="btn btn-light" type="button" data-drawer-close>Batal</button></div>
        </form>
    </div>
    <div class="drawer-bd {{ $errors->any() ? 'open' : '' }}" id="employeeBackdrop"></div>
@endsection

@push('scripts')
    <template id="employeeSkillTemplate"><div class="skill-row row g-2 align-items-end mb-3"><div class="col"><label class="form-label">Skill</label><select class="form-select" name="skill_name[]"><option value="0">Pilih skill</option>@foreach ($skills as $skill)<option value="{{ $skill }}">{{ $skill }}</option>@endforeach</select></div><div class="col-4"><label class="form-label">Level</label><select class="form-select" name="level[]"><option value="0">Pilih</option>@foreach (range(1, 4) as $level)<option value="{{ $level }}">{{ $level }}</option>@endforeach</select></div><div class="col-auto"><button class="btn btn-light-danger remove-employee-skill" type="button"><i class="ti ti-trash"></i></button></div></div></template>
    <script>
        (function() {
            const drawer = document.getElementById('employeeDrawer');
            const backdrop = document.getElementById('employeeBackdrop');
            const open = () => { drawer.classList.add('open'); backdrop.classList.add('open'); };
            const close = () => { drawer.classList.remove('open'); backdrop.classList.remove('open'); };
            document.addEventListener('click', e => { if (e.target.closest('[data-drawer-open]')) open(); if (e.target.closest('[data-drawer-close]') || e.target === backdrop) close(); });
            document.addEventListener('keydown', e => { if (e.key === 'Escape') close(); });
            document.getElementById('employeeOrigin').value = localStorage.getItem('origin_id') || '';
            document.getElementById('addEmployeeSkill').addEventListener('click', () => document.getElementById('employeeSkillRows').append(document.getElementById('employeeSkillTemplate').content.cloneNode(true)));
            document.getElementById('employeeSkillRows').addEventListener('click', e => { const b = e.target.closest('.remove-employee-skill'); if (b && document.querySelectorAll('#employeeSkillRows .skill-row').length > 1) b.closest('.skill-row').remove(); });
        })();
    </script>
@endpush
