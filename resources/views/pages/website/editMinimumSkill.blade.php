@extends('layouts.root.main')

@section('main')
    <div class="card shadow">
        <div class="border-bottom title-part-padding">
            <h3 class="card-title mb-0">Edit Minimum Requirement Skill</h3>
        </div>
        <div class="card-body">
            <!-- Form for editing MinimumSkill record -->
            <form action="{{ route('minimumSkill.update', $minimumSkill->id) }}" method="POST" class="mt-4">
                @csrf
                @method('POST')

                <div class="repeater-container">
                    <div class="row mb-3">
                        <div class="col-lg-3 col-sm-12">
                            <label class="mb-1">Line</label>
                            <select class="select2 form-select select2-hidden-accessible" style="width: 100%; height: 36px"
                                tabindex="-1" aria-hidden="true" name="line" id="lineSelect">
                                <option value="0">-- select line --</option>
                                @foreach ($lines as $line)
                                    <option value="{{ $line->id }}"
                                        {{ $line->id == $minimumSkill->line_id ? 'selected' : '' }}>{{ $line->name }}
                                    </option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-lg-3 col-sm-12">
                            <label class="mb-1">Pos</label>
                            <select class="form-select mr-sm-2" id="posSelect" name="pos">
                                <option value="0">-- select pos --</option>
                                @foreach ($selectedPositions as $position)
                                    <option value="{{ $position }}"
                                        {{ (string) $minimumSkill->pos === (string) $position ? 'selected' : '' }}>
                                        {{ $position }}
                                    </option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-lg-3 col-sm-12">
                            @php
                                $currentSkill = $skillName->where('id', $minimumSkill->skill_id)->first();
                            @endphp
                            <label class="mb-1">Skill</label>
                            <select class="select2 form-select select2-hidden-accessible" style="width: 100%; height: 36px"
                                tabindex="-1" aria-hidden="true" name="skill">
                                <option value="0">-- select skill --</option>
                                @foreach ($skills as $skill)
                                    <option value="{{ $skill->name }}"
                                        {{ optional($currentSkill)->name == $skill->name ? 'selected' : '' }}>{{ $skill->name }}
                                    </option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-lg-3 col-sm-12">
                            <label class="mb-1">Level</label>
                            <select class="form-select mr-sm-2" id="inlineFormCustomSelect" name="level">
                                <option value="0">-- select level --</option>
                                <option value="1" {{ optional($currentSkill)->level == '1' ? 'selected' : '' }}>1</option>
                                <option value="2" {{ optional($currentSkill)->level == '2' ? 'selected' : '' }}>2</option>
                                <option value="3" {{ optional($currentSkill)->level == '3' ? 'selected' : '' }}>3</option>
                                <option value="4" {{ optional($currentSkill)->level == '4' ? 'selected' : '' }}>4</option>
                            </select>
                        </div>
                    </div>
                </div>
                <div class="mb-3">
                    <button class="btn rounded-pill px-4 btn-success text-light font-weight-medium waves-effect waves-light"
                        type="submit">
                        <i class="ti ti-send fs-5"></i>
                        Submit
                    </button>
                </div>
            </form>
        </div>
    </div>
@endsection

<script>
    document.addEventListener('DOMContentLoaded', function() {
        const linePositions = @json($linePositions);
        const lineSelect = document.getElementById('lineSelect');
        const posSelect = document.getElementById('posSelect');

        function fillPositions(lineId, selectedPos = null) {
            const positions = linePositions[lineId] || [];

            posSelect.innerHTML = '<option value="0">-- select pos --</option>';

            positions.forEach(function(pos) {
                const option = document.createElement('option');
                option.value = pos;
                option.textContent = pos;
                option.selected = String(pos) === String(selectedPos);
                posSelect.appendChild(option);
            });
        }

        lineSelect.addEventListener('change', function() {
            fillPositions(this.value);
        });
    });
</script>
