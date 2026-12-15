<?php

namespace App\Http\Middleware;

use App\Models\Line;
use App\Models\Origin;
use Closure;
use Illuminate\Http\Request;

/**
 * Penjaga origin untuk semua halaman yang sudah login. Dua hal, berurutan:
 *
 * 1. KEPEMILIKAN LINE -- line yang menjadi SASARAN request harus berada di
 *    origin milik akun ini. Tanpa ini dashboardLine() memakai Line hasil route
 *    binding tanpa pernah bertanya line itu milik siapa, dan updateLineStatus()
 *    ikut menulisnya: akun DC bisa mematikan status mesin line ELECTRIC lewat
 *    GET biasa. Jawabannya 404, bukan 403 -- line di luar hak diperlakukan
 *    seperti tidak ada, sama dengan LineReplayController dan master data.
 * 2. KEAKTIFAN -- origin yang sedang dinonaktifkan tidak boleh dibuka siapa pun.
 *
 * Dua hal yang SENGAJA tidak dilakukan di sini, karena aplikasi ini sudah
 * punya caranya sendiri dan perilakunya dikunci tes:
 * - Origin id asing di URL tidak ditolak. Halaman per-origin dirancang jatuh
 *   kembali ke origin milik user dan tetap membalas 200; bookmark atau
 *   localStorage basi tidak boleh berubah jadi dinding error. Yang menjamin
 *   datanya tidak bocor adalah penyelesai origin di controller
 *   (DashboardController::dashboardOrigin, User::originTerpilih).
 * - line/line_id di dalam query atau body tidak ditolak. Itu parameter saring
 *   dan muatan form; controller-nya sudah menyaring per origin atau
 *   mengembalikan galat validasi, dan 404 dari sini akan menutupi keduanya.
 *
 * Namanya dulu EnsureOriginActive, waktu tugasnya baru nomor 2. Diganti supaya
 * `withoutMiddleware(...)` pada sebuah route terbaca sebagai "route ini
 * melepas pemeriksaan akses", bukan sekadar melepas pemeriksaan aktif/nonaktif.
 */
class EnsureOriginAccess
{
    public function handle(Request $request, Closure $next)
    {
        if ($request->routeIs('origins.*', 'portal', 'logout.auth', 'dashboard.stream')) {
            return $next($request);
        }

        $user = $request->user();
        if (! $user) {
            return $next($request);
        }

        // Akun tanpa origin sama sekali (mis. admin sistem) tidak dibatasi --
        // perilaku yang sama dipakai pemeriksaan keaktifan di bawah.
        $milik = array_map('strval', $user->daftarOrigin());
        if ($milik !== [] && ! $this->bolehAtasLine($request, $milik)) {
            abort(404);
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

        if ($milik !== [] && $user->activeOriginIds() === [] && ! $request->routeIs('dashboard.index')) {
            abort_unless($request->isMethod('GET') && ! $request->expectsJson(), 403, 'Tidak ada origin aktif untuk akun ini.');

            return redirect()->route('portal');
        }

        return $next($request);
    }

    /**
     * Line yang jadi sasaran request ini -- bukan yang disebut sambil lalu
     * sebagai saringan -- berada di salah satu origin milik user?
     *
     * @param  list<string>  $milik
     */
    private function bolehAtasLine(Request $request, array $milik): bool
    {
        $dituju = $request->routeIs('lines.update', 'lines.destroy')
            ? $request->route('id')
            : $request->route('lineId');

        if ($dituju instanceof Line) {
            return in_array((string) $dituju->origin_id, $milik, true);
        }

        if (! is_string($dituju) || $dituju === '') {
            return true;
        }

        // Line yang tidak ada dibiarkan lewat: 404-nya urusan controller.
        $origin = Line::whereKey($dituju)->value('origin_id');

        return $origin === null || in_array((string) $origin, $milik, true);
    }
}
