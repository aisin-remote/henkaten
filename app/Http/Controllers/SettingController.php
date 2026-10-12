<?php

namespace App\Http\Controllers;

use App\Models\Origin;
use App\Models\SystemSetting;
use Illuminate\Http\Request;

class SettingController extends Controller
{
    public function index($originId = null)
    {
        $origin = $this->resolveOrigin($originId);

        return view('pages.website.settings', [
            'origin' => $origin,
            'showUnscannedEmployeesOnMap' => SystemSetting::boolean(
                $origin->id,
                SystemSetting::SHOW_UNSCANNED_EMPLOYEES_ON_MAP,
                $origin->id === env('ORIGIN_BODY')
            ),
        ]);
    }

    public function update(Request $request, $originId)
    {
        $origin = $this->resolveOrigin($originId);
        $validated = $request->validate([
            'show_unscanned_employees_on_map' => ['required', 'boolean'],
        ]);

        SystemSetting::updateOrCreate(
            [
                'origin_id' => $origin->id,
                'key' => SystemSetting::SHOW_UNSCANNED_EMPLOYEES_ON_MAP,
            ],
            ['value' => (string) (int) $validated['show_unscanned_employees_on_map']]
        );

        return redirect()
            ->route('settings.index', $origin->id)
            ->with('success', 'Pengaturan berhasil disimpan.');
    }

    private function resolveOrigin($originId): Origin
    {
        $rawOrigin = auth()->user()->getRawOriginal('origin_id');
        $decodedOrigins = json_decode($rawOrigin, true);
        $allowedOrigins = is_array($decodedOrigins) ? $decodedOrigins : [$rawOrigin];

        if ($originId !== null) {
            abort_unless(in_array($originId, $allowedOrigins, true), 403);
            $selectedOrigin = $originId;
        } else {
            $selectedOrigin = auth()->user()->origin_id;
            if (!is_string($selectedOrigin) || !in_array($selectedOrigin, $allowedOrigins, true)) {
                $selectedOrigin = $allowedOrigins[0] ?? null;
            }
        }

        abort_unless($selectedOrigin, 403);

        return Origin::findOrFail($selectedOrigin);
    }
}
