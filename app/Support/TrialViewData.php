<?php

namespace App\Support;

use App\Models;
use App\Services\ManpowerReport;
use App\Services\OperatorSkillCoverage;
use App\Services\ReportDurations;
use Carbon\Carbon;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;

class TrialViewData
{
    public const PAGES = [
        'dashboard' => 'dashboard', 'lines' => 'lineDashboard', 'line' => 'line',
        'planning' => 'planning', 'active' => 'employees', 'attendance' => 'attendance',
        'attendanceHistory' => 'attendanceHistory',
        'history' => 'history', 'report' => 'report', 'management' => 'henkatenManagement',
        'themes' => 'safetyThemeHistory', 'employees' => 'registEmployee', 'skills' => 'registSkill',
        'minimumSkills' => 'minimumSkill', 'skillMatrix' => 'skillMatrix', 'origins' => 'origins',
        'masterLines' => 'addLine', 'standard' => 'standard', 'opl' => 'opl', 'yells' => 'yel',
        'settings' => 'settings', 'employeeEdit' => 'editEmployee', 'employeeDetail' => 'detailEmployee',
        'minimumEdit' => 'editMinimumSkill', 'machines' => 'machines', 'machineHistory' => 'machineHistory',
    ];

    private function model(string $class, array $attributes = [], array $relations = [])
    {
        foreach (['date', 'created_at', 'updated_at', 'time_start', 'time_end', 'time_in', 'time_out', 'starts_at', 'expected_end_at', 'ended_at'] as $key) {
            if (is_string($attributes[$key] ?? null) && preg_match('/T\d{2}:\d{2}/', $attributes[$key])) {
                $attributes[$key] = Carbon::parse($attributes[$key])->setTimezone(config('app.timezone'))->toDateTimeString();
            }
        }
        $model = new $class;
        $model->setRawAttributes($attributes);
        foreach ($relations as $name => $value) {
            $model->setRelation($name, $value);
        }
        $model->preventsLazyLoading = true;

        return $model;
    }

    public function make(array $state, string $page, ?string $id): array
    {
        $origins = collect($state['origins'])->map(fn ($row) => $this->model(Models\Origin::class, [
            'id' => $row['id'], 'name' => $row['name'], 'is_active' => $row['active'],
            'line_count' => collect($state['lines'])->where('originId', $row['id'])->count(),
            'employee_count' => collect($state['employees'])->where('originId', $row['id'])->count(),
        ]));
        $origin = $origins->firstWhere('id', $state['originId']) ?? $this->model(Models\Origin::class, ['id' => 'none', 'name' => 'Tidak ada origin aktif']);
        $shifts = collect($state['shifts'])->map(fn ($row) => $this->model(Models\Shift::class, [
            'id' => $row['id'], 'name' => $row['name'], 'time_start' => $row['start'], 'time_end' => $row['end'],
        ]));
        $shift = $shifts->firstWhere('id', $state['shiftId']);
        $skills = collect($state['skills'])->where('originId', $origin->id)->map(fn ($row) => $this->model(Models\Skill::class, [
            'id' => $row['id'], 'origin_id' => $origin->id, 'name' => $row['name'], 'levels' => $row['level'], 'level' => $row['level'],
        ]))->values();
        $masterEmployee = collect($state['employees'])->where('originId', $origin->id)->map(fn ($row) => $this->model(Models\Employee::class, [
            'id' => $row['id'], 'origin_id' => $origin->id, 'name' => $row['name'], 'npk' => $row['npk'],
            'role' => $row['role'], 'status' => $row['active'] ? 'active' : 'inactive', 'photo' => null,
            'created_at' => now()->toDateTimeString(),
        ], ['origin' => $origin, 'employeeSkill' => collect($row['skillIds'])->map(fn ($skillId) => $this->model(Models\EmployeeSkill::class,
            ['skill_id' => $skillId], ['skill' => $skills->firstWhere('id', $skillId)]))]))->values();
        $lines = collect($state['lines'])->where('originId', $origin->id)->map(function ($row) use ($origin, $state) {
            $attributes = ['id' => $row['id'], 'origin_id' => $origin->id, 'name' => $row['name'], 'photo' => 'DC-line.png',
                'is_active' => $row['active'] ?? true];
            foreach (['man', 'machine', 'method', 'material'] as $type) {
                $status = $state['judgements'][$row['id']]['types'][$type] ?? ($row['off'] ? 'off' : 'running');
                $attributes['status_'.$type] = in_array($status, ['off', 'running', 'henkaten', 'stop']) ? $status : 'running';
            }
            $positions = collect($row['positions'])->map(fn ($pos, $i) => $this->model(Models\Position::class, [
                'id' => $pos['id'], 'line_id' => $row['id'], 'pos' => $pos['label'], 'top' => $pos['top'] ?? 50, 'left' => $pos['left'] ?? 50 + $i * 50, 'size' => $pos['size'] ?? 5,
            ]));

            return $this->model(Models\Line::class, $attributes, ['origin' => $origin, 'position' => $positions, 'henkaten' => collect(), 'employeeActive' => collect()]);
        })->values();
        $machines = collect($state['machines'] ?? [])->where('originId', $origin->id)->map(fn ($row) => $this->model(Models\Machine::class, [
            'id' => $row['id'], 'code' => $row['code'], 'name' => $row['name'], 'origin_id' => $row['originId'],
            'line_id' => $row['lineId'], 'position' => $row['position'] ?? null, 'is_active' => $row['active'],
        ], ['line' => $lines->firstWhere('id', $row['lineId']), 'mapPosition' => isset($row['mapObjectId']) && ! empty($row['mapKey'])
            ? $this->model(Models\MachineMapPosition::class, ['machine_id' => $row['id'], 'line_id' => $row['lineId'], 'object_id' => $row['mapObjectId'], 'target_key' => $row['mapKey']]) : null]))->sortBy('code')->values();
        $management = collect($state['management'])->where('originId', $origin->id)->map(fn ($row) => $this->model(Models\HenkatenManagement::class, [
            'id' => $row['id'], 'henkaten_item' => $row['name'], 'table_no' => $row['tableNo'], '4M' => $row['type'], 'origin_id' => $origin->id, 'archived' => $row['archived'] ?? false,
        ]))->values();
        $records = collect($state['incidents'])->filter(fn ($row) => $lines->contains('id', $row['lineId']))->map(function ($row) use ($lines, $shift, $masterEmployee, $management) {
            $ts = $row['troubleshoot'];
            $approvals = $row['approvals'];
            $required = array_slice(['Leader', 'Supervisor', 'Manager'], 0, array_search($row['approvalLevel'], ['Leader', 'Supervisor', 'Manager']) + 1);
            $done = $ts && collect($required)->every(fn ($level) => ! empty($approvals[$level]));
            $troubleshoot = $ts ? $this->model(Models\Troubleshoot::class, [
                'id' => $row['id'].'-ts', 'troubleshoot' => $ts['description'], 'created_at' => $ts['date'],
                'done_by' => $ts['doneBy'], 'result_check' => $ts['resultCheck'], 'pic_safety' => $ts['safetyPic'] ?? '',
                'inspection_report' => $ts['inspectionReport'] ?? 'no need', 'part' => $ts['part'] ?? '',
                'before_treatment' => $ts['before'] ?? '', 'after_treatment' => $ts['after'] ?? '', 'pic_quality' => $ts['qualityPic'] ?? '',
                'photo' => ! empty($ts['attachments']) ? $row['id'].'-ts-attachment' : null,
            ], ['employee' => $masterEmployee->firstWhere('id', $ts['doneBy']), 'manAfter' => null, 'manBefore' => null]) : null;
            $replacements = collect($row['replacements'] ?? [])->map(function ($pair) use ($row, $masterEmployee) {
                $operator = ($pair['kind'] ?? '') !== 'jp';
                $before = $masterEmployee->firstWhere('id', $pair['beforeId']);
                $after = $masterEmployee->firstWhere('id', $pair['afterId']);
                return $this->model(Models\Troubleshoot::class, [
                    'henkaten_id' => $row['id'], 'employee_before_id' => $operator ? $pair['beforeId'] : null,
                    'employee_after_id' => $operator ? $pair['afterId'] : null,
                    'pic_before_id' => $operator ? null : $pair['beforeId'], 'pic_after_id' => $operator ? null : $pair['afterId'],
                ], ['manBefore' => $operator ? $before : null, 'manAfter' => $operator ? $after : null,
                    'picBefore' => $operator ? null : $before, 'picAfter' => $operator ? null : $after]);
            });
            $period = isset($row['manPeriod']) ? $this->model(Models\HenkatenManPeriod::class, [
                'henkaten_id' => $row['id'], 'parent_id' => $row['manPeriod']['parentId'] ?? null,
                'starts_at' => $row['manPeriod']['startsAt'], 'expected_end_at' => $row['manPeriod']['expectedEndAt'],
                'ended_at' => $row['manPeriod']['endedAt'] ?? null,
            ]) : null;
            $approval = $this->model(Models\Approval::class, [
                'id' => $row['id'].'-approval', 'status' => $row['approvalLevel'],
                'ldr' => $approvals['Leader']['name'] ?? null, 'spv' => $approvals['Supervisor']['name'] ?? null,
                'mgr' => $approvals['Manager']['name'] ?? null, 'updated_at' => $row['closedAt'] ?? $ts['date'] ?? $row['date'],
            ]);
            $henkaten = $this->model(Models\Henkaten::class, [
                'id' => $row['id'], 'line_id' => $row['lineId'], '4M' => $row['type'], 'status' => $row['status'],
                'date' => $row['date'], 'created_at' => $row['date'], 'updated_at' => $row['closedAt'] ?? $row['date'],
                'abnormality' => $row['abnormality'], 'category' => $row['category'],
                'categories' => isset($row['categories']) ? json_encode($row['categories']) : null,
                'henkaten_tables' => isset($row['tables']) ? json_encode($row['tables']) : null,
                'is_done' => $done ? '1' : '0',
                'sudah_ditangani' => (bool) $ts, 'approval_lengkap' => $done,
                'time_start' => $row['date'], 'time_end' => $row['date'], 'planned' => $row['period'] === 'Planned' ? '1' : '0',
                'start_date' => isset($row['manPeriod']) ? substr($row['manPeriod']['startsAt'], 0, 10) : null,
                'end_date' => isset($row['manPeriod']) ? substr($row['manPeriod']['expectedEndAt'], 0, 10) : null,
                'photo' => ! empty($row['attachments']) ? $row['id'].'-attachment' : null,
            ], ['line' => $lines->firstWhere('id', $row['lineId']), 'shift' => $shift,
                'reference' => $this->model(Models\HenkatenReference::class, [
                    'henkaten_id' => $row['id'], 'case_number' => $row['caseNumber'] ?? null,
                    'machine_id' => $row['machineId'] ?? null, 'machine_code' => $row['machineCode'] ?? null,
                    'machine_name' => $row['machineName'] ?? null, 'line_name' => $row['lineName'] ?? null,
                ]),
                'employee' => $masterEmployee->first(), 'henkatenManagement' => $management->firstWhere('id', $row['managementId'] ?? null),
                'troubleshoot' => $troubleshoot, 'approval' => $approval, 'operatorReplacements' => $replacements, 'manPeriod' => $period]);
            $replacements->each(fn ($replacement) => $replacement->setRelation('henkaten', $henkaten));
            $approval->setRelation('henkaten', $henkaten);

            return $henkaten;
        })->sortByDesc('date')->values();
        $activeEmployees = collect();
        $activePics = collect();
        $activeMhs = collect();
        $groupedArray = [];
        $isAttendanceHistory = $page === 'attendanceHistory';
        $attendanceHistory = $isAttendanceHistory ? app(\App\Services\AttendanceHistory::class) : null;
        $attendanceFilters = $attendanceHistory?->filters(request()->query());
        $attendanceDate = $isAttendanceHistory ? Carbon::parse($attendanceFilters['date'])->startOfDay() : now();
        $scannedPlans = $isAttendanceHistory ? collect($state['attendance'])
            ->whereIn('date', [$attendanceDate->toDateString(), $attendanceDate->copy()->addDay()->toDateString()])
            ->pluck('planId')->unique()->all() : [];
        foreach ($state['planning'] as $plan) {
            $line = $lines->firstWhere('id', $plan['lineId']);
            if (! $line) {
                continue;
            }
            $planShift = $shifts->firstWhere('id', $plan['shiftId']);
            $key = implode('|', [$planShift->name, $line->name, $plan['from'], $plan['to'], $line->id, $planShift->id]);
            $groupedArray[$key] = collect($plan['assignments'])->map(function ($a) use ($masterEmployee, $line) {
                $employee = $masterEmployee->firstWhere('id', $a['employeeId']);

                return (object) ['employee_id' => $a['employeeId'], 'name' => $employee?->name, 'npk' => $employee?->npk,
                    'pos_id' => $a['posId'], 'pos' => $line->position->firstWhere('id', $a['posId'])?->pos];
            })->all();
            if ($page !== 'planning' && ((! $isAttendanceHistory && $plan['shiftId'] !== $state['shiftId'])
                || (($plan['from'] > $attendanceDate->toDateString() || $plan['to'] < $attendanceDate->toDateString())
                    && ! in_array($plan['id'], $scannedPlans, true)))) {
                continue;
            }
            foreach ([...$plan['assignments'], ['employeeId' => $plan['jpId'] ?? '', 'kind' => 'jp'], ['employeeId' => $plan['mhId'] ?? '', 'kind' => 'mh']] as $assignment) {
                if (empty($assignment['employeeId'])) {
                    continue;
                }
                $activeId = $plan['id'].'~'.$assignment['employeeId'];
                $attendance = collect($state['attendance'])->where('planId', $plan['id'])->where('employeeId', $assignment['employeeId'])
                    ->filter(fn ($a) => $isAttendanceHistory
                        ? in_array($a['date'], [$attendanceDate->toDateString(), $attendanceDate->copy()->addDay()->toDateString()], true)
                        : $a['date'] === $attendanceDate->toDateString())
                    ->map(fn ($a) => $this->model(Models\Attendance::class, ['id' => $a['id'], 'employee_active_id' => $activeId,
                        'time_in' => $a['timeIn'], 'time_out' => $a['timeOut'], 'created_at' => $a['timeIn']]))->values();
                $active = $this->model(Models\EmployeeActive::class, [
                    'id' => $activeId, 'employee_id' => $assignment['employeeId'], 'line_id' => $line->id, 'shift_id' => $planShift->id,
                    'pos_id' => $assignment['posId'] ?? null,
                    'active_from' => $plan['from'], 'expired_at' => $plan['to'],
                ], ['employee' => $masterEmployee->firstWhere('id', $assignment['employeeId']), 'line' => $line,
                    'pos' => $line->position->firstWhere('id', $assignment['posId'] ?? null), 'shift' => $planShift, 'attendance' => $attendance]);
                if (($assignment['kind'] ?? '') === 'jp') {
                    $activePics->push($active);
                } elseif (($assignment['kind'] ?? '') === 'mh') {
                    $activeMhs->push($active);
                } else {
                    $activeEmployees->push($active);
                }
            }
        }
        foreach ($lines as $line) {
            $line->setRelation('employeeActive', $activeEmployees->where('line_id', $line->id)->values());
            $line->setRelation('henkaten', $records->where('line_id', $line->id)->values());
        }
        $yells = collect($state['yells'])->map(fn ($row) => $this->model(Models\Yell::class, [
            'id' => $row['id'], 'date' => sprintf('2024-01-%02d', $row['day']),
            'item_no_1' => $row['first'], 'item_no_2' => $row['second'], 'item_no_3' => $row['third'],
        ]));
        $docs = fn ($kind) => collect($state['documents'])->where('originId', $origin->id)->where('kind', $kind)
            ->map(fn ($row) => (object) ['id' => $row['id'], 'origin_id' => $origin->id, 'file' => $row['id'].'/'.basename($row['file']['name'])])->values();
        $briefing = $state['briefing'][$origin->id] ?? [];
        $pivot = (object) ['supervisor' => $masterEmployee->firstWhere('id', $briefing['supervisor'] ?? ''),
            'firstPic' => $masterEmployee->firstWhere('id', $briefing['leader1'] ?? ''), 'secondPic' => $masterEmployee->firstWhere('id', $briefing['leader2'] ?? '')];
        $visible = $records->filter(fn ($h) => ! $h->approval_lengkap || Carbon::parse($h->updated_at)->isToday()
            || $h->manPeriod?->isOpenAt(now()));
        $data = compact('origin', 'origins', 'shift', 'shifts', 'lines', 'masterEmployee', 'skills', 'activeEmployees', 'activePics', 'activeMhs', 'groupedArray', 'pivot', 'records', 'yells');
        $data += [
            'machines' => $machines, 'machineMapLayouts' => $page === 'machines' ? \App\Services\MachineMap::layouts($lines) : [],
            'canManageMachines' => in_array($state['role'], ['ADMIN', 'LDR', 'SPV', 'MGR'], true),
            'trialFrame' => true, 'originId' => $origin->id, 'lineGroups' => $origin->name, 'dashboardVersion' => 'trial',
            'whatsappGroups' => collect((array) ($state['settings']['whatsappGroups'] ?? []))->filter(fn ($value) => is_string($value) && $value !== '')->all(),
            'yell' => $yells->first(fn ($yell) => $yell->dayOfMonth() === now()->day), 'supervisors' => $masterEmployee,
            'currentShift' => $shift, 'activeProblems' => $visible->keyBy('line_id'),
            'employees' => $masterEmployee, 'operators' => $masterEmployee->where('role', 'Operator'), 'pics' => $masterEmployee,
            'histories' => $visible->take(2), 'active4mProblems' => $visible,
            'bahanMeeting' => $records->groupBy(fn ($h) => $shift->occurrenceKey(Carbon::parse($h->date))),
            'henkatenManagements' => $management->where('archived', false)->values(), 'masterSkill' => $skills,
            'minimumSkills' => collect($state['minimumSkills'])->where('originId', $origin->id)->map(fn ($row) => (object) [
                'id' => $row['id'], 'line_id' => $row['lineId'], 'pos' => $lines->firstWhere('id', $row['lineId'])?->position->firstWhere('id', $row['posId'])?->pos,
                'skill_id' => $row['skillId'], 'level' => $skills->firstWhere('id', $row['skillId'])?->levels ?? 1,
                'skill' => $skills->firstWhere('id', $row['skillId']),
            ]),
            'safetyThemeHistories' => $yells, 'standards' => $docs('standard'), 'opls' => $docs('opl'),
            'showUnscannedEmployeesOnMap' => $state['settings']['showUnscanned'] ?? true,
            'totalEmployees' => $masterEmployee->count(), 'activeCount' => $masterEmployee->where('status', 'active')->count(),
            'withoutSkill' => $masterEmployee->filter(fn ($e) => $e->employeeSkill->isEmpty())->count(), 'newThisMonth' => $masterEmployee->count(),
            'totalLines' => $lines->count(), 'totalPositions' => $lines->sum(fn ($l) => $l->position->count()), 'withCoordinates' => $lines->count(),
        ];
        if ($page === 'dashboard') {
            $data['employees'] = $masterEmployee->where('status', 'active')->whereIn('role', ['Leader', 'LDR', 'JP', 'SPV']);
            $data['supervisors'] = $masterEmployee->where('status', 'active')->where('role', 'SPV');
        }
        if ($page === 'skillMatrix') {
            $data['skills'] = $docs('skillMatrix');
            $data['showDocuments'] = request()->query('tab') === 'dokumen';
            if (! $data['showDocuments']) {
                $data['coverage'] = OperatorSkillCoverage::build($lines, $data['minimumSkills'], $masterEmployee, request()->query());
            }
        }
        if ($page === 'planning') {
            $data['operators'] = $masterEmployee->where('status', 'active')->whereIn('role', ['Operator', 'JP']);
            $data['pics'] = $masterEmployee->where('status', 'active')->whereNotIn('role', ['Operator', 'MH']);
            $data['planningMhCandidates'] = $masterEmployee->where('status', 'active')->whereIn('role', ['Operator', 'JP', 'MH']);
        }
        $paths = ['planning' => '/employee/planning', 'active' => '/employee/active', 'attendance' => '/attendance',
            'attendanceHistory' => '/attendance/history',
            'history' => '/history', 'report' => '/dashboard/report', 'management' => '/henkatenManagement', 'themes' => '/safetyThemeHistory',
            'employees' => '/employee', 'skills' => '/skill', 'minimumSkills' => '/skill/minimum', 'skillMatrix' => '/skillMatrix',
            'origins' => '/origins', 'masterLines' => '/lines', 'machines' => '/machines', 'machineHistory' => '/machines', 'standard' => '/standard', 'opl' => '/opl', 'yells' => '/yell', 'settings' => '/settings'];
        $data['trialPath'] = $page === 'line' ? '/line/'.$id : ($paths[$page] ?? '/dashboard');
        $data['trialLineMenu'] = $lines->where('is_active', true)->map(fn ($line) => [$line->name, '/line/'.$line->id, '/line/'.$line->id, $records->where('line_id', $line->id)->where('approval_lengkap', false)->count()])->values()->all();
        if (in_array($page, ['dashboard', 'lines', 'attendance', 'active'], true)) {
            $data['lines'] = $lines->where('is_active', true)->values();
        }
        if ($page === 'employees') {
            $data['skills'] = $skills->pluck('name')->unique();
        }
        if ($page === 'employees') {
            $filteredEmployees = $masterEmployee->filter(fn ($e) => ! request('q') || str_contains(mb_strtolower($e->name.' '.$e->npk), mb_strtolower(request('q'))));
            $data['masterEmployee'] = new LengthAwarePaginator($filteredEmployees->values(), $filteredEmployees->count(), max(1, $filteredEmployees->count()), 1, ['path' => url('/employee')]);
        }
        if ($page === 'masterLines') {
            $data['lines'] = new LengthAwarePaginator($lines->values(), $lines->count(), max(1, $lines->count()), 1, ['path' => url('/lines')]);
        }
        if ($page === 'machines' || $page === 'machineHistory') {
            $data['machineTotal'] = $machines->count();
            $data['machineActive'] = $machines->where('is_active', true)->count();
            if ($page === 'machines') {
                $items = $machines->filter(fn ($m) => ! request('q') || str_contains(mb_strtolower($m->code.' '.$m->name), mb_strtolower(request('q'))))->values();
                $data['machines'] = new LengthAwarePaginator($items->forPage((int) request('page', 1), 20), $items->count(), 20, (int) request('page', 1), ['path' => url('/machines'), 'query' => request()->query()]);
            } else {
                $machine = $machines->firstWhere('id', $id);
                abort_unless($machine, 404);
                $items = $records->filter(fn ($h) => $h->reference?->machine_id === $machine->id)->values();
                $data['machine'] = $machine;
                $data['records'] = new LengthAwarePaginator($items->forPage((int) request('page', 1), 20), $items->count(), 20, (int) request('page', 1), ['path' => route('machines.history', $machine)]);
            }
        }
        if (in_array($page, ['employeeEdit', 'employeeDetail'])) {
            $employee = $masterEmployee->firstWhere('id', $id);
            abort_unless($employee, 404);
            $data = array_replace($data, ['employee' => $employee, 'skills' => $employee->employeeSkill, 'allSkills' => $skills, 'nameSkills' => $skills->unique('name')]);
        }
        if ($page === 'minimumEdit') {
            $minimum = $data['minimumSkills']->firstWhere('id', $id);
            abort_unless($minimum, 404);
            $positions = $lines->mapWithKeys(fn ($line) => [$line->id => $line->position->pluck('pos')->all()]);
            $data = array_replace($data, ['minimumSkill' => $minimum, 'skillName' => $skills, 'selectedPositions' => $positions[$minimum->line_id] ?? [], 'linePositions' => $positions]);
        }
        if ($page === 'attendance') {
            $data['employees'] = $activeEmployees->groupBy('line_id');
            $data['pics'] = $activePics->concat($activeMhs);
        }
        if ($isAttendanceHistory) {
            $data = array_replace($data, $attendanceHistory->page(
                $attendanceHistory->fromPlanning($activeEmployees, $activePics, $attendanceDate),
                $attendanceFilters, route('attendance.history', $origin->id)
            ), ['attendanceDate' => $attendanceDate, 'attendanceFilters' => $attendanceFilters]);
        }
        if ($page === 'line') {
            $line = $lines->firstWhere('id', $id);
            abort_unless($line, 404);
            [$before, $after] = Models\Line::tetangga($lines, $id);
            $manActive = $records->filter(fn ($h) => $h->manPeriod?->isOpenAt(now()) && !$h->manPeriod->starts_at->isFuture());
            $manMappings = $manActive->where('line_id', $id)->flatMap->operatorReplacements;
            $borrowed = $manActive->flatMap->operatorReplacements
                ->flatMap(fn ($replacement) => collect([$replacement->employee_after_id, $replacement->pic_after_id])
                    ->filter()->mapWithKeys(fn ($id) => [$id => $replacement]));
            $data = array_replace($data, [
                'line' => $line, 'lineMap' => $line, 'lineSebelum' => $before, 'lineSesudah' => $after, 'daftarLine' => $lines,
                'activeEmployees' => $activeEmployees->where('line_id', $id),
                'originAssignments' => $activeEmployees, 'manBorrowed' => $borrowed,
                'activePic' => $activePics->firstWhere('line_id', $id), 'activeMh' => $activeMhs->firstWhere('line_id', $id),
                'attendance' => $activeEmployees->flatMap->attendance, 'manHenkaten' => $manMappings,
                'saranIsian' => array_fill_keys(['part', 'pic_safety', 'pic_quality', 'done_by', 'troubleshoot'], []),
                'abnormalityBerulang' => collect(),
                'machines' => $machines->where('line_id', $id)->where('is_active', true)->values(),
                'mapMachines' => $machines->where('line_id', $id)->values(),
                'histories' => $records->where('line_id', $id)->map->approval,
                'pendingHistoryCount' => $records->where('line_id', $id)->where('approval_lengkap', false)->count(),
            ]);
        }
        if ($page === 'history') {
            $data = array_replace($data, $this->history($records));
        }
        if ($page === 'report') {
            $data = array_replace($data, $this->report($records));
        }

        $actions = $records->filter(fn ($h) => $this->needsAction($h));
        $historyUrl = fn ($action = null) => route('history', array_filter(['originId' => $origin->id, 'status' => 'mine', 'action' => $action]));
        $data['trialHeaderContext'] = [
            'origin' => ['name' => $origin->name], 'shift' => ['name' => $shift->name],
            'role_label' => ['JP' => 'JP', 'LDR' => 'Leader', 'SPV' => 'Supervisor', 'MGR' => 'Manager'][auth()->user()->role] ?? auth()->user()->role,
            'actions' => ['total' => $actions->count(), 'url' => $historyUrl(),
                'troubleshoot' => ['count' => $actions->where('sudah_ditangani', false)->count(), 'url' => $historyUrl('troubleshoot')],
                'approval' => ['count' => $actions->where('sudah_ditangani', true)->count(), 'url' => $historyUrl('approval')]],
        ];

        return $data;
    }

    private function needsAction($h): bool
    {
        return match (auth()->user()->role) {
            'JP' => ! $h->sudah_ditangani,
            'LDR' => ! $h->sudah_ditangani || ! $h->approval?->ldr,
            'SPV' => $h->sudah_ditangani && $h->approval?->ldr && ! $h->approval?->spv && $h->approval?->status !== 'Leader',
            'MGR' => $h->sudah_ditangani && $h->approval?->ldr && $h->approval?->spv && ! $h->approval?->mgr && $h->approval?->status === 'Manager',
            default => false,
        };
    }

    private function history(Collection $records): array
    {
        $needsAction = fn ($h) => $this->needsAction($h);
        $month = request('month');
        $historyMonth = is_string($month) && preg_match('/^\d{4}-(0[1-9]|1[0-2])$/D', $month) ? $month : null;
        $filtered = $records->filter(fn ($h) => (! request('line') || $h->line_id === request('line'))
            && (! request('incident') || $h->id === request('incident'))
            && (! request('type') || $h->{'4M'} === request('type'))
            && (! request('category') || in_array(request('category'), $h->categoryNames(), true))
            && (!$historyMonth || Carbon::parse($h->date)->format('Y-m') === $historyMonth)
            && (! request('date') || Carbon::parse($h->date)->toDateString() === request('date'))
            && (! request('q') || str_contains(mb_strtolower($h->abnormality.' '.$h->line->name.' '.$h->category.' '.$h->case_number.' '.$h->machine_label), mb_strtolower(request('q')))));
        if (request('status') === 'belum') {
            $filtered = $filtered->where('sudah_ditangani', false);
        }
        if (request('status') === 'approval') {
            $filtered = $filtered->where('sudah_ditangani', true)->where('approval_lengkap', false);
        }
        if (request('status') === 'mine') {
            $filtered = $filtered->filter($needsAction);
            if (request('action') === 'troubleshoot') {
                $filtered = $filtered->where('sudah_ditangani', false);
            }
            if (request('action') === 'approval') {
                $filtered = $filtered->where('sudah_ditangani', true);
            }
        }
        $sort = request('sort') === 'status' ? 'status' : 'date';
        $direction = request('direction') === 'asc' ? 'asc' : 'desc';
        $key = $sort === 'status' ? fn ($h) => ! $h->sudah_ditangani ? 0 : ($h->approval_lengkap ? 2 : 1) : 'date';
        $filtered = $direction === 'asc' ? $filtered->sortBy($key) : $filtered->sortByDesc($key);
        $perPage = request('per_page') === 'all' ? 'all' : max(1, min(100, (int) request('per_page', 10)));
        $size = $perPage === 'all' ? max(1, $filtered->count()) : $perPage;
        $history = new LengthAwarePaginator($filtered->values()->forPage((int) request('page', 1), $size), $filtered->count(), $size, (int) request('page', 1), ['path' => url('/history')]);
        $history->withQueryString();

        return ['henkatenHistory' => $history, 'linkedIncident' => $records->firstWhere('id', request('incident')),
            'historyTotal' => $records->count(), 'historyMonthTotal' => $records->filter(fn ($h) => Carbon::parse($h->date)->isCurrentMonth())->count(),
            'historyUnfinishedTotal' => $records->where('sudah_ditangani', false)->count(), 'myActionTotal' => $records->filter($needsAction)->count(),
            'historyDistribution' => $records->countBy('4M'), 'recentHistory' => $records, 'historyPerPage' => $perPage,
            'historySort' => $sort, 'historyDirection' => $direction, 'historyMonth' => $historyMonth,
            'historyCategory' => request('category'), 'showAllHistory' => $perPage === 'all'];
    }

    private function report(Collection $records): array
    {
        $start = Carbon::parse(request('month', now()->format('Y-m')).'-01')->startOfMonth();
        $end = $start->copy()->endOfMonth();
        $manpowerReport = ManpowerReport::summarize($records, $start, $start->copy()->addMonth());
        $records = $records->filter(fn ($h) => Carbon::parse($h->date)->between($start, $end));
        $resolved = $records->where('approval_lengkap', true);
        $reportDurations = ReportDurations::summarize($records->map(fn ($h) => [
            'id' => $h->id, 'date' => $h->date,
            'handled_at' => $h->troubleshoot?->created_at,
            'approved_at' => $h->getRelation('approval')?->updated_at,
            'approval_lengkap' => $h->approval_lengkap,
        ]));
        $pareto = fn ($key) => $records->groupBy($key)->map(fn ($group, $label) => (object) ['label' => $label, 'total' => $group->count()])->sortByDesc('total')->values();
        $repeatIssues = $records->groupBy(fn ($h) => json_encode([$h->line_id, $h->{'4M'}, mb_strtolower(trim(preg_replace('/\s+/', ' ', $h->abnormality)))]))
            ->filter(fn ($group) => $group->count() > 1)
            ->map(fn ($group) => (object) ['line_id' => $group->first()->line_id, 'line_name' => $group->first()->line->name,
                'type' => $group->first()->{'4M'}, 'abnormality' => $group->first()->abnormality, 'total' => $group->count()])
            ->sortByDesc('total')->values();

        return ['start' => $start, 'end' => $end, 'records' => $records, 'totalRecords' => $records->count(), 'affectedLines' => $records->pluck('line_id')->unique()->count(),
            'resolvedRecords' => $resolved, 'reportDurations' => $reportDurations, 'manpowerReport' => $manpowerReport,
            'dailyCounts' => $records->countBy(fn ($h) => Carbon::parse($h->date)->toDateString()), 'pareto4M' => $pareto('4M'),
            'paretoLines' => $records->groupBy('line_id')->map(fn ($group, $id) => (object) ['line_id' => $id, 'label' => $group->first()->line->name, 'total' => $group->count()])->values(),
            'paretoCategories' => $records->flatMap(fn ($h) => $h->categoryNames())->countBy()
                ->map(fn ($total, $label) => (object) ['label' => $label, 'total' => $total])->sortByDesc('total')->values(),
            'repeatIssues' => $repeatIssues, 'filters' => []];
    }
}
