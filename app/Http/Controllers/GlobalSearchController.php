<?php

namespace App\Http\Controllers;

use App\Models\Employee;
use App\Models\HenkatenReference;
use App\Models\Line;
use App\Models\Machine;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class GlobalSearchController extends Controller
{
    public function __invoke(Request $request, string $originId): JsonResponse
    {
        $user = $request->user();
        abort_unless(!$user->isTrial() && in_array($originId, $user->activeOriginIds(), true), 403);
        $term = $request->validate(['q' => 'required|string|min:2|max:80'])['q'];
        $like = '%'.strtr($term, ['!' => '!!', '%' => '!%', '_' => '!_']).'%';

        $lines = Line::active()->where('origin_id', $originId)
            ->whereRaw("name LIKE ? ESCAPE '!'", [$like])
            ->orderByRaw('case when name = ? then 0 else 1 end', [$term])->orderBy('name')
            ->limit(5)->get(['id', 'name'])
            ->map(fn ($line) => ['label' => $line->name, 'url' => route('dashboard.line', [$line, $originId])]);

        $employees = Employee::active()->where('origin_id', $originId)
            ->whereRaw("(name LIKE ? ESCAPE '!' OR npk LIKE ? ESCAPE '!')", [$like, $like])
            ->orderByRaw('case when npk = ? or name = ? then 0 else 1 end', [$term, $term])->orderBy('name')
            ->limit(5)->get(['id', 'npk', 'name'])
            ->map(fn ($employee) => ['label' => $employee->name, 'hint' => $employee->npk,
                'url' => route('detailEmployee', $employee->id)]);

        $machines = Machine::where('origin_id', $originId)->where('is_active', true)
            ->whereRaw("(code LIKE ? ESCAPE '!' OR name LIKE ? ESCAPE '!')", [$like, $like])
            ->orderByRaw('case when code = ? then 0 else 1 end', [$term])->orderBy('code')
            ->limit(5)->get(['id', 'name', 'code'])
            ->map(fn ($machine) => ['label' => $machine->code, 'hint' => $machine->name,
                'url' => route('machines.history', $machine)]);

        $cases = HenkatenReference::join('henkatens as h', 'h.id', '=', 'henkaten_references.henkaten_id')
            ->join('lines as l', 'l.id', '=', 'h.line_id')->where('l.origin_id', $originId)
            ->whereRaw("case_number LIKE ? ESCAPE '!'", [$like])
            ->orderByDesc('case_number')->limit(5)
            ->get(['henkaten_id', 'case_number', 'l.name as line', 'h.abnormality'])
            ->map(fn ($case) => ['label' => $case->case_number, 'hint' => $case->line.' · '.$case->abnormality,
                'url' => route('henkaten.show', $case->henkaten_id)]);

        return response()->json(['Line' => $lines, 'Karyawan' => $employees, 'Mesin' => $machines, 'Kasus' => $cases])
            ->header('Cache-Control', 'private, no-store');
    }
}
