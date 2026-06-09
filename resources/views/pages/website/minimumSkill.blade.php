@extends('layouts.root.main')

@section('main')
    <div class="col-12 col-lg-12">
        {{-- Alert --}}
        @if (session()->has('success'))
            <div class="alert alert-success alert-dismissible bg-success text-white border-0 fade show" role="alert">
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="alert" aria-label="Close">
                </button>

                <strong>Success - </strong> {{ session('success') }}
            </div>
        @endif

        @if (session()->has('error'))
            <div class="alert alert-danger alert-dismissible bg-danger text-white border-0 fade show" role="alert">
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="alert" aria-label="Close">
                </button>

                <strong>Error - </strong> {{ session('error') }}
            </div>
        @endif

        @if (session()->has('warning'))
            <div class="alert alert-warning alert-dismissible bg-warning text-white border-0 fade show" role="alert">
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="alert" aria-label="Close">
                </button>

                <strong>Warning - </strong> {{ session('warning') }}
            </div>
        @endif

        {{-- Add Minimum Skill --}}
        <div class="card shadow" id="addMinimumSkillCard" style="display: none;">
            <div class="border-bottom title-part-padding">
                <h3 class="card-title mb-0">
                    Set Minimum Requirement Skill
                </h3>
            </div>

            <div class="card-body">
                <form action="{{ route('skill.minimum.regist') }}" method="POST" class="mt-4">

                    @csrf

                    <div class="repeater-container">
                        <div class="row mb-3 align-items-end minimum-skill-row">
                            <div class="col-lg-3 col-sm-12">
                                <label class="mb-1">Line</label>

                                <select class="select2 form-select line" style="width: 100%; height: 36px;" name="line[]"
                                    required>

                                    <option value="">-- select line --</option>

                                    @foreach ($lines as $lineItem)
                                        <option value="{{ $lineItem->id }}">
                                            {{ $lineItem->name }}
                                        </option>
                                    @endforeach
                                </select>
                            </div>

                            @php
                                $maximumPos = 0;

                                foreach ($lines as $lineItem) {
                                    if ($lineItem->total_emp > $maximumPos) {
                                        $maximumPos = $lineItem->total_emp;
                                    }
                                }
                            @endphp

                            <div class="col-lg-2 col-sm-12">
                                <label class="mb-1">Pos</label>

                                <select class="form-select pos" name="pos[]" required>

                                    <option value="">-- select pos --</option>

                                    @for ($i = 1; $i <= $maximumPos; $i++)
                                        <option value="{{ $i }}">
                                            Pos {{ $i }}
                                        </option>
                                    @endfor
                                </select>
                            </div>

                            <div class="col-lg-3 col-sm-12">
                                <label class="mb-1">Skill</label>

                                <select class="select2 form-select skill" style="width: 100%; height: 36px;" name="skill[]"
                                    required>

                                    <option value="">-- select skill --</option>

                                    @foreach ($skills as $skillItem)
                                        <option value="{{ $skillItem->name }}">
                                            {{ $skillItem->name }}
                                        </option>
                                    @endforeach
                                </select>
                            </div>

                            <div class="col-lg-3 col-sm-12">
                                <label class="mb-1">Level</label>

                                <select class="form-select level" name="level[]" required>

                                    <option value="">-- select level --</option>
                                    <option value="1">1</option>
                                    <option value="2">2</option>
                                    <option value="3">3</option>
                                    <option value="4">4</option>
                                </select>
                            </div>

                            <div class="col-lg-1 col-sm-12">
                                <button class="btn btn-danger waves-effect waves-light remove-row" type="button"
                                    title="Remove row">

                                    <i class="ti ti-circle-x fs-5"></i>
                                </button>
                            </div>
                        </div>
                    </div>

                    <button type="button" class="btn btn-info waves-effect waves-light mb-3" id="addSkill">

                        <div class="d-flex align-items-center">
                            Add Skill
                            <i class="ti ti-circle-plus ms-1 fs-5"></i>
                        </div>
                    </button>

                    <div class="mb-3">
                        <button
                            class="btn rounded-pill px-4 btn-success text-light font-weight-medium waves-effect waves-light submit-skill"
                            type="submit">

                            <i class="ti ti-send fs-5"></i>
                            Submit
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    {{-- Minimum Skill Table --}}
    <div class="row">
        <div class="card shadow p-3">
            <div class="card-header" style="background-color: white !important;">
                <div class="row align-items-center">
                    <div class="col-8">
                        <h4 class="fw-4 mb-0">
                            Minimum Requirement Skill
                        </h4>
                    </div>

                    <div class="col-4 text-end">
                        <button type="button" class="btn btn-info waves-effect waves-light" id="addMinimumSkill">

                            <div class="d-flex align-items-center">
                                <span class="rounded-3 pe-2" id="addMinimumSkillIcon">
                                    <i class="ti ti-plus"></i>
                                </span>

                                Add Minimum Skill
                            </div>
                        </button>
                    </div>
                </div>
            </div>

            <div class="card-body p-3">
                <div class="table-responsive">
                    <table class="table text-nowrap align-middle mb-0" id="masterSkill" style="width: 100%;">

                        <thead>
                            <tr>
                                <th>Line</th>
                                <th>Pos</th>
                                <th>Skill</th>
                                <th>Level</th>
                                <th class="text-center">Action</th>
                            </tr>
                        </thead>

                        <tbody>
                            @foreach ($minimumSkills as $minimumSkill)
                                @php
                                    $lineData = $lines->where('id', $minimumSkill->line_id)->first();

                                    $skillData = $skills->where('id', $minimumSkill->skill_id)->first();
                                @endphp

                                <tr>
                                    <td>
                                        {{ $lineData ? $lineData->name : '-' }}
                                    </td>

                                    <td>
                                        Pos {{ $minimumSkill->pos }}
                                    </td>

                                    <td>
                                        {{ $skillData ? $skillData->name : '-' }}
                                    </td>

                                    <td>
                                        {{ $minimumSkill->level }}
                                    </td>

                                    <td class="text-center">
                                        <div class="d-inline-flex gap-1">
                                            {{-- Edit --}}
                                            <a class="btn btn-warning btn-sm"
                                                href="{{ route('minimumSkill.edit', $minimumSkill->id) }}" title="Edit">

                                                <i class="ti ti-pencil"></i>
                                            </a>

                                            {{-- Delete --}}
                                            <form action="{{ route('minimumSkill.destroy', $minimumSkill->id) }}"
                                                method="POST" class="d-inline delete-minimum-skill-form">

                                                @csrf
                                                @method('DELETE')

                                                <button type="submit" class="btn btn-danger btn-sm" title="Delete">

                                                    <i class="ti ti-trash"></i>
                                                </button>
                                            </form>
                                        </div>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
@endsection

<script src="{{ asset('js/jquery-3.6.3.min.js') }}"></script>

<script>
    function notif(status, message) {
        if (status === 'success') {
            toastr.success(message, 'Success!', {
                progressBar: true
            });
        } else {
            toastr.error(message, 'Error!', {
                progressBar: true
            });
        }
    }

    $(document).ready(function() {
        /*
         * Initialize DataTable.
         */
        $('#masterSkill').DataTable({
            scrollX: true,
            order: []
        });

        /*
         * Initialize Select2.
         */
        $('.select2').select2({
            width: '100%'
        });

        /*
         * Show/hide add form.
         */
        $('#addMinimumSkill').on('click', function() {
            $('#addMinimumSkillCard').slideToggle(200);

            var isVisible = $('#addMinimumSkillCard').is(':visible');

            $('#addMinimumSkillIcon').html(
                isVisible ?
                '<i class="ti ti-minus"></i>' :
                '<i class="ti ti-plus"></i>'
            );
        });

        /*
         * Add new minimum skill row.
         */
        $('#addSkill').on('click', function() {
            var newRow = `
                <div class="row mb-3 align-items-end minimum-skill-row">
                    <div class="col-lg-3 col-sm-12">
                        <label class="mb-1">Line</label>

                        <select
                            class="select2 form-select line"
                            style="width: 100%; height: 36px;"
                            name="line[]"
                            required>

                            <option value="">-- select line --</option>

                            @foreach ($lines as $lineItem)
                                <option value="{{ $lineItem->id }}">
                                    {{ $lineItem->name }}
                                </option>
                            @endforeach
                        </select>
                    </div>

                    <div class="col-lg-2 col-sm-12">
                        <label class="mb-1">Pos</label>

                        <select
                            class="form-select pos"
                            name="pos[]"
                            required>

                            <option value="">-- select pos --</option>

                            @for ($i = 1; $i <= $maximumPos; $i++)
                                <option value="{{ $i }}">
                                    Pos {{ $i }}
                                </option>
                            @endfor
                        </select>
                    </div>

                    <div class="col-lg-3 col-sm-12">
                        <label class="mb-1">Skill</label>

                        <select
                            class="select2 form-select skill"
                            style="width: 100%; height: 36px;"
                            name="skill[]"
                            required>

                            <option value="">-- select skill --</option>

                            @foreach ($skills as $skillItem)
                                <option value="{{ $skillItem->name }}">
                                    {{ $skillItem->name }}
                                </option>
                            @endforeach
                        </select>
                    </div>

                    <div class="col-lg-3 col-sm-12">
                        <label class="mb-1">Level</label>

                        <select
                            class="form-select level"
                            name="level[]"
                            required>

                            <option value="">-- select level --</option>
                            <option value="1">1</option>
                            <option value="2">2</option>
                            <option value="3">3</option>
                            <option value="4">4</option>
                        </select>
                    </div>

                    <div class="col-lg-1 col-sm-12">
                        <button
                            class="btn btn-danger waves-effect waves-light remove-row"
                            type="button"
                            title="Remove row">

                            <i class="ti ti-circle-x fs-5"></i>
                        </button>
                    </div>
                </div>
            `;

            var $newRow = $(newRow);

            $('.repeater-container').append($newRow);

            $newRow.find('.select2').select2({
                width: '100%'
            });
        });

        /*
         * Remove form row.
         */
        $('.repeater-container').on('click', '.remove-row', function() {
            var totalRows = $('.repeater-container .minimum-skill-row').length;

            if (totalRows <= 1) {
                alert('Minimal harus tersedia satu baris input.');
                return;
            }

            if (confirm('Are you sure you want to remove this item?')) {
                $(this)
                    .closest('.minimum-skill-row')
                    .remove();
            }
        });

        /*
         * Delete minimum skill confirmation.
         */
        $(document).on('submit', '.delete-minimum-skill-form', function(event) {
            var isConfirmed = confirm(
                'Are you sure you want to delete this minimum skill?'
            );

            if (!isConfirmed) {
                event.preventDefault();
            }
        });
    });
</script>
