@extends('layouts.root.main')

@section('main')
    <style>
        /* ponytail: cuma yang tidak bisa dibikin pakai utility bawaan tema */
        #henkatenHistory td {
            vertical-align: middle;
        }

        #henkatenHistory tbody tr:hover {
            background-color: rgba(var(--bs-primary-rgb), .04);
        }

        #henkatenHistory .team-cell {
            min-width: 15rem;
            white-space: normal;
        }

        #henkatenHistory .pic-cell {
            min-width: 12rem;
            white-space: normal;
        }

        #henkatenHistory .team-chip {
            background-color: var(--bs-tertiary-bg);
            color: var(--bs-body-color);
            font-weight: 400;
        }

        #henkatenHistory .editActualLine,
        #henkatenHistory .editActual {
            min-width: 9rem;
        }
    </style>
    <div class="col-12 col-lg-12">
        @if (session()->has('success'))
            <div class="alert alert-success alert-dismissible bg-success text-white border-0 fade show" role="alert">
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="alert" aria-label="Close"></button>
                <strong>Success - </strong> {{ session('success') }}
            </div>
        @endif

        @if (session()->has('error'))
            <div class="alert alert-danger alert-dismissible bg-danger text-white border-0 fade show" role="alert">
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="alert" aria-label="Close"></button>
                <strong>Error - </strong> {{ session('error') }}
            </div>
        @endif
        <div class="card shadow" id="addPlanningCard" style="display: none">
            <div class="border-bottom title-part-padding">
                <h3 class="card-title mb-0">Weekly Employees Planning</h3>
            </div>
            <div class="card-body">
                <form action="{{ route('employeePlanning.store') }}" method="POST" class="mt-4" id="planning-form">
                    @csrf
                    @method('POST')
                    @php
                        $flag = false;
                        $flag = $origin->name !== 'DC' ? true : false;
                    @endphp
                    <div class="row">
                        <input type="hidden" name="origin" id="origin">
                        <div class="col-12 col-lg-6 mb-3">
                            <label for="shift" class="form-label fw-semibold">Shift</label>
                            <select class="select2 form-select select2-hidden-accessible shift"
                                style="width: 100%; height: 36px" tabindex="-1" aria-hidden="true" id="shift"
                                name="shift" required>
                                <option value="0">Select Shift</option>
                                @foreach ($shifts as $shiftOption)
                                    <option value="{{ $shiftOption->id }}">{{ $shiftOption->name }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-12 col-lg-6 mb-3">
                            <label for="line" class="form-label fw-semibold">Line</label>
                            <select class="select2 form-select select2-hidden-accessible" style="width: 100%; height: 36px"
                                tabindex="-1" aria-hidden="true" id="line" name="line" required>
                                <option value="0">Select Line</option>
                                @foreach ($lines as $lineOption)
                                    <option value="{{ $lineOption->id }}">{{ $lineOption->name }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="repeater-pic-container">
                            <div class="row mb-3">
                                <div class="col-lg-6 col-sm-12">
                                    <label for="pic_name" class="form-label fw-semibold">JP</label>
                                    <select class="select2 form-select select2-hidden-accessible pic"
                                        style="width: 100%; height: 36px" tabindex="-1" aria-hidden="true" id="pic_name"
                                        name="pic_name[]" required>
                                        <option value="0">Select JP</option>
                                        @foreach ($pics as $pic)
                                            <option value="{{ $pic->id }}">{{ $pic->name }}</option>
                                        @endforeach
                                    </select>
                                </div>
                                <div class="col-lg-6 col-sm-12">
                                    <label for="mh_name" class="form-label fw-semibold">MH</label>
                                    <select class="select2 form-select select2-hidden-accessible pic"
                                        style="width: 100%; height: 36px" tabindex="-1" aria-hidden="true" id="mh_name"
                                        name="mh_name" required>
                                        <option value="0">Select MH</option>
                                        @foreach ($operators as $employee)
                                            <option value="{{ $employee->id }}">{{ $employee->name }}</option>
                                        @endforeach
                                    </select>
                                </div>
                            </div>
                        </div>
                        <div class="repeater-mp-container">
                            @if ($flag === false)
                                @for ($i = 1; $i <= 2; $i++)
                                    <div class="row mb-3">
                                        <div class="col-lg-3 col-sm-12">
                                            <div class="mb-4 row align-items-center">
                                                <label for="exampleInputPassword1"
                                                    class="form-label fw-semibold col-sm-3 col-form-label">Pos</label>
                                                <div class="col-9">
                                                    <input type="text" class="form-control" placeholder="Employee Name"
                                                        name="pos[]" value="Pos {{ $i }}" disabled>
                                                    <input type="hidden" class="form-control" placeholder="Employee Name"
                                                        name="pos[]" value="{{ $i }}">
                                                </div>
                                            </div>
                                        </div>
                                        <div class="col-lg-9 col-sm-12">
                                            <select class="select2 form-select select2-hidden-accessible employee_id"
                                                style="width: 100%; height: 36px" tabindex="-1" aria-hidden="true"
                                                name="employee_id[]" required>
                                                <option value="0">Select Employee</option>
                                                @foreach ($operators as $employee)
                                                    <option value="{{ $employee->id }}">{{ $employee->name }}</option>
                                                @endforeach
                                            </select>
                                        </div>
                                    </div>
                                @endfor
                            @endif
                        </div>
                        <div class="col-12 col-lg-6 mt-3 mb-3">
                            <label for="active_from" class="form-label fw-semibold">Active from</label>
                            <input type="date" class="form-control" id="active_from" name="active_from" required
                                min="{{ date('Y-m-d') }}" value="{{ request('active_from') }}">
                        </div>
                        <div class="mb-3">
                            <button type="submit"
                                class="btn rounded-pill px-4 btn-success text-light font-weight-medium waves-effect waves-light submit-planning">
                                <span class="spinner-border spinner-border-sm d-none" role="status"
                                    aria-hidden="true"></span>
                                <i class="ti ti-send fs-5 pe-2"></i>
                                <span class="button-text">Submit</span>
                            </button>
                        </div>
                    </div>
                </form>
            </div>
        </div>
    </div>
    <div class="row">
        <div class="card shadow p-3">
            <div class="card-header bg-transparent border-0 pb-0">
                <div class="d-flex flex-wrap gap-2 justify-content-between align-items-center">
                    <div>
                        <h4 class="mb-1">Employee Planning List This Week</h4>
                        <span class="text-muted">
                            {{ Carbon\Carbon::now()->format('l, j F Y') }}
                            &middot; {{ count($groupedArray) }} planning
                        </span>
                    </div>
                    <button type="button" class="btn btn-info waves-effect waves-light" id="addPlanning">
                        <span class="d-flex align-items-center">
                            <span class="pe-2" id="icon"><i class="ti ti-plus"></i></span>
                            Create Planning
                        </span>
                    </button>
                </div>
            </div>
            <div class="card-body p-3">
                <table class="table align-middle mb-0" id="henkatenHistory" style="width:100%">
                    <thead>
                        <tr>
                            <th>Line</th>
                            <th>Shift</th>
                            <th>Period</th>
                            <th>Employee</th>
                            <th>JP / MH</th>
                            <th class="text-end">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($groupedArray as $groupKey => $employees)
                            @php
                                // Split the group key to get shift, line, and week
                                [$shift, $line, $start, $end, $line_id, $shift_id] = explode('|', $groupKey);
                                $modalId = Str::slug($shift . $line . $start . $end . $line_id . $shift_id);
                                $isRunning = Carbon\Carbon::parse($end)->endOfDay()->isFuture();
                                $jpNames = collect($activePics)
                                    ->where('line_id', $line_id)
                                    ->where('shift_id', $shift_id)
                                    ->map(fn($pic) => $pic->employee?->name)
                                    ->filter()
                                    ->implode(', ');
                                $mhNames = collect($activeMhs)
                                    ->where('line_id', $line_id)
                                    ->where('shift_id', $shift_id)
                                    ->map(fn($mh) => $mh->employee?->name)
                                    ->filter()
                                    ->implode(', ');
                            @endphp
                            <tr>
                                <td class="text-nowrap">
                                    <span class="actual-line line badge bg-light-primary text-primary fw-semibold"
                                        data-line-id="{{ $line_id }}">{{ $line }}</span>
                                    <select class="form-select form-select-sm editActualLine" style="display:none">
                                        @foreach ($lines as $lineOption)
                                            <option value="{{ $lineOption->id }}">{{ $lineOption->name }}</option>
                                        @endforeach
                                    </select>
                                </td>
                                <td class="text-nowrap">
                                    <span class="actual shift badge bg-light-secondary text-muted border"
                                        data-shift-id="{{ $shift_id }}">{{ $shift }}</span>
                                    <select class="form-select form-select-sm editActual" style="display:none">
                                        @foreach ($shifts as $shiftOption)
                                            <option value="{{ $shiftOption->id }}">{{ $shiftOption->name }}</option>
                                        @endforeach
                                    </select>
                                </td>
                                <td class="text-nowrap">
                                    <div>
                                        {{ Carbon\Carbon::parse($start)->format('j M') }} &ndash;
                                        {{ Carbon\Carbon::parse($end)->format('j M Y') }}
                                    </div>
                                    <small class="{{ $isRunning ? 'text-success' : 'text-danger' }}">
                                        <i class="ti {{ $isRunning ? 'ti-player-play' : 'ti-clock-off' }}"></i>
                                        {{ $isRunning ? 'Running' : 'Expired' }}
                                    </small>
                                    <input type="hidden" value="{{ $end }}" class="expired">
                                </td>
                                <td class="team-cell">
                                    <a role="button"
                                        class="text-decoration-none d-inline-flex align-items-center gap-1 mb-1"
                                        data-bs-toggle="modal" data-bs-target="#{{ $modalId }}EmployeeDetail">
                                        <i class="ti ti-users text-info"></i>
                                        <span class="fw-semibold">{{ count($employees) }}</span>
                                        <span class="text-muted">employee</span>
                                    </a>
                                    <div class="d-flex flex-wrap gap-1">
                                        @foreach (array_slice($employees, 0, 4) as $employee)
                                            <span class="badge team-chip">{{ $employee->name }}</span>
                                        @endforeach
                                        @if (count($employees) > 4)
                                            <a role="button" class="badge team-chip text-decoration-none"
                                                data-bs-toggle="modal" data-bs-target="#{{ $modalId }}EmployeeDetail">
                                                +{{ count($employees) - 4 }} more
                                            </a>
                                        @endif
                                    </div>
                                </td>
                                <td class="pic-cell">
                                    <div class="d-flex align-items-baseline gap-2">
                                        <span class="badge bg-light-warning text-warning">JP</span>
                                        <span>{{ $jpNames ?: '-' }}</span>
                                    </div>
                                    <div class="d-flex align-items-baseline gap-2 mt-1">
                                        <span class="badge bg-light-danger text-danger">MH</span>
                                        <span>{{ $mhNames ?: '-' }}</span>
                                    </div>
                                </td>
                                <td class="text-end text-nowrap">
                                    @php
                                        $employeeData = [];
                                        foreach ($employees as $employee) {
                                            array_push($employeeData, $employee->employee_id);
                                        }
                                        $data = [
                                            'employees_id' => $employeeData,
                                            'shift' => $employees[0]->shift_id,
                                            'line' => $employees[0]->line_id,
                                            'active_from' => $start,
                                        ];
                                    @endphp
                                    <div class="hstack gap-1 justify-content-end">
                                        <button type="button" class="btn btn-sm btn-light-secondary text-muted hide-on-edit"
                                            data-bs-toggle="modal" data-bs-target="#{{ $modalId }}EmployeeDetail"
                                            title="Employee detail">
                                            <i class="ti ti-eye"></i>
                                        </button>
                                        <button class="btn btn-sm btn-light-warning text-warning edit-body"
                                            title="Change line / shift">
                                            <i class="ti ti-arrows-exchange"></i>
                                        </button>
                                        <button class="btn btn-sm btn-success save-body" style="display: none"
                                            title="Save">
                                            <i class="ti ti-check"></i>
                                        </button>
                                        <button class="btn btn-sm btn-light-secondary cancel-body" style="display: none"
                                            title="Cancel">
                                            <i class="ti ti-x"></i>
                                        </button>
                                        <form action="{{ route('employee.planning.destroy', $data) }}" method="post"
                                            class="delete-button hide-on-edit">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="btn btn-sm btn-light-danger text-danger"
                                                title="Delete planning">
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

    {{-- modal confirmation --}}
    <div class="modal fade" id="confirmationModal" tabindex="-1" aria-labelledby="exampleModalLabel"
        aria-hidden="true">
        <div class="modal-dialog modal-sm">
            <div class="modal-content modal-filled bg-light-warning">
                <div class="modal-header">
                    <h5 class="modal-title" id="exampleModalLabel">Confirm Deletion</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <div class="text-center text-warning">
                        <i class="ti ti-alert-octagon fs-7"></i>
                        <p class="mt-3">
                            Are you sure you want to delete this record?
                        </p>
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
                        <button type="button" class="btn btn-danger" id="confirmDelete">Delete</button>
                    </div>
                </div>
            </div>
        </div>
    </div>
    {{-- end of modal --}}

    @foreach ($groupedArray as $groupKey => $employees)
        @php
            // Split the group key to get shift, line, and week
            [$shift, $line, $start, $end, $line_id, $shift_id] = explode('|', $groupKey);
            $modalId = Str::slug($shift . $line . $start . $end . $line_id . $shift_id);
        @endphp

        <div class="modal fade" id="{{ $modalId }}EmployeeDetail" tabindex="-1" role="dialog"
            aria-labelledby="employeeModalLabel" aria-hidden="true" style="display: none;">
            <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable modal-lg" role="document">
                <div class="modal-content">
                    <div class="modal-header">
                        <div>
                            <h5 class="modal-title mb-0">{{ $line }} &middot; {{ $shift }}</h5>
                            <small class="text-muted">
                                {{ Carbon\Carbon::parse($start)->format('j M') }} &ndash;
                                {{ Carbon\Carbon::parse($end)->format('j M Y') }}
                                &middot; {{ count($employees) }} employee
                            </small>
                        </div>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>
                    <div class="modal-body">
                        <div class="row g-3">
                            @foreach ($employees as $emp)
                                <div class="col-12 col-sm-6 col-lg-4">
                                    <div class="border rounded-2 h-100 p-3 text-center">
                                        <img src="{{ asset('uploads/doc/' . $emp->photo) }}" class="rounded-2 mb-2"
                                            style="width: 96px; height: 96px; object-fit: cover" loading="lazy"
                                            alt="{{ $emp->name }}">
                                        <div class="fw-semibold text-break">{{ $emp->name }}</div>
                                        <div class="text-muted">{{ $emp->npk }}</div>
                                        <div class="d-flex flex-wrap gap-1 justify-content-center mt-2">
                                            <span class="badge bg-light-primary text-primary">{{ $emp->role }}</span>
                                            <span class="badge bg-light-danger text-danger">
                                                POS {{ strtoupper($emp->pos) }}
                                            </span>
                                        </div>
                                    </div>
                                </div>
                            @endforeach
                        </div>
                    </div>
                </div>
            </div>
        </div>
    @endforeach
@endsection
<script src={{ asset('js/jquery-3.6.3.min.js') }} integrity="sha256-pvPw+upLPUjgMXY0G+8O0xUf+/Im1MZjXxxgOcBQBXU="
    crossorigin="anonymous"></script>
<script src="{{ asset('js/iziToast.min.js') }}"></script>
<script>
    // toast
    let employees = @json($operators);

    function notif(status, message) {
        if (status == 'success') {
            toastr.success(message, "Success!", {
                progressBar: true,
            });
        } else if (status == 'error') {
            toastr.error(message, "Error!", {
                progressBar: true,
            });
        } else {
            toastr.warning(message, "Warning!", {
                progressBar: true,
            });
        }
    }

    $(document).ready(function() {
        // initialize datatable
        var table = $('#henkatenHistory').DataTable({
            scrollX: true,
            pageLength: 25,
            columnDefs: [{
                orderable: false,
                targets: [3, 4, 5]
            }],
        });

        $('#addSkill').on('click', function() {
            $("#addSkillCard").toggle();

            $("#icon").html($("#addSkillCard").is(":visible") ? '<i class="ti ti-minus"></i>' :
                '<i class="ti ti-plus"></i>');
        })

        $('#planning-form').on('submit', function() {
            // Get the value from local storage
            const origin = localStorage.getItem('origin_id'); // replace with your key

            // Set the value to the hidden input
            $('#origin').val(origin);
        });

        $(document).on('click', '#henkatenHistory .edit-body', function() {
            // Find the current row
            var $row = $(this).closest('tr');

            // Hide the span elements
            $row.find('.actual-line').hide();
            $row.find('.actual').hide();

            // Get the current value from the hidden actual-line element (make sure it's the correct element)
            var currentLineValue = $row.find('.actual-line').data('line-id');
            var currentShiftValue = $row.find('.actual').data('shift-id');

            // Set the select input to the current value (must match one of the option values)
            $row.find('.editActualLine').val(currentLineValue);
            $row.find('.editActual').val(currentShiftValue);

            // Show the input fields
            $row.find('.editActualLine').show();
            $row.find('.editActual').show();

            // Show save and cancel buttons
            $row.find('.save-body').css({
                display: 'inline'
            });
            $row.find('.cancel-body').css({
                display: 'inline'
            });

            // Hide the edit button
            $row.find('.edit-body').hide();

            // Hide detail & delete while editing
            $row.find('.hide-on-edit').hide();
        });



        $(document).on('click', '#henkatenHistory .save-body', function() {
            let $row = $(this).closest('tr');

            let shift = $row.find('.shift').html();
            let line = $row.find('.line').html();
            let expired = $row.find('.expired').val();
            let newShift = $row.find('.editActual').val();
            let newLine = $row.find('.editActualLine').val();

            let requestOptions = {
                method: 'GET', // Adjust the method if needed
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr(
                        'content') // Add CSRF token for security
                }
            };

            fetch(`/employee/planning/changeShift/${line}/${shift}/${expired}/${newShift}/${newLine}`,
                    requestOptions)
                .then(response => response.json())
                .then(data => {
                    if (data.status === 'success') {
                        notif('success', data.message);

                        // update span content
                        $row.find('.actual').html(data.data).show();
                        $row.find('.actual-line').html(data.line).show();

                        // hide input
                        $row.find('.editActual').hide();
                        $row.find('.editActualLine').hide();

                        // hide save button
                        $row.find('.save-body').hide();

                        // hide cancel button
                        $row.find('.cancel-body').hide();

                        // show edit button
                        $row.find('.edit-body').show();

                        // bring back detail & delete
                        $row.find('.hide-on-edit').show();

                    } else if (data.status === 'error') {
                        notif('error', data.message);
                    }
                })
                .catch(error => {
                    notif('error', error.message);
                });
        });

        $(document).on('click', '#henkatenHistory .cancel-body', function() {
            let $row = $(this).closest('tr');

            // show span
            $row.find('.actual-line').show();
            $row.find('.actual').show();

            // hide input
            $row.find('.editActualLine').hide();
            $row.find('.editActual').hide();

            // hide save button
            $row.find('.save-body').hide();

            // hide cancel button
            $row.find('.cancel-body').hide();

            // show edit button
            $row.find('.edit-body').show();

            // bring back detail & delete
            $row.find('.hide-on-edit').show();
        });

        function notif(type, message) {
            if (type === 'error') {
                iziToast.error({
                    title: 'Error!',
                    message: message,
                    position: 'bottomRight'
                });
            } else if (type === 'success') {
                iziToast.success({
                    title: 'Success!',
                    message: message,
                    position: 'bottomRight'
                });
            }
        }
    });

    $(document).ready(function() {
        // clear all local storage when page load
        function clearLocalStorageExcept(excludedKeys) {
            // Loop through all keys in local storage
            Object.keys(localStorage).forEach(key => {
                // If the current key is not in the excludedKeys array, remove it
                if (!excludedKeys.includes(key)) {
                    localStorage.removeItem(key);
                }
            });
        }

        $('#planning-form').on('submit', function() {
            const submitButton = $(this).find('.submit-planning');
            const spinner = submitButton.find('.spinner-border');
            const buttonText = submitButton.find('.button-text');

            // Disable button, show spinner, and change text to "Loading..."
            submitButton.prop('disabled', true);
            spinner.removeClass('d-none');
            buttonText.text('Loading...');

            return true;
        });

        // Usage
        const keysToKeep = ['origin_id'];
        clearLocalStorageExcept(keysToKeep);


        $('.repeater-pic-container').on('click', '.remove-pic-row', function() {
            if (confirm("Are you sure you want to remove this item?")) {
                $(this).closest('.row.mb-3').remove();
            }
        });

        // save line id at local storage
        $('#line').on('change', function() {
            localStorage.setItem('line', $(this).val());
        });

        $('.repeater-mp-container').on('change', '.pos', function() {
            localStorage.setItem('pos', $(this).closest('.repeater-mp-container').find(
                '.pos option:selected').val());
        });
        $('.repeater-mp-container').on('change', '.employee_name', function() {
            localStorage.setItem('employee', $(this).closest('.repeater-mp-container').find(
                '.employee_name option:selected').val())
        });

        let skillCount = 0;
        let minimumSkillCount = 0;
        // get employee skill when changed
        $('.repeater-mp-container').on('change', '.employee_name', function() {
            let selectedOption = $(this).find('option:selected');
            let employee_name = selectedOption.text();
            $.ajax({
                type: 'get',
                url: "{{ url('employee/getSkillEmp') }}",
                _token: "{{ csrf_token() }}",
                dataType: 'json',
                data: {
                    employee: $(this).val(),
                },
                success: function(data) {
                    if (data.status == 'success') {
                        // set skill id into local storage
                        let skills = data.data;
                        skillCount = skills.length;
                        skills.forEach((item, index) => {
                            localStorage.setItem(
                                `${item.skill.name}_${selectedOption.val()}`,
                                item
                                .skill.level);
                        });
                    }
                },
                error: function(xhr) {
                    if (xhr.status == 0) {
                        notif("error", 'Connection Error');
                        return;
                    }
                    notif("error", 'Internal Server Error');
                }
            });
        })

        // Define a named function
        function handleInputChange() {
            let pos = $(this).closest('.repeater-mp-container').find(
                '.pos option:selected').val();
            let employeeId = $(this).closest('.repeater-mp-container').find(
                '.employee_name option:selected').val();
            $.ajax({
                type: 'get',
                url: "{{ url('employee/getSkillPos') }}",
                _token: "{{ csrf_token() }}",
                dataType: 'json',
                data: {
                    pos: localStorage.getItem('pos'),
                    employee: localStorage.getItem('employee'),
                    line: localStorage.getItem('line')
                },
                success: function(data) {
                    console.log(data);
                    let flag = 0
                    if (data.status == 'success') {
                        let minimumSkills = data.data;
                        minimumSkillCount = minimumSkills.length
                        console.log(minimumSkillCount);
                        if (minimumSkillCount == 0) {
                            console.log('tidak memiliki skill')
                            flag++;
                        }

                        if (skillCount < minimumSkillCount) {
                            console.log('tidak memiliki semua skill yang dibutuhkan')
                            flag++;
                        }

                        minimumSkills.forEach((item, index) => {
                            let foundSkills = [];
                            // compare with skill id at local storage
                            for (let i = 0; i < localStorage.length; i++) {
                                let key = localStorage.key(i);
                                if (key.startsWith(item.skill.name) && key.endsWith(
                                        `_${localStorage.getItem('employee')}`)) {
                                    let employeeSkill = localStorage.getItem(key);
                                    let minimumSkills = item.skill.level;
                                    if (employeeSkill < minimumSkills) {
                                        console.log('level skill kurang')
                                        flag++;
                                    }
                                    foundSkills.push(item.skill
                                        .name); // Add the found skill to the array
                                }
                            }
                            // Check if all required skills are present
                            if (foundSkills.length < minimumSkillCount) {
                                localStorage.setItem('pass', false)
                                $(".submit-planning").prop("disabled", true);
                                notif('error', 'Skill tidak memenuhi kriteria pos!')
                            }
                        });

                        if (flag !== 0) {
                            localStorage.setItem('pass', false)
                            $(".submit-planning").prop("disabled", true);
                            notif('error', 'Skill tidak memenuhi kriteria pos!')
                        } else {
                            localStorage.setItem('pass', true)
                            $(".submit-planning").removeAttr("disabled");
                            notif('success', 'Skill memenuhi kriteria pos!')
                        }
                    } else {
                        localStorage.setItem('pass', false)
                        $(".submit-planning").prop("disabled", true);
                        notif(data.status, data.message);
                    }
                },
                error: function(xhr) {
                    if (xhr.status == 0) {
                        localStorage.setItem('pass', false)
                        notif("error", 'Connection Error');
                        return;
                    }
                    localStorage.setItem('pass', false)
                    $(".submit-planning").prop("disabled", true);
                    notif("error", 'Internal Server Error');
                }
            });
        }

        $('#line').on('change', function() {
            let line = $('#line option:selected').text();
            let area = line.substring(0, 2);
            let name;

            // if (area !== 'DC') {
            // ajax request get total employee in line
            $.ajax({
                type: 'get',
                url: "{{ url('line/employees') }}",
                _token: "{{ csrf_token() }}",
                dataType: 'json',
                data: {
                    line: line
                },
                success: function(data) {
                    if (data.status == 'success') {

                        // add form based on employee
                        let html = '';
                        for (let i = 1; i <= data.total; i++) {
                            if (area === 'DS' && i == 1) {
                                name = 'Haito'
                                tag =
                                    `<input type="text" class="form-control" placeholder="Employee Name" name="pos[]" value="${name}" disabled>`
                            } else if (line === 'ASAN01' && i == 6) {
                                name = 'MH';
                                tag =
                                    `<input type="text" class="form-control" placeholder="Employee Name" name="pos[]" value="${name}" disabled>`;
                            } else if (@json($origin->name === 'ELECTRIC') && line.startsWith('AS') && line.charAt(2) !== '0' &&
                                i === data.total && data.total !== 1) {
                                name = 'Last Man';
                                tag =
                                    `<input type="text" class="form-control" placeholder="Employee Name" name="pos[]" value="${name}" disabled>`;
                            } else if (line == 'DELIVERY' && i === data.total && data
                                .total !== 1 || line == 'RECEIVING' && i === data.total &&
                                data.total !== 1) {
                                name = 'Admin';
                                tag =
                                    `<input type="text" class="form-control" placeholder="Employee Name" name="pos[]" value="${name}" disabled>`;
                            } else {
                                name = 'Pos';
                                tag =
                                    `<input type="text" class="form-control" placeholder="Employee Name" name="pos[]" value="${name} ${i}" disabled>`
                            }
                            html += `
                        <div class="row mb-3">
                            <div class="col-lg-3 col-sm-12">
                                <div class="mb-4 row align-items-center">
                                    <label for="exampleInputPassword1" class="form-label fw-semibold col-sm-3 col-form-label">${name}</label>
                                    <div class="col-9">
                                        ${tag}
                                        <input type="hidden" class="form-control" placeholder="Employee Name" name="pos[]" value="${i}">
                                    </div>
                                </div>
                            </div>
                            <div class="col-lg-9 col-sm-12">
                                <select class="select2 form-select select2-hidden-accessible employee_id" style="width: 100%; height: 36px" tabindex="-1" aria-hidden="true" name="employee_id[]" required>
                                    <option value="0">Select Employee</option>`;

                            // Assuming employees is a JavaScript array
                            employees.forEach(employee => {
                                html +=
                                    `<option value="${employee.id}">${employee.name}</option>`;
                            });

                            html += `
                                </select>
                            </div>
                        </div>`;
                        }
                        // Check if the container element exists
                        let container = $('.repeater-mp-container');
                        if (container.length) {
                            container.html(html);
                            // Re-initialize select2
                            container.find('.select2').select2();
                        } else {
                            console.error("Container element not found");
                        }
                    } else {
                        notif(data.status, data.message);
                    }
                },
                error: function(xhr) {
                    if (xhr.status == 0) {
                        localStorage.setItem('pass', false)
                        notif("error", 'Connection Error');
                        return;
                    }
                }
            });
            // }
        });

        $('#addPlanning').on('click', function() {
            $("#addPlanningCard").toggle();

            $("#icon").html($("#addPlanningCard").is(":visible") ? '<i class="ti ti-minus"></i>' :
                '<i class="ti ti-plus"></i>');
        })

        // Handle click on delete button
        $('.delete-button').on('click', function() {
            // Show the confirmation modal
            $('#confirmationModal').modal('show');

            // Get the form action URL from the delete button's data attribute
            var actionUrl = $(this).data('action');

            // Set the action attribute of the confirmation form
            $('#confirmationForm').attr('action', actionUrl);
        });

        // Handle click on confirm delete button
        $('#confirmDelete').on('click', function() {
            // Submit the form for deletion
            $('#confirmationForm').submit();
        });

        var deleteForm; // Variable to store the form to be submitted

        // Handle click on delete button
        $('.delete-button').on('click', function(event) {
            event.preventDefault(); // Prevent the default form submission

            // Store the form associated with the delete button
            deleteForm = $(this).closest('form');

            // Show the confirmation modal
            $('#confirmationModal').modal('show');
        });

        // Handle click on confirm delete button
        $('#confirmDelete').on('click', function() {
            if (deleteForm) {
                // Submit the stored form for deletion
                deleteForm.submit();
            }
        });
    });
</script>
