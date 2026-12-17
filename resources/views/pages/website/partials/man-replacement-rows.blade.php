            @foreach ($activeEmployees->sortBy(fn ($assignment) => optional($assignment->pos)->pos) as $assignment)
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
                            @foreach ($employees as $employee)
                                @continue($employee->id === $assignment->employee_id)
                                @php $locations = $originAssignments->where('employee_id', $employee->id)->pluck('line_id')->unique(); @endphp
                                <option value="{{ $employee->id }}" data-source-lines="{{ $locations->reject(fn ($id) => $id === $line->id)->implode(',') }}">
                                    {{ $employee->name }}{{ $locations->isNotEmpty() ? ' · '.$daftarLine->whereIn('id', $locations)->pluck('name')->implode(', ') : ' · '.$employee->role }}
                                </option>
                            @endforeach
                        </select>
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
                            @foreach ($employees as $employee)
                                @continue($employee->id === $activePic->employee_id)
                                @php $locations = $originAssignments->where('employee_id', $employee->id)->pluck('line_id')->unique(); @endphp
                                <option value="{{ $employee->id }}" data-source-lines="{{ $locations->reject(fn ($id) => $id === $line->id)->implode(',') }}">{{ $employee->name }}{{ $locations->isNotEmpty() ? ' · '.$daftarLine->whereIn('id', $locations)->pluck('name')->implode(', ') : ' · '.$employee->role }}</option>
                            @endforeach
                        </select>
                    </div>
                </div>
            @endif
        @if ($activeEmployees->isEmpty())
            <p class="text-muted small mb-0">Belum ada operator terjadwal di line ini.</p>
        @endif
