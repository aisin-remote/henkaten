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

        $segments = [];
        $from = $start->timestamp;
        // Apply all changes in a second together. Never invent a zero-length STOP.
        foreach ($events->groupBy(fn ($e) => $e->changed_at->timestamp) as $at => $changes) {
            $this->append($segments, $state, $from, $at, $cases);
            foreach ($changes as $change) {
                $state[$change->type] = $change->to_status;
            }
            $from = $at;
        }
        $this->append($segments, $state, $from, $until->timestamp, $cases);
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

    private function append(array &$segments, array $state, int $from, int $to, iterable $cases): void
    {
        if ($from >= $to) {
            return;
        }
        $known = array_filter($state);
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
        foreach ($cases as $case) {
            if (!in_array($case->{'4M'}, $types, true)) {
                continue;
            }
            $period = $case->{'4M'} === 'man' ? $case->manPeriod : null;
            $began = $period?->starts_at ?? Carbon::parse($case->date);
            $awaitingLeader = $case->{'4M'} !== 'man' && $case->handled && !$case->leader_signed;
            $closed = $period ? ($period->ended_at ?? $period->expected_end_at)
                : ($case->is_done === '1' && !$awaitingLeader ? $case->updated_at : null);
            if ($began->timestamp >= $to || ($closed && $closed->timestamp < $from)) {
                continue;
            }
            $retained = !$period && $status === 'henkaten' && $case->status === 'stop'
                && $closed && $closed->timestamp === $from;
            if (($retained || ($case->status === $status && (!$closed || $closed->timestamp > $from)))
                && !in_array($case->id, $segment['ids'], true)) {
                $segment['ids'][] = $case->id;
            }
        }
    }
}
