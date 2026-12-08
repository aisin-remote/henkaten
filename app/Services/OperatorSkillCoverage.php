<?php

namespace App\Services;

use App\Models\Employee;
use App\Models\Line;
use App\Models\Skill;
use Illuminate\Support\Collection;

class OperatorSkillCoverage
{
    public static function build(Collection $lines, Collection $minimumSkills, Collection $employees, array $selection): array
    {
        $byLine = $minimumSkills->groupBy('line_id');
        $operators = $employees->filter(fn (Employee $employee) =>
            in_array($employee->role, ['Operator', 'JP'], true) && strtolower((string) $employee->status) === 'active'
        )->sortBy('name', SORT_NATURAL | SORT_FLAG_CASE)->map(fn (Employee $employee) => [
            'employee' => $employee,
            'levels' => $employee->qualificationLevels()->all(),
        ])->groupBy('employee.origin_id');
        $rows = [];
        $detail = null;

        foreach ($lines->sortBy('name', SORT_NATURAL | SORT_FLAG_CASE) as $line) {
            $byPosition = $byLine->get($line->id, collect())->groupBy('pos');
            $positions = $line->position->pluck('pos')->map(fn ($pos) => (string) $pos)
                ->uniqueStrict()->sort(SORT_NATURAL | SORT_FLAG_CASE);
            $lineOperators = $operators->get($line->origin_id, collect());

            foreach ($positions as $pos) {
                $selected = $line->id === ($selection['line'] ?? null) && $pos === ($selection['pos'] ?? null);
                $row = self::position($line, $pos, $byPosition->get($pos, collect()), $lineOperators, $selected);
                if ($selected) {
                    $detail = $row;
                    unset($row['required'], $row['qualified'], $row['training']);
                }
                $rows[] = $row;
            }
        }

        return ['rows' => $rows, 'detail' => $detail];
    }

    private static function position(Line $line, string $pos, Collection $requirements, Collection $operators, bool $selected): array
    {
        $row = ['line' => $line, 'pos' => $pos, 'count' => null, 'state' => 'unconfigured'];
        if ($requirements->isEmpty()) {
            return $row;
        }
        if ($requirements->contains(fn ($requirement) => $requirement->skill?->origin_id !== $line->origin_id)) {
            return array_replace($row, ['state' => 'invalid']);
        }

        $required = $requirements->pluck('skill')->groupBy(fn (Skill $skill) => $skill->qualificationKey())
            ->map(fn (Collection $levels) => $levels->sortByDesc('level', SORT_NUMERIC)->first())
            ->sortBy('name', SORT_NATURAL | SORT_FLAG_CASE);
        $count = 0;
        $qualified = [];
        $training = [];

        foreach ($operators as ['employee' => $employee, 'levels' => $levels]) {
            $gaps = [];
            $distance = 0;
            foreach ($required as $key => $skill) {
                $actual = $levels[$key] ?? null;
                $minimum = (int) $skill->level;
                if ($actual !== null && $actual >= $minimum) {
                    continue;
                }
                if (! $selected) {
                    continue 2;
                }

                $gaps[] = ['name' => $skill->name, 'actual' => $actual, 'minimum' => $minimum];
                $distance += max(1, $minimum - ($actual ?? 0));
            }

            if ($gaps === []) {
                $count++;
                if ($selected) {
                    $qualified[] = $employee;
                }
            } else {
                $training[] = ['employee' => $employee, 'gaps' => $gaps, 'distance' => $distance];
            }
        }

        $row['count'] = $count;
        $row['state'] = match ($count) {
            0 => 'none',
            1 => 'single',
            default => 'covered',
        };

        if ($selected) {
            $row['required'] = $required->values();
            $row['qualified'] = $qualified;
            $row['training'] = collect($training)->sortBy([
                fn ($a, $b) => count($a['gaps']) <=> count($b['gaps']),
                ['distance', 'asc'],
                fn ($a, $b) => strnatcasecmp($a['employee']->name, $b['employee']->name),
            ])->take(5)->values();
        }

        return $row;
    }
}
