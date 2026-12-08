<?php

namespace App\Http\Controllers;

use App\Models\Shift;
use App\Services\WeeklyPlanningRotation;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class PlanningRotationController extends Controller
{
    public function index(Request $request, WeeklyPlanningRotation $rotation): View
    {
        abort_unless($request->user()->canManageOrigins(), 403);

        $shifts = Shift::orderBy('name')->get();

        return view('pages.website.planning-rotation', [
            'pageTitle' => 'Rotasi Planning',
            'shifts' => $shifts,
            'targets' => $rotation->targets($shifts),
        ]);
    }

    public function update(Request $request, WeeklyPlanningRotation $rotation): RedirectResponse
    {
        abort_unless($request->user()->canManageOrigins(), 403);

        $shiftIds = Shift::pluck('id')->all();
        $validated = $request->validate([
            'targets' => [Rule::prohibitedIf($shiftIds === []), 'required', 'array:'.implode(',', $shiftIds)],
            'targets.*' => ['nullable', 'string', Rule::in($shiftIds)],
        ], [
            'targets.required' => 'Pilih aturan untuk setidaknya satu shift.',
            'targets.prohibited' => 'Belum ada shift yang bisa diatur.',
            'targets.array' => 'Daftar memuat shift asal yang tidak tersedia.',
            'targets.*.string' => 'Pilih satu shift tujuan.',
            'targets.*.in' => 'Pilih shift tujuan yang tersedia.',
        ]);

        $rotation->saveTargets($validated['targets']);

        return redirect()->route('planning-rotation.index')->with('success', 'Aturan rotasi planning berhasil disimpan.');
    }
}
