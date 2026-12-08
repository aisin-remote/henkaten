@php
    $selectedLevel = (int) $item['level'];
@endphp
<div class="employee-edit-skill-row employee-edit-skill-grid">
    <div class="employee-edit-skill-name">
        <select class="form-select" name="skill_name[]" aria-label="Nama skill" data-allow-clear="false" required>
            <option value="">Pilih skill</option>
            @foreach ($nameSkills as $option)
                <option value="{{ $option->name }}" @selected($item['name'] === $option->name)>{{ $option->name }}</option>
            @endforeach
        </select>
    </div>
    <div class="employee-edit-levels" role="radiogroup" aria-label="Level skill">
        @for ($level = 1; $level <= 4; $level++)
            <label @class(['employee-level-cell', 'is-reached' => $selectedLevel <= 4 && $level < $selectedLevel, 'is-current' => $level === $selectedLevel])>
                <input type="radio" name="employeeLevelChoice{{ $rowId }}" value="{{ $level }}" aria-label="Level {{ $level }}"
                    @checked($level === $selectedLevel) @required($level === 1 && $selectedLevel <= 4)>
                <span class="employee-level-mark" aria-hidden="true">
                    <span class="employee-edit-level-number">{{ $level }}</span>
                    <i class="ti ti-check"></i>
                </span>
            </label>
        @endfor
    </div>
    <input type="hidden" name="level[]" value="{{ $selectedLevel ?: '' }}">
    <button class="btn btn-light-danger remove-skill" type="button" aria-label="Hapus skill" title="Hapus skill">
        <i class="ti ti-trash" aria-hidden="true"></i>
    </button>
</div>
