@extends('layouts.root.main')

@section('main')
    <div class="col-12 col-lg-12">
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

        <div class="card shadow" id="addMinimumSkillCard" style="display: none">
            <div class="border-bottom title-part-padding">
                <h3 class="card-title mb-0">
                    Set Minimum Requirement Skill
                </h3>
            </div>

            <div class="card-body">
                <form action="{{ route('skill.minimum.regist') }}" method="POST" class="mt-4">

                    @csrf
                    @method('POST')

                    <div class="repeater-container">
                        <div class="row mb-3">
                            <div class="col-lg-3 col-sm-12">
                                <label class="mb-1">Line</label>

                                <select class="select2 form-select select2-hidden-accessible line"
                                    style="width: 100%; height: 36px" tabindex="-1" aria-hidden="true" name="line[]">

                                    <option value="0">-- select line --</option>

                                    @foreach ($lines as $lineItem)
                                        <option value="{{ $lineItem->id }}">
                                            {{ $lineItem->name }}
                                        </option>
                                    @endforeach
                                </select>
                            </div>

                            @php
                                $pos = 0;

                                foreach ($lines as $lineItem) {
                                    if ($lineItem->total_emp > $pos) {
                                        $pos = $lineItem->total_emp;
                                    }
                                }
                            @endphp

                            <div class="col-lg-2 col-sm-12">
                                <label class="mb-1">Pos</label>

                                <select class="form-select mr-sm-2 pos" id="inlineFormCustomSelect" name="pos[]">

                                    <option value="0">-- select pos --</option>

                                    @for ($i = 0; $i < $pos; $i++)
                                        <option value="{{ $i + 1 }}">
                                            Pos {{ $i + 1 }}
                                        </option>
                                    @endfor
                                </select>
                            </div>

                            <div class="col-lg-3 col-sm-12">
                                <label class="mb-1">Skill</label>

                                <select class="select2 form-select select2-hidden-accessible skill"
                                    style="width: 100%; height: 36px" tabindex="-1" aria-hidden="true" name="skill[]">

                                    <option value="0">-- select skill --</option>

                                    @foreach ($skills as $skillItem)
                                        <option value="{{ $skillItem->name }}">
                                            {{ $skillItem->name }}
                                        </option>
                                    @endforeach
                                </select>
                            </div>

                            <div class="col-lg-3 col-sm-12">
                                <label class="mb-1">Level</label>

                                <select class="form-select mr-sm-2" id="inlineFormCustomSelect" name="level[]">

                                    <option value="0">-- select level --</option>
                                    <option value="1">1</option>
                                    <option value="2">2</option>
                                    <option value="3">3</option>
                                    <option value="4">4</option>
                                </select>
                            </div>

                            <div class="col-lg-1 col-sm-12">
                                <div class="mb-2" style="color: white">
                                    slsl
                                </div>

                                <button data-repeater-delete="" class="btn btn-danger waves-effect waves-light remove-row"
                                    type="button">

                                    <i class="ti ti-circle-x fs-5"></i>
                                </button>
                            </div>
                        </div>
                    </div>

                    <button type="button" data-repeater-create="" class="btn btn-info waves-effect waves-light mb-3"
                        id="addSkill">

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

    <div class="row">
        <div class="card shadow p-3">
            <div class="card-header" style="background-color: white !important">
                <div class="row">
                    <div class="col-10">
                        <h4 class="fw-4">
                            Minimum Requirement Skill
                        </h4>
                    </div>

                    <div class="col-2 text-end">
                        <button type="button" data-repeater-create="" class="btn btn-info waves-effect waves-light mb-3"
                            id="addMinimumSkill">

                            <div class="d-flex align-items-center">
                                <span class="rounded-3 pe-2" id="icon">
                                    <i class="ti ti-plus"></i>
                                </span>

                                Add Minimum Skill
                            </div>
                        </button>
                    </div>
                </div>
            </div>

            <div class="card-body p-3">
                <table class="table text-nowrap align-middle mb-0" id="masterSkill" style="width:100%">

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
                                /*
                                 * Jangan menimpa variabel $line atau $skill,
                                 * karena bisa menyebabkan data baris berikutnya hilang.
                                 */
                                $lineName = $lines->where('id', $minimumSkill->line_id)->pluck('name')->first();

                                $skillData = $skills->where('id', $minimumSkill->skill_id)->first();
                            @endphp

                            <tr>
                                <td>
                                    {{ $lineName }}
                                </td>

                                <td>
                                    {{ $minimumSkill->pos }}
                                </td>

                                <td>
                                    {{ $skillData ? $skillData->name : '-' }}
                                </td>

                                <td>
                                    {{ $skillData ? $skillData->level : '-' }}
                                </td>

                                <td class="text-center">
                                    {{-- Edit --}}
                                    <a class="btn btn-warning"
                                        href="{{ route('minimumSkill.edit', $minimumSkill->id) }}">

                                        <span class="rounded-3">
                                            <i class="ti ti-pencil"></i>
                                        </span>
                                    </a>

                                    {{-- Delete --}}
                                    <form action="{{ route('minimumSkill.destroy', $minimumSkill->id) }}" method="POST"
                                        class="d-inline delete-minimum-skill-form">

                                        @csrf
                                        @method('DELETE')

                                        <button type="submit" class="btn btn-danger">

                                            <span class="rounded-3">
                                                <i class="ti ti-trash"></i>
                                            </span>
                                        </button>
                                    </form>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    </div>
@endsection

<script src="{{ asset('js/jquery-3.6.3.min.js') }}" integrity="sha256-pvPw+upLPUjgMXY0G+8O0xUf+/Im1MZjXxxgOcBQBXU="
    crossorigin="anonymous"></script>

<script>
    function notif(status, message) {
        if (status == 'success') {
            toastr.success(message, "Success!", {
                progressBar: true,
            });
        } else {
            toastr.error(message, "Error!", {
                progressBar: true,
            });
        }
    }

    $(document).ready(function() {
        /*
         * Initialize DataTable
         */
        $('#masterSkill').DataTable({
            scrollX: true,
            order: [],
        });

        /*
         * Add dynamic row
         */
        $('#addSkill').on('click', function() {
            var newRow = `
                <div class="row mb-3">
                    <div class="col-lg-3 col-sm-12">
                        <select
                            class="select2 form-select select2-hidden-accessible line"
                            style="width: 100%; height: 36px"
                            tabindex="-1"
                            aria-hidden="true"
                            name="line[]">

                            <option value="0">-- select line --</option>

                            @foreach ($lines as $lineItem)
                                <option value="{{ $lineItem->id }}">
                                    {{ $lineItem->name }}
                                </option>
                            @endforeach
                        </select>
                    </div>

                    <div class="col-lg-2 col-sm-12">
                        <select
                            class="form-select mr-sm-2 pos"
                            name="pos[]">

                            <option value="0">-- select pos --</option>

                            @for ($i = 0; $i < $pos; $i++)
                                <option value="{{ $i + 1 }}">
                                    Pos {{ $i + 1 }}
                                </option>
                            @endfor
                        </select>
                    </div>

                    <div class="col-lg-3 col-sm-12">
                        <select
                            class="select2 form-select select2-hidden-accessible skill"
                            style="width: 100%; height: 36px"
                            tabindex="-1"
                            aria-hidden="true"
                            name="skill[]">

                            <option value="0">-- select skill --</option>

                            @foreach ($skills as $skillItem)
                                <option value="{{ $skillItem->name }}">
                                    {{ $skillItem->name }}
                                </option>
                            @endforeach
                        </select>
                    </div>

                    <div class="col-lg-3 col-sm-12">
                        <select
                            class="form-select mr-sm-2"
                            name="level[]">

                            <option value="0">-- select level --</option>
                            <option value="1">1</option>
                            <option value="2">2</option>
                            <option value="3">3</option>
                            <option value="4">4</option>
                            <option value="5">5</option>
                        </select>
                    </div>

                    <div class="col-lg-1 col-sm-12">
                        <button
                            data-repeater-delete=""
                            class="btn btn-danger waves-effect waves-light remove-row"
                            type="button">

                            <i class="ti ti-circle-x fs-5"></i>
                        </button>
                    </div>
                </div>
            `;

            $('.repeater-container').append(newRow);

            $('.repeater-container')
                .find('.select2')
                .select2();
        });

        /*
         * Remove dynamic input row
         */
        $('.repeater-container').on('click', '.remove-row', function() {
            if (confirm('Are you sure you want to remove this item?')) {
                $(this)
                    .closest('.row.mb-3')
                    .remove();
            }
        });

        /*
         * Show or hide input form
         */
        $('#addMinimumSkill').on('click', function() {
            $('#addMinimumSkillCard').toggle();

            $('#icon').html(
                $('#addMinimumSkillCard').is(':visible') ?
                '<i class="ti ti-minus"></i>' :
                '<i class="ti ti-plus"></i>'
            );
        });

        /*
         * Delete confirmation
         */
        $('.delete-minimum-skill-form').on('submit', function(event) {
            var confirmed = confirm(
                'Are you sure you want to delete this minimum skill?'
            );

            if (!confirmed) {
                event.preventDefault();
            }
        });
    });
</script>
