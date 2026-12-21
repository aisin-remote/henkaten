            @php
                $minimumByPosition = collect($minimumSkills ?? [])->where('line_id', $line->id)->groupBy('pos');
                $candidates = $employees->filter(fn ($employee) => strtolower((string) $employee->status) === 'active')->sortBy('name', SORT_NATURAL | SORT_FLAG_CASE);
                $locationsByEmployee = $originAssignments->groupBy('employee_id')->map(fn ($rows) => $rows->pluck('line_id')->unique());
            @endphp
            @foreach ($activeEmployees->sortBy(fn ($assignment) => optional($assignment->pos)->pos) as $assignment)
                @php
                    $position = (string) $assignment->pos?->pos;
                    $requirements = $minimumByPosition->get($position, collect());
                    $validRequirements = $requirements->every(fn ($requirement) => $requirement->skill?->origin_id === $line->origin_id);
                    $available = $candidates->reject(fn ($employee) => $employee->id === $assignment->employee_id);
                    $recommended = $requirements->isEmpty() || !$validRequirements ? collect() : $available->filter(fn ($employee) =>
                        $employee->minimumSkillError($line, $position, $requirements) === null);
                    $other = $available->reject(fn ($employee) => $recommended->contains('id', $employee->id));
                    $groups = $requirements->isEmpty() ? ['' => $available] : [
                        'Memenuhi minimum skill' => $recommended,
                        'Pilihan lainnya' => $other,
                    ];
                @endphp
                <div class="hk-grid hk-man-grid hk-man-assignment rounded-3 p-3">
                    <div>
                        <div class="hk-label">Operator saat ini</div>
                        <strong>{{ $assignment->employee->name }} · Pos {{ $assignment->pos?->pos }}</strong>
                        <input type="hidden" name="before[]" value="{{ $assignment->employee_id }}">
                    </div>
                    <div>
                        <label class="hk-label" for="man-replacement-{{ $assignment->id }}">Operator pengganti</label>
                        <select id="man-replacement-{{ $assignment->id }}" class="form-select select2" name="after[]" data-man-replacement data-man-original="{{ $assignment->employee_id }}" style="width:100%">
                            <option value="">Tanpa pergantian</option>
                            @foreach ($groups as $label => $options)
                                @continue($options->isEmpty())
                                @if ($label)<optgroup label="{{ $label }}">@endif
                                @foreach ($options as $employee)
                                    @php $locations = $locationsByEmployee->get($employee->id, collect()); @endphp
                                    <option value="{{ $employee->id }}" data-source-lines="{{ $locations->reject(fn ($id) => $id === $line->id)->implode(',') }}">
                                        {{ $employee->name }}{{ $locations->isNotEmpty() ? ' · '.$daftarLine->whereIn('id', $locations)->pluck('name')->implode(', ') : ' · '.$employee->role }}
                                    </option>
                                @endforeach
                                @if ($label)</optgroup>@endif
                            @endforeach
                        </select>
                        <small class="text-muted d-block mt-1">
                            @if ($requirements->isEmpty())
                                Minimum skill belum diatur.
                            @elseif (!$validRequirements)
                                Minimum skill perlu diperiksa.
                            @elseif ($recommended->isEmpty())
                                Belum ada kandidat yang memenuhi seluruh minimum skill.
                            @else
                                {{ $recommended->count() }} kandidat memenuhi seluruh minimum skill.
                            @endif
                        </small>
                    </div>
                </div>
            @endforeach
            @if ($activePic)
                <div class="hk-grid hk-man-grid hk-man-assignment rounded-3 p-3">
                    <div><div class="hk-label">JP saat ini</div><strong>{{ $activePic->employee?->name }}</strong>
                        <input type="hidden" name="picBefore" value="{{ $activePic->employee_id }}">
                    </div>
                    <div>
                        <label class="hk-label" for="man-pic-replacement">JP pengganti</label>
                        <select id="man-pic-replacement" class="form-select select2" name="picAfter" data-man-replacement data-man-original="jp-{{ $activePic->employee_id }}" style="width:100%">
                            <option value="">Tanpa pergantian</option>
                            @foreach ($candidates as $employee)
                                @continue($employee->id === $activePic->employee_id)
                                @php $locations = $locationsByEmployee->get($employee->id, collect()); @endphp
                                <option value="{{ $employee->id }}" data-source-lines="{{ $locations->reject(fn ($id) => $id === $line->id)->implode(',') }}">{{ $employee->name }}{{ $locations->isNotEmpty() ? ' · '.$daftarLine->whereIn('id', $locations)->pluck('name')->implode(', ') : ' · '.$employee->role }}</option>
                            @endforeach
                        </select>
                    </div>
                </div>
            @endif
        @if ($activeEmployees->isEmpty())
            <p class="text-muted small mb-0">Belum ada operator terjadwal di line ini.</p>
        @endif
