@extends('layouts.root.main')

@section('main')
    @php
        $initials = collect(explode(' ', $employee->name))->take(2)->map(fn($part) => mb_substr($part, 0, 1))->implode('');
        $skillRows = $skills->map(fn($row) => ['row' => $row, 'skill' => $allSkills->firstWhere('id', $row->skill_id)]);
    @endphp

    <form action="{{ route('employee.update', $employee->id) }}" method="POST" enctype="multipart/form-data" id="employeeEditForm">
        @csrf
        <div class="toolbar">
            <div class="me-auto"><h1>Edit Employee</h1><div class="sub">Ubah data & skill operator</div></div>
            <a href="{{ route('detailEmployee', $employee->id) }}" class="btn btn-light"><i class="ti ti-arrow-left"></i> Kembali</a>
            <button class="btn btn-primary" type="submit"><i class="ti ti-check"></i> Simpan</button>
        </div>

        @foreach (['success', 'error', 'warning'] as $type)
            @if (session()->has($type))
                <div class="alert alert-{{ $type === 'error' ? 'danger' : $type }} alert-dismissible fade show" role="alert">{{ session($type) }}<button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Tutup"></button></div>
            @endif
        @endforeach
        @if ($errors->any())
            <div class="alert alert-danger"><b>Data belum dapat disimpan.</b><ul class="mb-0 mt-2">@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>
        @endif

        <div class="card">
            <div class="card-body d-flex align-items-center gap-3 flex-wrap">
                @if ($employee->photo && is_file(public_path('uploads/doc/'.$employee->photo)))
                    <img src="{{ asset('uploads/doc/'.$employee->photo) }}" alt="{{ $employee->name }}" style="width:72px;height:72px;border-radius:50%;object-fit:cover">
                @else
                    <span class="av" style="width:72px;height:72px;border-radius:50%;background:var(--c-accent);color:#fff;display:grid;place-items:center;font-size:22px;font-weight:800">{{ strtoupper($initials) }}</span>
                @endif
                <div class="me-auto"><div style="font-size:1.25rem;font-weight:800">{{ $employee->name }}</div><div class="text-muted">NPK {{ $employee->npk }} · {{ $employee->role }}</div><div class="d-flex gap-1 mt-2"><span class="badge bg-light-info">{{ $employee->origin->name ?? 'Henkaten' }}</span><span class="badge bg-light-success">{{ $employee->status ?? 'Aktif' }}</span></div></div>
                <div class="text-center"><div class="text-muted" style="font-size:12px">Skill</div><div style="font-size:1.4rem;font-weight:800">{{ $skills->count() }}</div></div>
            </div>
        </div>

        <div class="tabs mt-3"><a class="on" href="#profil">Profil</a><a href="#skill">Skill</a></div>
        <div class="row g-3">
            <div class="col-12 col-lg-5" id="profil">
                <div class="card h-100"><div class="card-header"><h4 class="card-title">Data diri</h4></div><div class="card-body">
                    <div class="mb-3"><label class="form-label" for="employeeName">Nama</label><input class="form-control" id="employeeName" name="name" value="{{ old('name', $employee->name) }}" required></div>
                    <div class="mb-3"><label class="form-label" for="employeeNpk">NPK</label><input class="form-control" id="employeeNpk" name="npk" value="{{ old('npk', $employee->npk) }}" minlength="6" maxlength="6" required></div>
                    <div class="mb-3"><label class="form-label" for="employeeRole">Role</label><select class="form-select" id="employeeRole" name="role" required>@foreach (['Operator', 'JP', 'Leader', 'SPV'] as $role)<option value="{{ $role }}" @selected(old('role', $employee->role) === $role)>{{ $role }}</option>@endforeach</select></div>
                    <div><label class="form-label" for="employeePhoto">Foto</label><input class="form-control" type="file" id="employeePhoto" name="photo" accept="image/*"><small class="text-muted">Kosongkan bila foto tidak berubah. Maksimal 3 MB.</small></div>
                </div></div>
            </div>
            <div class="col-12 col-lg-7" id="skill">
                <div class="card h-100">
                    <div class="card-header"><div><h4 class="card-title">Skill</h4><p class="card-subtitle">Atur skill dan level karyawan</p></div><button class="btn btn-sm btn-light" type="button" id="addSkill"><i class="ti ti-plus"></i> Tambah skill</button></div>
                    <div class="card-body" id="skillRows">
                        @forelse ($skillRows as $item)
                            <div class="skill-row row g-2 align-items-end mb-3">
                                <div class="col"><label class="form-label">Skill</label><select class="form-select" name="skill_name[]" required><option value="0">Pilih skill</option>@foreach ($nameSkills as $option)<option value="{{ $option->name }}" @selected(optional($item['skill'])->name === $option->name)>{{ $option->name }}</option>@endforeach</select></div>
                                <div class="col-4"><label class="form-label">Level</label><select class="form-select" name="level[]" required><option value="0">Pilih</option>@foreach (range(1, 4) as $level)<option value="{{ $level }}" @selected((int) optional($item['skill'])->level === $level)>Level {{ $level }}</option>@endforeach</select></div>
                                <div class="col-auto"><button class="btn btn-light-danger remove-skill" type="button" aria-label="Hapus skill"><i class="ti ti-trash"></i></button></div>
                            </div>
                        @empty
                            <div class="empty" id="emptySkill"><i class="ti ti-certificate-off"></i><p>Belum ada skill. Tambahkan skill pertama.</p></div>
                        @endforelse
                    </div>
                </div>
            </div>
        </div>
    </form>
@endsection

@push('scripts')
    <template id="skillRowTemplate">
        <div class="skill-row row g-2 align-items-end mb-3">
            <div class="col"><label class="form-label">Skill</label><select class="form-select" name="skill_name[]" required><option value="0">Pilih skill</option>@foreach ($nameSkills as $option)<option value="{{ $option->name }}">{{ $option->name }}</option>@endforeach</select></div>
            <div class="col-4"><label class="form-label">Level</label><select class="form-select" name="level[]" required><option value="0">Pilih</option>@foreach (range(1, 4) as $level)<option value="{{ $level }}">Level {{ $level }}</option>@endforeach</select></div>
            <div class="col-auto"><button class="btn btn-light-danger remove-skill" type="button" aria-label="Hapus skill"><i class="ti ti-trash"></i></button></div>
        </div>
    </template>
    <script>
        document.getElementById('addSkill').addEventListener('click', function() {
            document.getElementById('emptySkill')?.remove();
            document.getElementById('skillRows').append(document.getElementById('skillRowTemplate').content.cloneNode(true));
        });
        document.getElementById('skillRows').addEventListener('click', function(event) {
            const button = event.target.closest('.remove-skill');
            if (button) button.closest('.skill-row').remove();
        });
    </script>
@endpush
