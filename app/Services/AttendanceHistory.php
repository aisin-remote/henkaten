<?php

namespace App\Services;

use App\Models\EmployeeActive;
use App\Models\PicActive;
use App\Models\Shift;
use Carbon\Carbon;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Validator;

class AttendanceHistory
{
    public function filters(array $input): array
    {
        $data = Validator::make($input, [
            'date' => 'nullable|date_format:Y-m-d|before_or_equal:today',
            'shift' => 'nullable|string|max:191',
            'line' => 'nullable|string|max:191',
            'status' => 'nullable|string|in:present,checked_out,not_scanned',
            'q' => 'nullable|string|max:100',
            'per_page' => 'nullable|string|in:10,25,50,100,all',
            'page' => 'nullable|integer|min:1',
        ])->validate();

        return [
            'date' => ($data['date'] ?? null) ?: now()->toDateString(),
            'shift' => $data['shift'] ?? '', 'line' => $data['line'] ?? '',
            'status' => $data['status'] ?? '', 'q' => trim($data['q'] ?? ''),
            'per_page' => $data['per_page'] ?? '25', 'page' => (int) ($data['page'] ?? 1),
        ];
    }

    public function forOrigin(string $originId, Carbon $date): Collection
    {
        $attendance = fn ($query) => $query->where('created_at', '>=', $date->copy()->startOfDay())
            ->where('created_at', '<', $date->copy()->addDays(2)->startOfDay());
        $relations = ['employee:id,name,npk', 'line:id,name', 'shift', 'attendance' => $attendance];
        $operators = EmployeeActive::with([...$relations, 'pos'])
            ->where(fn ($q) => $q->plannedAt($date)->orWhereHas('attendance', $attendance))
            ->whereHas('line', fn ($q) => $q->where('origin_id', $originId))->get();
        $pics = PicActive::with($relations)
            ->where(fn ($q) => $q->plannedAt($date)->orWhereHas('attendance', $attendance))
            ->whereHas('line', fn ($q) => $q->where('origin_id', $originId))->get();

        return $this->fromPlanning($operators, $pics, $date);
    }

    public function fromPlanning(Collection $operators, Collection $pics, Carbon $date): Collection
    {
        $rows = collect();
        foreach (['Operator' => $operators, 'PIC / JP' => $pics] as $role => $assignments) {
            $assignments = $assignments->filter(function ($assignment) use ($date) {
                if (! $assignment->shift || ! $assignment->employee) {
                    return false;
                }
                $day = $date->toDateString();
                if ($assignment->active_from && $assignment->expired_at
                    && substr((string) $assignment->active_from, 0, 10) <= $day
                    && substr((string) $assignment->expired_at, 0, 10) >= $day) {
                    return true;
                }
                // Midnight scans can reference Monday's new planning while belonging to Sunday's night shift.
                [$start, $end] = $this->shiftBounds($assignment->shift, $date);

                return $assignment->attendance->contains(fn ($record) => $record->created_at
                    && $record->created_at->gte($start) && $record->created_at->lt($end));
            });
            // JP may cover several lines; one scan covers that person's shift in this origin.
            $groups = $assignments->groupBy(fn ($a) => $role === 'PIC / JP'
                ? $a->employee_id.'|'.$a->shift_id
                : $a->employee_id.'|'.$a->shift_id.'|'.$a->line_id.'|'.$a->pos_id);
            foreach ($groups as $group) {
                $assignment = $group->first();
                $shift = $assignment->shift;
                if (! $shift || ! $assignment->employee) {
                    continue;
                }
                [$start, $end] = $this->shiftBounds($shift, $date);
                $records = $group->flatMap->attendance
                    ->filter(fn ($record) => $record->created_at && $record->created_at->gte($start) && $record->created_at->lt($end))
                    ->sortBy('created_at')->values();
                $first = $records->first();
                $last = $records->last();
                $position = $role === 'Operator' ? $assignment->getRelation('pos')?->pos : null;
                $rows->push((object) [
                    'date' => $date->toDateString(), 'shift_id' => $shift->id, 'shift_name' => $shift->displayLabel(),
                    'line_ids' => $group->pluck('line_id')->unique()->values()->all(),
                    'line_name' => $group->map(fn ($a) => $a->line?->name)->filter()->unique()->sort()->implode(', '),
                    'employee_name' => $assignment->employee->name, 'npk' => $assignment->employee->npk,
                    'role' => $role, 'position' => $position ? 'Pos '.$position : '—',
                    'time_in' => $first?->time_in ? Carbon::parse($first->time_in)->format('H:i') : null,
                    'time_out' => $last?->time_out ? Carbon::parse($last->time_out)->format('H:i') : null,
                    'status' => ! $first ? 'not_scanned' : ($last->time_out ? 'checked_out' : 'present'),
                ]);
            }
        }

        return $rows->sortBy([['line_name', 'asc'], ['shift_name', 'asc'], ['employee_name', 'asc']])->values();
    }

    private function shiftBounds(Shift $shift, Carbon $date): array
    {
        $start = $date->copy()->setTimeFromTimeString($shift->time_start);
        $end = $date->copy()->setTimeFromTimeString($shift->time_end);
        if ($end->lte($start)) {
            $end->addDay();
        }

        return [$start, $end];
    }

    public function page(Collection $rows, array $filters, string $url): array
    {
        $rows = $rows->filter(fn ($row) => (! $filters['shift'] || $row->shift_id === $filters['shift'])
            && (! $filters['line'] || in_array($filters['line'], $row->line_ids, true))
            && (! $filters['q'] || str_contains(mb_strtolower($row->employee_name.' '.$row->npk), mb_strtolower($filters['q']))))->values();
        $summary = ['scheduled' => $rows->count(),
            'present' => $rows->whereIn('status', ['present', 'checked_out'])->count(),
            'not_scanned' => $rows->where('status', 'not_scanned')->count(),
            'checked_out' => $rows->where('status', 'checked_out')->count()];
        if ($filters['status']) {
            $rows = $rows->where('status', $filters['status'])->values();
        }
        $size = $filters['per_page'] === 'all' ? max(1, $rows->count()) : (int) $filters['per_page'];
        $page = $filters['page'];

        return ['historySummary' => $summary, 'historyRows' => new LengthAwarePaginator(
            $rows->forPage($page, $size)->values(), $rows->count(), $size, $page, ['path' => $url, 'query' => $filters]
        )];
    }
}
