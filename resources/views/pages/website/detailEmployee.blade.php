@extends('layouts.root.main')

@section('main')
    @php
        $skillRows = $skills->map(fn($employeeSkill) => $allSkills->firstWhere('id', $employeeSkill->skill_id))->filter();
        $avgLevel = $skillRows->isNotEmpty() ? number_format($skillRows->avg(fn($skill) => (int) $skill->level), 1, ',', '.') : null;
        $initials = collect(explode(' ', trim($employee->name)))->filter()->take(2)->map(fn($part) => mb_substr($part, 0, 1))->implode('');
        $status = trim((string) $employee->status);
        $isActive = strtolower($status) === 'active';
        $statusLabel = match (strtolower($status)) {
            'active' => 'Aktif',
            'inactive', 'nonactive', 'non active' => 'Nonaktif',
            default => $status ?: 'Status belum diisi',
        };
    @endphp

    <div class="employee-detail-grid">
        <div class="toolbar">
            <h1 class="me-auto">Detail Employee</h1>
            <a href="{{ route('editEmployee', $employee->id) }}" class="btn btn-primary"><i class="ti ti-pencil" aria-hidden="true"></i> Ubah</a>
        </div>

        <section class="card" id="profil" aria-labelledby="employee-profile-title">
            <div class="card-body employee-profile-body">
                <div class="employee-identity">
                    @if ($employee->photo && is_file(public_path('uploads/doc/'.$employee->photo)))
                        <img src="{{ asset('uploads/doc/'.$employee->photo) }}" class="employee-portrait" alt="">
                    @else
                        <span class="employee-portrait" aria-hidden="true">{{ mb_strtoupper($initials) }}</span>
                    @endif
                    <div>
                        <h2 id="employee-profile-title" class="employee-profile-title">Data diri</h2>
                        <p class="employee-name">{{ $employee->name }}</p>
                        <span @class(['employee-status', 'is-active' => $isActive])>{{ $statusLabel }}</span>
                    </div>
                </div>

                <dl class="employee-profile-facts">
                    <div><dt>NPK</dt><dd class="tabular">{{ $employee->npk }}</dd></div>
                    <div><dt>Role</dt><dd>{{ $employee->role }}</dd></div>
                    <div><dt>Origin</dt><dd>{{ $employee->origin->name ?? 'Henkaten' }}</dd></div>
                </dl>
            </div>
        </section>

        <section class="card" id="skill" aria-labelledby="employee-skill-title">
            <div class="card-header employee-card-header">
                <div>
                    <h2 id="employee-skill-title" class="card-title">Skill</h2>
                    @if ($skillRows->isNotEmpty())
                        <p class="employee-skill-count">{{ $skillRows->count() }} skill terdaftar</p>
                    @endif
                </div>
                @if ($avgLevel !== null)
                    <dl class="employee-skill-average">
                        <dt>Rata-rata level</dt>
                        <dd class="tabular">{{ $avgLevel }} <span>/ 4</span></dd>
                    </dl>
                @endif
            </div>
            @if ($skillRows->isNotEmpty())
                <table class="employee-skill-matrix" aria-labelledby="employee-skill-title">
                    <thead>
                        <tr>
                            <th scope="col">Nama skill</th>
                            @for ($level = 1; $level <= 4; $level++)
                                <th scope="col" class="employee-level-header tabular" aria-label="Level {{ $level }}">
                                    <span class="employee-level-prefix">Level </span>{{ $level }}
                                </th>
                            @endfor
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($skillRows as $skill)
                            @php
                                $currentLevel = (int) $skill->level;
                            @endphp
                            <tr>
                                <th scope="row">
                                    {{ $skill->name }}
                                    @if ($currentLevel < 1 || $currentLevel > 4)
                                        <span class="employee-level-note">Level {{ $skill->level ?? '—' }}</span>
                                    @endif
                                </th>
                                @for ($level = 1; $level <= 4; $level++)
                                    <td @class(['employee-level-cell', 'is-reached' => $level < $currentLevel, 'is-current' => $level === $currentLevel])>
                                        <span class="employee-level-mark">
                                            @if ($level === $currentLevel)
                                                <i class="ti ti-check" aria-hidden="true"></i>
                                                <span class="visually-hidden">Level {{ $level }} saat ini</span>
                                            @endif
                                        </span>
                                    </td>
                                @endfor
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            @else
                <div class="empty"><i class="ti ti-certificate-off" aria-hidden="true"></i><p>Belum ada skill yang ditetapkan.</p></div>
            @endif
        </section>
    </div>
@endsection
