@extends('layouts.root.main')

@section('main')
    @php $currentSkill = $skillName->firstWhere('id', $minimumSkill->skill_id); @endphp
    <div class="toolbar">
        <div class="me-auto"><h1>Edit Minimum Skill</h1><div class="sub">Ubah syarat skill per pos</div></div>
        <a href="{{ route('skill.minimum.index') }}" class="btn btn-light"><i class="ti ti-arrow-left"></i> Kembali</a>
    </div>

    <form action="{{ route('minimumSkill.update', $minimumSkill->id) }}" method="POST" class="card">
        @csrf
        <div class="card-header"><div><h4 class="card-title">Syarat minimum</h4><p class="card-subtitle">Pastikan line, posisi, skill, dan level sesuai kebutuhan proses.</p></div></div>
        <div class="card-body"><div class="row g-3">
            <div class="col-12 col-md-6"><label class="form-label" for="lineSelect">Line</label><select class="form-select" name="line" id="lineSelect" required><option value="">Pilih line</option>@foreach ($lines as $line)<option value="{{ $line->id }}" @selected($line->id == $minimumSkill->line_id)>{{ $line->name }}</option>@endforeach</select></div>
            <div class="col-12 col-md-6"><label class="form-label" for="posSelect">Pos</label><select class="form-select" id="posSelect" name="pos" required>@foreach ($selectedPositions as $position)<option value="{{ $position }}" @selected((string) $minimumSkill->pos === (string) $position)>{{ $position }}</option>@endforeach</select></div>
            <div class="col-12 col-md-6"><label class="form-label" for="skillSelect">Skill</label><select class="form-select" id="skillSelect" name="skill" required><option value="">Pilih skill</option>@foreach ($skills as $skill)<option value="{{ $skill->name }}" @selected(optional($currentSkill)->name == $skill->name)>{{ $skill->name }}</option>@endforeach</select></div>
            <div class="col-12 col-md-6"><label class="form-label" for="levelSelect">Level</label><select class="form-select" id="levelSelect" name="level" required>@foreach (range(1, 4) as $level)<option value="{{ $level }}" @selected((int) optional($currentSkill)->level === $level)>Level {{ $level }}</option>@endforeach</select></div>
        </div></div>
        <div class="card-header" style="border-bottom:0;border-top:1px solid var(--c-line)"><span class="text-muted">Perubahan berlaku pada pengecekan planning berikutnya.</span><button class="btn btn-primary" type="submit"><i class="ti ti-check"></i> Simpan perubahan</button></div>
    </form>
@endsection

@push('scripts')
    <script>
        document.addEventListener('DOMContentLoaded', function() {
            const linePositions = @json($linePositions);
            const lineSelect = document.getElementById('lineSelect');
            const posSelect = document.getElementById('posSelect');
            lineSelect.addEventListener('change', function() {
                posSelect.innerHTML = '<option value="">Pilih pos</option>';
                (linePositions[this.value] || []).forEach(function(pos) {
                    const option = document.createElement('option'); option.value = pos; option.textContent = pos; posSelect.appendChild(option);
                });
            });
        });
    </script>
@endpush
