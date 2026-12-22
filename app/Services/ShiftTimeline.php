<?php

namespace App\Services;

use App\Models\Henkaten;
use App\Models\Line;
use App\Models\LineStatusEvent;
use App\Models\Shift;
use Carbon\Carbon;

class ShiftTimeline
{
    public function __construct(private LineStatusHistory $history)
    {
    }

    public function forLine(Line $line, Carbon $now): array
    {
        $shifts = Shift::whereIn('name', Shift::PRODUCTION_NAMES)->get();
        $shift = Shift::resolveProduction($shifts, $now);
        if (!$shift) {
            return ['shift' => null];
        }
        [$start, $end] = $shift->boundsOn($shift->occurrenceDate($now));
        // Match currentProductionAt during overlapping handover windows.
        foreach ($shifts as $next) {
            $nextStart = $start->copy()->setTimeFromTimeString($next->time_start);
            if ($nextStart->lte($start)) {
                $nextStart->addDay();
            }
            $end = $end->min($nextStart);
        }
        $until = $now->copy()->min($end);
        $state = $this->history->stateAtForLine($line->id, $start);
        $events = LineStatusEvent::where('line_id', $line->id)
            ->whereIn('type', LineStatusService::TYPES)
            ->where('changed_at', '>', $start)->where('changed_at', '<=', $until)
            ->orderBy('changed_at')->orderBy('id')->get(['changed_at', 'type', 'to_status']);

        $cases = Henkaten::select(['id', '4M', 'date', 'status', 'is_done', 'updated_at', 'abnormality'])
            ->where('line_id', $line->id)->where('date', '<=', $until)
            ->where(fn ($q) => $q->where('is_done', '0')->orWhere('updated_at', '>=', $start)
                ->orWhere('date', '>=', $start)
                ->orWhere(fn ($pending) => $pending->awaitingLineApproval())
                ->orWhereHas('manPeriod', fn ($p) => $p->where('expected_end_at', '>', $start)))
            ->withExists(['troubleshoot as handled', 'approval as leader_signed' => fn ($a) => $a->leaderSigned()])
            ->with('reference')->latest('date')->get();
        $cases->where('4M', 'man')->load('manPeriod');

        // Apply all changes in a second together. Never invent a zero-length STOP.
        $changesAt = $events->groupBy(fn ($e) => $e->changed_at->timestamp)->all();
        $windows = [];
        foreach ($cases as $case) {
            $period = $case->{'4M'} === 'man' ? $case->manPeriod : null;
            $began = ($period?->starts_at ?? Carbon::parse($case->date))->timestamp;
            $awaitingLeader = $case->{'4M'} !== 'man' && $case->handled && !$case->leader_signed;
            $closed = $period ? ($period->ended_at ?? $period->expected_end_at)->timestamp
                : ($case->is_done === '1' && !$awaitingLeader ? $case->updated_at?->timestamp : null);
            $windows[] = [$case, $began, $closed];

            // An incident can start or receive approval without a corresponding
            // status event, e.g. when a shift reset incorrectly recorded RUNNING.
            if ($case->{'4M'} !== 'man') {
                foreach ([$began, $closed] as $boundary) {
                    if ($boundary !== null && $boundary > $start->timestamp && $boundary < $until->timestamp) {
                        $changesAt[$boundary] ??= [];
                    }
                }
            }
        }
        ksort($changesAt, SORT_NUMERIC);
        $segments = [];
        $from = $start->timestamp;
        foreach ($changesAt as $at => $changes) {
            $this->append($segments, $state, $from, $at, $windows);
            foreach ($changes as $change) {
                $state[$change->type] = $change->to_status;
            }
            $from = $at;
        }
        $this->append($segments, $state, $from, $until->timestamp, $windows);
        $relatedIds = array_flip(array_merge(...array_column($segments, 'ids')));

        return [
            'shift' => $shift->displayLabel(), 'start' => $start->timestamp, 'end' => $end->timestamp,
            'now' => $until->timestamp, 'active' => $now->lt($end), 'segments' => $segments,
            'cases' => $cases->filter(fn ($case) => isset($relatedIds[$case->id]))->mapWithKeys(fn ($case) => [$case->id => [
                'type' => ucfirst($case->{'4M'}), 'text' => $case->abnormality,
                'status' => $case->status,
                'number' => $case->case_number, 'url' => route('henkaten.show', $case),
            ]])->all(),
        ];
    }

    private function append(array &$segments, array $state, int $from, int $to, array $windows): void
    {
        if ($from >= $to) {
            return;
        }
        $known = array_filter($state);
        // Use the same non-MAN fallback as the line banner. Keep recorded
        // OFF and abnormal states, and never change the underlying event log.
        $open = [];
        foreach ($windows as [$case, $began, $closed]) {
            $type = $case->{'4M'};
            if ($type === 'man' || ($known[$type] ?? 'running') !== 'running'
                || $began > $from || ($closed !== null && $closed <= $from)
                || !in_array($case->status, ['stop', 'henkaten'], true)) {
                continue;
            }
            $open[$type][] = $case->status;
        }
        foreach ($open as $type => $statuses) {
            $known[$type] = LineStatusService::resolve($statuses);
        }
        $status = $known ? LineStatusHistory::worst($known) : 'unknown';
        $i = array_key_last($segments);
        if ($i === null || $segments[$i]['status'] !== $status) {
            $i = count($segments);
            $segments[] = ['status' => $status, 'from' => $from, 'to' => $to, 'types' => [], 'ids' => []];
        }
        $segment = &$segments[$i];
        $segment['to'] = $to;
        if (!in_array($status, ['stop', 'henkaten'], true)) {
            return;
        }
        $types = array_keys($known, $status, true);
        $segment['types'] = array_values(array_unique(array_merge($segment['types'], $types)));
        // Status events have no case ID. Show related cases by 4M and overlap,
        // including a completed STOP retained as Henkaten until shift change.
        foreach ($windows as [$case, $began, $closed]) {
            if (!in_array($case->{'4M'}, $types, true)) {
                continue;
            }
            if ($began >= $to || ($closed !== null && $closed < $from)) {
                continue;
            }
            $retained = ($case->{'4M'} !== 'man' || !$case->manPeriod)
                && ($state[$case->{'4M'}] ?? null) === 'henkaten'
                && $case->status === 'stop' && $closed === $from;
            if (($retained || ($case->status === $status && ($closed === null || $closed > $from)))
                && !in_array($case->id, $segment['ids'], true)) {
                $segment['ids'][] = $case->id;
            }
        }
    }
}
