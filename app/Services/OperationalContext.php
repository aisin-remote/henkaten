<?php

namespace App\Services;

use App\Models\Employee;
use App\Models\Henkaten;
use App\Models\Origin;
use App\Models\PicActive;
use App\Models\Pivot;
use App\Models\Shift;
use App\Models\User;
use Carbon\Carbon;

class OperationalContext
{
    public function __construct(private CurrentAttendance $currentAttendance)
    {
    }

    public function forUser(User $user, string $originId): array
    {
        abort_if($user->isTrial(), 403);
        abort_unless(in_array($originId, $user->activeOriginIds(), true), 403);

        $now = Carbon::now();
        $origins = Origin::active()->whereIn('id', $user->activeOriginIds())->orderBy('name')->get(['id', 'name']);
        $origin = $origins->firstWhere('id', $originId);
        abort_unless($origin, 403);

        $shifts = Shift::all(['id', 'name', 'time_start', 'time_end']);
        $shift = Shift::resolveProduction($shifts, $now);
        $nextTransition = $shifts->whereIn('name', Shift::PRODUCTION_NAMES)->map(function ($item) use ($now) {
            $next = $now->copy()->setTimeFromTimeString($item->time_start);

            return $next->greaterThan($now) ? $next : $next->addDay();
        })->sortBy(fn ($next) => $next->getTimestamp())->first();

        $baseOrigin = Henkaten::query()->whereHas('line', fn ($line) => $line->where('origin_id', $originId));
        $actions = (clone $baseOrigin)->needsActionFor($user->role);
        $troubleshoot = (clone $actions)->whereDoesntHave('troubleshoot')->count();
        $approval = (clone $actions)->whereHas('troubleshoot')
            ->when($user->role === 'JP', fn ($q) => $q->whereDoesntHave('approval', fn ($a) => $a->where('is_legacy', false)->whereNotNull('jp')->whereNotIn('jp', ['', '0'])))
            ->count();
        $quality = $user->canApproveQuality()
            ? (clone $baseOrigin)->needsQualityAction()->count()
            : 0;
        $totalActions = (clone $actions)->count();
        $activeShifts = $shifts->filter(fn (Shift $item) => $item->isActiveAt($now));
        $plannedJps = $this->currentAttendance->planning(PicActive::query(), $now, $activeShifts)
            ->select('employee_id')->whereHas('line', fn ($line) => $line->active()->where('origin_id', $originId));
        $jpNames = Employee::active()->where('origin_id', $originId)->whereIn('id', $plannedJps)
            ->distinct()->orderBy('name')->pluck('name')->all();
        $supervisor = Pivot::briefingPerson($originId, 'supervisor', $now->toDateString());
        $historyUrl = fn ($action = null) => route('history', array_filter([
            'originId' => $originId, 'status' => 'mine', 'action' => $action,
        ]));

        return [
            'origin' => ['id' => $origin->id, 'name' => $origin->name],
            'origins' => $origins->map(fn ($item) => ['id' => $item->id, 'name' => $item->name,
                'url' => route('dashboard.index', ['originId' => $item->id])])->all(),
            'shift' => $shift ? ['name' => $shift->displayLabel(), 'start' => substr($shift->time_start, 0, 5),
                'end' => substr($shift->time_end, 0, 5), 'timezone' => $now->format('T')] : null,
            'next_transition_at' => $nextTransition?->toIso8601String(),
            'jp_names' => $jpNames,
            'supervisor' => $supervisor?->origin_id === $originId ? $supervisor->name : null,
            'role_label' => ['JP' => 'JP', 'LDR' => 'Leader', 'SPV' => 'Supervisor', 'MGR' => 'Manager'][$user->role] ?? $user->role,
            'actions' => ['total' => $totalActions,
                'troubleshoot' => ['count' => $troubleshoot, 'url' => $historyUrl('troubleshoot')],
                'approval' => ['count' => $approval, 'url' => $historyUrl('approval')],
                'quality' => ['count' => $quality, 'url' => route('history', ['originId' => $originId, 'status' => 'quality_pending'])],
                'url' => $historyUrl()],
            'refresh_url' => route('operational.context', ['originId' => $originId]),
            'generated_at' => $now->toIso8601String(),
        ];
    }
}
