@extends('layouts.root.main')

@section('main')
    @php
        $initials = collect(explode(' ', trim($employee->name)))->filter()->take(2)->map(fn($part) => mb_substr($part, 0, 1))->implode('');
        $status = trim((string) $employee->status);
        $isActive = strtolower($status) === 'active';
        $statusLabel = match (strtolower($status)) {
            'active' => 'Aktif',
            'inactive', 'nonactive', 'non active' => 'Nonaktif',
            default => $status ?: 'Status belum diisi',
        };
        $skillRows = old('name') !== null
            ? collect(old('skill_name', []))->map(fn($name, $index) => ['name' => $name, 'level' => old("level.$index")])
            : $skills->map(function ($row) use ($allSkills) {
                $skill = $allSkills->firstWhere('id', $row->skill_id);
                return ['name' => $skill?->name, 'level' => $skill?->level];
            });
    @endphp

    <form action="{{ route('employee.update', $employee->id) }}" method="POST" enctype="multipart/form-data" class="employee-detail-grid" id="employeeEditForm">
        @csrf
        <div class="toolbar">
            <h1 class="me-auto">Edit Employee</h1>
            <a href="{{ route('detailEmployee', $employee->id) }}" class="btn btn-light"><i class="ti ti-arrow-left" aria-hidden="true"></i> Kembali</a>
            <button class="btn btn-primary" type="submit"><i class="ti ti-check" aria-hidden="true"></i> Simpan</button>
        </div>

        @if ($errors->any())
            <div class="alert alert-danger" role="alert">
                <b>Data belum dapat disimpan.</b>
                <ul class="mb-0 mt-2">
                    @foreach ($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        <section class="card" id="profil" aria-labelledby="employee-edit-profile-title">
            <div class="card-body employee-profile-body employee-edit-profile">
                <div class="employee-identity">
                    @if ($employee->photo && is_file(public_path('uploads/doc/'.$employee->photo)))
                        <img src="{{ asset('uploads/doc/'.$employee->photo) }}" class="employee-portrait" alt="">
                    @else
                        <span class="employee-portrait" aria-hidden="true">{{ mb_strtoupper($initials) }}</span>
                    @endif
                    <div>
                        <h2 id="employee-edit-profile-title" class="employee-profile-title">Data diri</h2>
                        <p class="employee-name">{{ $employee->name }}</p>
                        <div class="employee-edit-origin">
                            <span>{{ $employee->origin->name ?? 'Henkaten' }}</span>
                            <span @class(['employee-status', 'is-active' => $isActive])>{{ $statusLabel }}</span>
                        </div>
                    </div>
                </div>

                <div class="employee-edit-fields">
                    <div>
                        <label class="form-label" for="employeeName">Nama</label>
                        <input class="form-control" id="employeeName" name="name" value="{{ old('name', $employee->name) }}" required>
                    </div>
                    <div>
                        <label class="form-label" for="employeeNpk">NPK</label>
                        <input class="form-control" id="employeeNpk" name="npk" value="{{ old('npk', $employee->npk) }}" minlength="6" maxlength="6" required>
                    </div>
                    <div>
                        <label class="form-label" for="employeeRole">Role</label>
                        <select class="form-select" id="employeeRole" name="role" required>
                            @foreach (['Operator', 'JP', 'Leader', 'SPV'] as $role)
                                <option value="{{ $role }}" @selected(old('role', $employee->role) === $role)>{{ $role }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label class="form-label" for="employeePhoto">Foto <span class="employee-photo-limit">· Maks. 3 MB</span></label>
                        <input class="form-control" type="file" id="employeePhoto" name="photo" accept="image/*">
                    </div>
                </div>
            </div>
        </section>

        <section class="card" id="skill" aria-labelledby="employee-edit-skill-title">
            <div class="card-header employee-card-header">
                <h2 id="employee-edit-skill-title" class="card-title">Skill</h2>
                <button class="btn btn-sm btn-light" type="button" id="addSkill"><i class="ti ti-plus" aria-hidden="true"></i> Tambah skill</button>
            </div>
            <div class="employee-edit-skill-header employee-edit-skill-grid" aria-hidden="true">
                <span>Nama skill</span>
                <div class="employee-edit-levels">
                    @for ($level = 1; $level <= 4; $level++)
                        <span>Level {{ $level }}</span>
                    @endfor
                </div>
            </div>
            <div id="skillRows">
                @foreach ($skillRows->values() as $index => $item)
                    @include('pages.website.partials.employee-skill-edit-row', ['rowId' => $index, 'item' => $item])
                @endforeach
            </div>
            <div class="empty" id="emptySkill" @if ($skillRows->isNotEmpty()) hidden @endif>
                <i class="ti ti-certificate-off" aria-hidden="true"></i><p>Belum ada skill yang ditetapkan.</p>
            </div>
        </section>
    </form>
@endsection

@push('scripts')
    <template id="skillRowTemplate">
        @include('pages.website.partials.employee-skill-edit-row', ['rowId' => 'new', 'item' => ['name' => null, 'level' => null]])
    </template>
    <script>
        const skillRows = document.getElementById('skillRows');
        const addSkill = document.getElementById('addSkill');
        const emptySkill = document.getElementById('emptySkill');
        const skillPicker = row => row.querySelector('.select2-selection') || row.querySelector('select');
        let nextSkillRow = skillRows.children.length;

        addSkill.addEventListener('click', () => {
            const row = document.getElementById('skillRowTemplate').content.firstElementChild.cloneNode(true);
            row.querySelectorAll('input[type="radio"]').forEach(input => {
                input.name = 'employeeLevelChoice' + nextSkillRow;
            });
            nextSkillRow++;
            skillRows.append(row);
            emptySkill.hidden = true;
            window.pasangSelect2?.(row);
            skillPicker(row).focus();
        });

        skillRows.addEventListener('change', event => {
            if (event.target.type !== 'radio') return;
            const row = event.target.closest('.employee-edit-skill-row');
            const selected = Number(event.target.value);
            row.querySelector('[name="level[]"]').value = event.target.value;

            row.querySelectorAll('.employee-level-cell').forEach((cell, index) => {
                const level = index + 1;
                cell.classList.toggle('is-reached', level < selected);
                cell.classList.toggle('is-current', level === selected);
            });
        });

        skillRows.addEventListener('click', event => {
            const button = event.target.closest('.remove-skill');
            if (!button) return;
            const row = button.closest('.employee-edit-skill-row');
            const adjacentRow = row.nextElementSibling || row.previousElementSibling;
            row.remove();
            emptySkill.hidden = skillRows.children.length > 0;
            (adjacentRow ? skillPicker(adjacentRow) : addSkill).focus();
        });
    </script>
@endpush
