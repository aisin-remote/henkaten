<?php

namespace App\Services;

use App\Models\Approval;
use App\Models\EmployeeActive;
use App\Models\Henkaten;
use App\Models\Line;
use App\Models\Machine;
use App\Models\MhActive;
use App\Models\PicActive;
use App\Models\Shift;
use App\Models\SystemSetting;
use App\Models\Troubleshoot;
use Carbon\Carbon;

class LineMapSnapshot
{
    public function __construct(private CurrentAttendance $currentAttendance)
    {
    }

    public static function status(Line $line): array
    {
        $styles = [
            'running' => ['circle', 'success', 'ok', 'run'],
            'henkaten' => ['triangle', 'warning', 'warn', 'hen'],
            'stop' => ['x', 'danger', 'ng', 'stop'],
            'off' => ['zzz', 'dark', 'off', 'off'],
        ];
        $statuses = [];
        $modals = [];
        foreach (['method', 'man', 'material', 'machine'] as $type) {
            $value = $line->{'status_'.$type};
            $statuses[$type] = isset($styles[$value]) ? $value : 'off';
            [$shape, , $tone] = $styles[$statuses[$type]];
            $modals[] = [
                'modalId' => $type.'Modal', 'modalTitle' => ucfirst($type).' Henkaten',
                'title' => strtoupper($type), 'shape' => $shape, 'tone' => $tone,
                'status' => $value === 'running' ? 'NO HENKATEN' : strtoupper($statuses[$type]),
            ];
        }
        $worst = LineStatusService::resolve($statuses, in_array('running', $statuses, true) ? 'running' : 'off');
        [$shape_status, $color_status, , $tone] = $styles[$worst];
        $overall_status = strtoupper($worst);
        $overallClass = 'is-'.$tone;

        return compact('statuses', 'modals', 'shape_status', 'color_status', 'overall_status', 'overallClass');
    }

    public static function scene(Line $line, int $petaArah, $activeEmployees, $attendance, $manHenkaten,
        $manBorrowed, bool $showUnscannedEmployeesOnMap, $checkedOut): array
    {
        $mapPath = public_path('assets/images/' . $line->photo);
        $petaLayout = LineMapLayout::forPhoto($line->photo, $petaArah);
        $petaGambar = is_file($mapPath) ? asset('assets/images/'.$line->photo) : null;
        [$mapW, $mapH] = @getimagesize($mapPath) ?: [2617, 1745];
        $vhPx = 10.8;
        $manAfterMap = $manHenkaten->filter(fn($man) => $man->manAfter)->pluck('manAfter', 'employee_before_id')->all();
        $isBody = $line->origin_id === env('ORIGIN_BODY');
        $petaIso = [];
        $stations = [];
        $assignments = $activeEmployees->groupBy('pos_id');
        foreach ($line->position->sortBy('pos', SORT_NATURAL) as $pos) {
            $sisiPx = ($pos->size ?: 5) * $vhPx;
            $point = [
                'pos' => (string) $pos->pos,
                'fx' => $pos->left === null ? null : round(($pos->left * $vhPx + $sisiPx / 2) / $mapW, 5),
                'fy' => $pos->top === null ? null : round(($pos->top * $vhPx + $sisiPx / 2) / $mapH, 5),
            ];
            $state = 'empty';
            $occupied = false;
            foreach ($assignments->get($pos->id, []) as $emp) {
                $replacement = $manAfterMap[$emp->employee_id] ?? null;
                if (!$replacement && $manBorrowed->has($emp->employee_id)) {
                    continue;
                }
                $present = $isBody || $replacement || $attendance->contains('employee_active_id', $emp->id);
                if (!$present && $checkedOut->contains($emp->id)) {
                    $state = 'left';
                    continue;
                }
                if (!$present && !$showUnscannedEmployeesOnMap) {
                    $state = 'unscanned';
                    continue;
                }
                $person = $replacement ?? $emp->employee;
                $photo = $person?->photo;
                $petaIso[] = $point + [
                    'nama' => $person?->name ?? 'Operator',
                    'npk' => $person?->npk ?? '',
                    'foto' => $photo && is_file(public_path('uploads/doc/'.$photo)) ? asset('uploads/doc/'.$photo) : '',
                    'hadir' => $present,
                    'state' => $replacement ? 'replacement' : ($present ? 'present' : 'unscanned'),
                    'style' => sprintf('left:%.4f%%;top:%.4f%%;width:%.4f%%',
                        $pos->left * $vhPx / $mapW * 100, $pos->top * $vhPx / $mapH * 100, $sisiPx / $mapW * 100),
                ];
                $occupied = true;
            }
            if (!$occupied) {
                $stations[] = $point + ['state' => $state];
            }
        }
        // Status 4M dan mesin dapat berubah tanpa mengubah geometri atau identitas operator.
        $sceneKey = hash('sha256', json_encode([$line->photo, $petaLayout['sha256'] ?? null, $petaIso, $stations], JSON_THROW_ON_ERROR));
        foreach ($petaIso as $index => $person) {
            $petaIso[$index]['status'] = $line->status_man;
        }

        return compact('petaLayout', 'petaArah', 'petaGambar', 'petaIso', 'stations', 'sceneKey', 'manAfterMap', 'isBody');
    }

    public function load(Line $line, Carbon $now, bool $fullPage = false): array
    {
        $empOrigin = $line->origin_id;
        $relations = ['approval', 'qualityInspection', 'line.origin:id,name', 'reference', 'manPeriod'];
        $relations[] = $fullPage ? 'troubleshoot.employee' : 'troubleshoot:id,henkaten_id';
        if ($fullPage) {
            $relations[] = 'henkatenManagement';
        }
        $incidents = Henkaten::with($relations)
            ->withExists(['approval as approval_lengkap' => fn ($query) => $query->lengkap()])
            ->where('line_id', $line->id)
            ->visibleOnLine($now)
            ->latest('date')
            ->get();
        if ($fullPage) {
            $incidents->filter->isHandledMan()->load('operatorReplacements');
        }
        // Reflect an outstanding Leader approval even before the next scheduler tick.
        foreach ($incidents->groupBy('4M') as $type => $cases) {
            if ($type === 'man' || $line->{'status_'.$type} !== 'running') {
                continue;
            }
            $open = $cases->filter(fn ($case) => $case->is_done === '0'
                || ($case->troubleshoot && ! ($case->getRelation('approval')?->isOperationallyApproved())));
            $line->{'status_'.$type} = LineStatusService::resolve($open->pluck('status'));
        }
        $histories = $incidents->map(function (Henkaten $incident) {
            // View memakai baris approval; kejadian tanpa approval tetap harus terlihat.
            $approval = $incident->getRelation('approval') ?? new Approval(['henkaten_id' => $incident->id]);
            $incident->unsetRelation('approval');

            return $approval->setRelation('henkaten', $incident);
        });
        $pendingHistoryCount = $histories->filter(fn ($history) => $history->henkaten->is_done === '0'
            || !$history->henkaten->troubleshoot || !$history->henkaten->approval_lengkap
            || ($history->henkaten->manPeriod?->isOpenAt($now)))->count();

        $shifts = Shift::activeAt($now);

        // get active employee
        $activeEmployees = $this->currentAttendance->planning(EmployeeActive::with(['shift', 'employee', 'pos']), $now, $shifts)
            ->select(['id', 'line_id', 'employee_id', 'shift_id', 'pos_id'])
            ->where('line_id', $line->id)
            ->whereHas('employee', function ($query) use ($empOrigin) {
                $query->where('origin_id', $empOrigin);
            })
            ->get();

        // get active pic
        $activePic = $this->currentAttendance->planning(PicActive::with(['shift', 'employee']), $now, $shifts)
            ->where('line_id', $line->id)
            ->first();

        // get active mh
        $activeMh = $this->currentAttendance->planning(MhActive::with(['shift', 'employee']), $now, $shifts)
            ->where('line_id', $line->id)
            ->first();

        $manHenkaten = $shifts->isEmpty() ? collect() : Troubleshoot::with(['manAfter', 'picAfter'])
            ->where(fn ($query) => $query->where(fn ($pair) => $pair->whereNotNull('employee_before_id')->whereNotNull('employee_after_id'))
                ->orWhereNotNull('pic_after_id'))
            ->whereHas('henkaten', function ($query) use ($line, $now, $shifts) {
                $query->where('line_id', $line->id)->where('4M', 'man')
                    ->where(fn ($query) => $query
                        ->whereHas('manPeriod', fn ($period) => $period->activeAt($now))
                        ->orWhere(fn ($legacy) => $legacy->whereDoesntHave('manPeriod')
                            ->where('is_done', '1')->where('date', '<=', $now)
                            ->where(function ($occurrences) use ($now, $shifts) {
                                foreach ($shifts as $shift) {
                                    [$start] = $shift->boundsOn($shift->occurrenceDate($now));
                                    $occurrences->orWhere(fn ($occurrence) => $occurrence
                                        ->where('shift_id', $shift->id)->where('date', '>=', $start));
                                }
                            })));
            })
            ->orderBy('created_at')->orderBy('id')->get();
        $manBorrowed = Troubleshoot::with('henkaten.line')
            ->where(fn ($query) => $query->whereIn('employee_after_id', $activeEmployees->pluck('employee_id'))
                ->orWhereIn('pic_after_id', $activeEmployees->pluck('employee_id')))
            ->whereHas('henkaten', fn ($query) => $query->whereHas('manPeriod', fn ($period) => $period->activeAt($now)))
            ->get()->flatMap(fn ($replacement) => collect([$replacement->employee_after_id, $replacement->pic_after_id])
                ->filter()->mapWithKeys(fn ($id) => [$id => $replacement]));

        $records = $this->currentAttendance->loadRecords($activeEmployees, $now)->flatMap->attendance;
        $attendance = $records->whereNull('time_out');
        $checkedOut = $records->whereNotNull('time_out')->pluck('employee_active_id');

        $showUnscannedEmployeesOnMap = SystemSetting::boolean(
            $empOrigin,
            SystemSetting::SHOW_UNSCANNED_EMPLOYEES_ON_MAP,
            $empOrigin === env('ORIGIN_BODY')
        );
        $mapMachines = Machine::with('mapPosition')->where('line_id', $line->id)->where('origin_id', $empOrigin)->orderBy('code')->get();

        return compact('line', 'histories', 'pendingHistoryCount', 'shifts', 'activeEmployees',
            'activePic', 'activeMh', 'manHenkaten', 'manBorrowed', 'attendance', 'checkedOut',
            'showUnscannedEmployeesOnMap', 'mapMachines');
    }
}
