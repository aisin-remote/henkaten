<?php

namespace App\Http\Middleware;

use App\Models\Line;
use App\Models\Origin;
use Closure;
use Illuminate\Http\Request;

class EnsureOriginActive
{
    public function handle(Request $request, Closure $next)
    {
        if ($request->routeIs('origins.*', 'portal', 'logout.auth', 'dashboard.stream')) {
            return $next($request);
        }

        $inactive = Origin::inactiveIds();
        if ($inactive === []) {
            return $next($request);
        }

        $originIds = array_filter([
            $request->route('originId'), $request->route('origin'),
            $request->input('origin'), $request->input('origin_id'),
        ], 'is_string');

        $routeLine = $request->route('lineId');
        if ($request->routeIs('lines.update', 'lines.destroy')) {
            $routeLine = $request->route('id');
        }
        if ($routeLine instanceof Line) {
            $originIds[] = $routeLine->origin_id;
        }

        $lineIds = array_filter([$routeLine, $request->input('line'), $request->input('line_id')], 'is_string');
        if (array_intersect($originIds, $inactive) || ($lineIds && Line::whereIn('id', $lineIds)
            ->whereIn('origin_id', $inactive)->exists())) {
            abort(403, 'Origin ini sedang nonaktif.');
        }

        $user = $request->user();
        if ($user->daftarOrigin() !== [] && $user->activeOriginIds() === [] && ! $request->routeIs('dashboard.index')) {
            abort_unless($request->isMethod('GET') && ! $request->expectsJson(), 403, 'Tidak ada origin aktif untuk akun ini.');

            return redirect()->route('portal');
        }

        return $next($request);
    }
}
