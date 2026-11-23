<?php

namespace App\Http\Controllers;

use App\Models\Line;
use App\Models\Origin;
use App\Models\Shift;
use App\Services\AttendanceHistory;
use Carbon\Carbon;
use Illuminate\Http\Request;

class AttendanceHistoryController extends Controller
{
    public function index(Request $request, AttendanceHistory $history, $originId = null)
    {
        $originId = $request->user()->originAktif($originId);
        abort_unless($originId, 403);
        $filters = $history->filters($request->query());
        $date = Carbon::parse($filters['date'])->startOfDay();

        return view('pages.website.attendanceHistory', array_merge([
            'origin' => Origin::findOrFail($originId), 'originId' => $originId,
            'attendanceDate' => $date, 'attendanceFilters' => $filters,
            'lines' => Line::where('origin_id', $originId)->orderBy('name')->get(['id', 'name']),
            'shifts' => Shift::orderBy('time_start')->get(),
        ], $history->page($history->forOrigin($originId, $date), $filters, route('attendance.history', $originId))));
    }
}
