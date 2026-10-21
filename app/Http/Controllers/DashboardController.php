<?php

namespace App\Http\Controllers;

use App\Models\Approval;
use App\Models\Attendance;
use App\Models\Employee;
use App\Models\EmployeeActive;
use App\Models\Henkaten;
use App\Models\HenkatenManagement;
use App\Models\Line;
use App\Models\MhActive;
use App\Models\Origin;
use App\Models\PicActive;
use App\Models\Pivot;
use App\Models\Shift;
use App\Models\SystemSetting;
use App\Models\Theme;
use App\Models\Troubleshoot;
use App\Models\Yell;
use App\Services\DashboardNotifier;
use App\Services\LineStatusService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use PhpMqtt\Client\ConnectionSettings;
use PhpMqtt\Client\MqttClient;

class DashboardController extends Controller
{
    public function __construct(
        private DashboardNotifier $dashboardNotifier,
        private LineStatusService $lineStatuses
    ) {
    }

    public function mqttConnect($topic, $message)
    {
        $server = '172.18.3.70';
        $port = 1883;
        $clientId = '1234';
        // $username = 'fabian';
        // $password = '1234';
        $clean_session = false;
        $mqtt_version = MqttClient::MQTT_3_1_1;

        $connectionSettings = (new ConnectionSettings())
            // ->setUsername($username)
            // ->setPassword($password)
            ->setKeepAliveInterval(600)
            ->setConnectTimeout(10)
            ->setLastWillTopic('test')
            ->setLastWillMessage('client disconnect')
            ->setLastWillQualityOfService(1);

        $mqtt = new MqttClient($server, $port, $clientId, $mqtt_version);

        try {
            $mqtt->connect($connectionSettings, $clean_session);

            $mqtt->publish(
                // topic
                $topic,
                // payload
                json_encode($message),
                // qos
                0,
                // retain
                false
            );
            sleep(1);
        } catch (\Exception $e) {
            // Handle the exception appropriately
            echo 'Exception: '.$e->getMessage()."\n";
        } finally {
            $mqtt->disconnect();
        }
    }

    public function pushData($is_updated)
    {
        $this->dashboardNotifier->afterCommit((bool) $is_updated);
    }

    public function portal()
    {
        $originIds = auth()->user()->daftarOrigin();

        if (count($originIds) === 1) {
            return redirect()->route('dashboard.index', ['originId' => $originIds[0]]);
        }

        $origins = Origin::select('id', 'name')
            ->with(['line' => fn ($query) => $query->select(
                'id',
                'origin_id',
                'status_man',
                'status_method',
                'status_machine',
                'status_material'
            )])
            ->whereIn('id', $originIds)
            ->get();

        return view('pages.website.portal', [
            'origins' => $origins,
        ]);
    }

    public function index($originId = null)
    {
        [$empOrigin, $origins] = $this->dashboardOrigin($originId);

        if ($origins == null) {
            return $this->portal();
        }

        // Master yel-yel cukup diset sekali berdasarkan angka tanggal.
        // Contoh: jadwal tanggal 12 berlaku lagi pada tanggal 12 setiap bulan.
        $yell = Yell::forCalendarDate(Carbon::today())
            ->latest('updated_at')
            ->first();

        // get current pivot
        $currentDate = Carbon::now()->toDateString();
        // Briefing adalah konfigurasi efektif, bukan isian harian. Setiap jabatan
        // memakai pilihan terakhirnya sampai user mengganti pilihan tersebut.
        $pivot = (object) [
            'supervisor' => Pivot::briefingPerson($empOrigin, 'supervisor', $currentDate),
            'firstPic' => Pivot::briefingPerson($empOrigin, 'firstPic', $currentDate),
            'secondPic' => Pivot::briefingPerson($empOrigin, 'secondPic', $currentDate),
        ];

        return view('pages.website.dashboard', array_merge($this->dashboardStatusData($empOrigin, $origins), [
            'pivot' => $pivot,
            'yell' => $yell,
            'employees' => Employee::select('id', 'name')
                ->where('origin_id', $empOrigin)
                ->whereIn('role', ['Leader', 'JP'])
                ->get(),
            'supervisors' => Employee::select('id', 'name')
                ->where('origin_id', $empOrigin)
                ->where('role', 'SPV')
                ->get(),
            'bahanMeeting' => Henkaten::bahanMeeting($empOrigin),
            'lineGroups' => $origins->name,
            'dashboardVersion' => $this->dashboardNotifier->version(),
        ]));
    }

    public function live($originId = null)
    {
        [$empOrigin, $origin] = $this->dashboardOrigin($originId);

        abort_if($origin === null, 404);

        return view('pages.website.partials.dashboard-live', $this->dashboardStatusData($empOrigin, $origin));
    }

    public function stream(Request $request)
    {
        $lastVersion = $request->header('Last-Event-ID')
            ?: $request->query('last', $this->dashboardNotifier->version());

        return response()->stream(function () use ($lastVersion) {
            $currentVersion = $this->dashboardNotifier->version();

            echo "retry: 2000\n\n";
            if ($currentVersion !== $lastVersion) {
                echo "id: {$currentVersion}\n";
                echo "event: DashboardUpdated\n";
                echo 'data: '.json_encode(['version' => $currentVersion])."\n\n";
            } else {
                echo ": unchanged\n\n";
            }

            // shortcut: koneksi singkat tidak menahan worker PHP; pakai event server khusus jika layar dashboard sudah sangat banyak.
            @ob_flush();
            flush();
        }, 200, [
            'Content-Type' => 'text/event-stream',
            'Cache-Control' => 'no-cache, no-store',
            'Connection' => 'keep-alive',
            'X-Accel-Buffering' => 'no',
        ]);
    }

    private function dashboardOrigin($originId): array
    {
        $user = auth()->user();
        $originIds = array_map('strval', $user->daftarOrigin());
        $requestedOrigin = $originId === null ? null : (string) $originId;

        if (count($originIds) === 1) {
            $empOrigin = $originIds[0];
        } elseif ($requestedOrigin && in_array($requestedOrigin, $originIds, true)) {
            $empOrigin = $requestedOrigin;
        } else {
            $cookieOrigin = (string) request()->cookie('origin', '');
            $empOrigin = in_array($cookieOrigin, $originIds, true) ? $cookieOrigin : null;
        }

        return [$empOrigin, $empOrigin ? Origin::where('id', $empOrigin)->first() : null];
    }

    private function dashboardStatusData($empOrigin, Origin $origin): array
    {
        $now = Carbon::now();
        $currentShifts = Shift::activeAt($now)->pluck('name')->all();
        $employeeAtCurrentShift = function ($query) use ($now, $currentShifts, $empOrigin) {
            return $query->plannedAt($now)
                ->whereHas('shift', fn ($shift) => $shift->whereIn('name', $currentShifts))
                ->whereHas('employee', fn ($employee) => $employee->where('origin_id', $empOrigin));
        };

        $activeEmployees = $employeeAtCurrentShift(EmployeeActive::with(['shift', 'employee', 'pos', 'line']))->get();
        $activePics = $employeeAtCurrentShift(PicActive::with(['shift', 'employee', 'line']))->get();
        $activeMhs = $employeeAtCurrentShift(MhActive::with(['shift', 'employee', 'line']))->get();

        $active4mProblems = Henkaten::select(
            'id',
            'line_id',
            'shift_id',
            '4M',
            'status',
            'abnormality',
            'date',
            'created_at'
        )
            ->with(['shift', 'line.origin'])
            ->where('is_done', '0')
            ->whereHas('line', fn ($line) => $line->where('origin_id', $empOrigin))
            ->latest()
            ->get();

        $productionShift = Shift::currentProductionAt($now);
        $shiftStart = $productionShift
            ? Carbon::parse(explode(':', $productionShift->occurrenceKey($now))[0].' '.$productionShift->time_start)
            : $now->copy()->startOfDay();

        $latestIncidents = Henkaten::with('line:id,name')
            ->whereHas('line', fn ($line) => $line->where('origin_id', $empOrigin))
            ->where('date', '<=', $now)
            ->where(function ($query) use ($shiftStart, $now) {
                $query->where('is_done', '0')
                    ->orWhere(function ($done) use ($shiftStart, $now) {
                        // Approval LDR mengubah is_done dan updated_at Henkaten.
                        // Kasus lama yang baru selesai juga bertahan sampai akhir shift ini.
                        $done->where('is_done', '1')
                            ->where(function ($recent) use ($shiftStart, $now) {
                                $recent->whereBetween('date', [$shiftStart, $now])
                                    ->orWhereBetween('updated_at', [$shiftStart, $now]);
                            });
                    });
            })
            ->orderByDesc('date')
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->take(2)
            ->get();

        return [
            'origin' => $origin,
            'activeEmployees' => $activeEmployees,
            'activePics' => $activePics,
            'activeMhs' => $activeMhs,
            'lines' => Line::with('position')->where('origin_id', $empOrigin)->get(),
            'histories' => $latestIncidents,
            'active4mProblems' => $active4mProblems,
        ];
    }

    public function indexLine($originId = null)
    {
        // get origin id
        if (json_decode(auth()->user()->origin_id)) {
            if (count(json_decode(auth()->user()->origin_id)) == 1) {
                $empOrigin = json_decode(auth()->user()->origin_id)[0]; // Get the first origin ID from the JSON field
                $origins = Origin::where('id', $empOrigin)->first();
            } else {
                $empOrigin = $originId ? $originId : auth()->user()->origin_id;
                $origins = Origin::where('id', $empOrigin)->first();
            }
        } else {
            $empOrigin = $originId ? $originId : auth()->user()->origin_id;
            $origins = Origin::where('id', $empOrigin)->first();
        }

        $now = Carbon::now();
        $activeShiftIds = Shift::activeAt($now)->pluck('id');

        $lines = Line::select([
            'id',
            'origin_id',
            'name',
            'total_emp',
            'status_man',
            'status_method',
            'status_machine',
            'status_material',
            'updated_at',
        ])
            ->where('origin_id', $empOrigin)
            ->withCount('position')
            ->with(['employeeActive' => function ($query) use ($now, $activeShiftIds) {
                $query->select('id', 'line_id', 'employee_id', 'pos_id', 'shift_id', 'created_at')
                    ->plannedAt($now)
                    ->whereIn('shift_id', $activeShiftIds)
                    ->latest('created_at')
                    ->with(['employee:id,name', 'shift:id,name']);
            }])
            ->get();

        $activeProblems = Henkaten::select([
            'id',
            'line_id',
            '4M',
            'status',
            'category',
            'abnormality',
            'date',
        ])
            ->whereIn('line_id', $lines->pluck('id'))
            ->where('is_done', '0')
            ->latest('date')
            ->get()
            ->groupBy('line_id')
            ->map(fn ($problems) => $problems
                ->sortByDesc(fn ($problem) => ['stop' => 2, 'henkaten' => 1][$problem->status] ?? 0)
                ->first());

        return view('pages.website.lineDashboard', [
            'origin' => $origins,
            'lines' => $lines,
            'activeProblems' => $activeProblems,
            'currentShift' => Shift::currentProductionAt($now),
            'lineGroups' => $origins?->name,
        ]);
    }

    public function dashboardLine(Line $lineId, $originId = null)
    {
        // get origin id
        if (json_decode(auth()->user()->origin_id)) {
            if (count(json_decode(auth()->user()->origin_id)) == 1) {
                $empOrigin = json_decode(auth()->user()->origin_id)[0]; // Get the first origin ID from the JSON field
                $origins = Origin::where('id', $empOrigin)->first();
            } else {
                $empOrigin = $originId ? $originId : auth()->user()->origin_id;
                $origins = Origin::where('id', $empOrigin)->first();
            }
        } else {
            $empOrigin = $originId ? $originId : auth()->user()->origin_id;
            $origins = Origin::where('id', $empOrigin)->first();
        }

        // get user role
        $role = auth()->user()->role;

        $now = Carbon::now();
        $currentDate = $now->toDateString();
        // get all history
        $histories = Approval::with(['henkaten.troubleshoot.employee', 'henkaten.henkatenManagement'])
                        ->where(function ($query) {
                            $query->whereNull('ldr')
                                ->orWhereNull('spv')
                                ->orWhereNull('mgr');
                        })
                        ->whereHas('henkaten', function ($query) use ($lineId, $currentDate) {
                            $query->where(function ($q) use ($lineId, $currentDate) {
                                $q->where('line_id', $lineId->id)
                                ->where('is_done', '0')
                                ->orWhere(function ($q2) use ($lineId, $currentDate) {
                                    $q2->where('line_id', $lineId->id)
                                        ->whereDate('date', $currentDate);
                                    // ->whereMonth('date', now()->month) // Current month
                                    // ->whereYear('date', now()->year); // Current year
                                });
                            });
                        })
                        ->latest()
                        ->get();

        $currentShifts = Shift::activeAt($now)->pluck('name')->all();

        // get active employee
        $activeEmployees = EmployeeActive::with(['shift', 'employee', 'pos'])
            ->plannedAt($now)
            ->where('line_id', $lineId->id)
            ->whereHas('shift', function ($query) use ($currentShifts) {
                $query->whereIn('name', $currentShifts);
            })
            ->whereHas('employee', function ($query) use ($empOrigin) {
                $query->where('origin_id', $empOrigin);
            })
            ->get();

        // get active pic
        $activePic = PicActive::with(['shift', 'employee'])
            ->plannedAt($now)
            ->where('line_id', $lineId->id)
            ->whereHas('shift', function ($query) use ($currentShifts) {
                $query->whereIn('name', $currentShifts);
            })
            ->first();

        // get active mh
        $activeMh = MhActive::with(['shift', 'employee'])
            ->plannedAt($now)
            ->where('line_id', $lineId->id)
            ->whereHas('shift', function ($query) use ($currentShifts) {
                $query->whereIn('name', $currentShifts);
            })
            ->first();

        // get man henkaten
        $manHenkaten = Troubleshoot::with(['henkaten.shift', 'manAfter', 'manBefore', 'picAfter', 'picBefore'])
            ->whereHas('henkaten', function ($query) use ($lineId, $currentDate, $currentShifts) {
                $query
                    ->where('date', 'LIKE', $currentDate.'%')
                    ->where('line_id', $lineId->id)
                    ->whereHas('shift', function ($subQuery) use ($currentShifts) {
                        $subQuery->whereIn('name', $currentShifts);
                    });
            })
            ->get();

        $attendance = Attendance::whereDate('created_at', $currentDate)
            ->whereIn('employee_active_id', $activeEmployees->pluck('id'))
            ->get();

        $showUnscannedEmployeesOnMap = SystemSetting::boolean(
            $empOrigin,
            SystemSetting::SHOW_UNSCANNED_EMPLOYEES_ON_MAP,
            $empOrigin === env('ORIGIN_BODY')
        );

        $line = $lineId;

        // dua kolom saja: dipakai untuk tombol tetangga dan kotak lompat line
        $daftarLine = Line::where('origin_id', $empOrigin)
            ->get(['id', 'name'])
            ->sort(fn ($a, $b) => strnatcasecmp($a->name, $b->name))
            ->values();

        [$lineSebelum, $lineSesudah] = Line::tetangga($daftarLine, $line->id);

        return view('pages.website.line', [
            'origin' => $origins,
            'attendance' => $attendance,
            'showUnscannedEmployeesOnMap' => $showUnscannedEmployeesOnMap,
            'line' => $line,
            'lineMap' => $line,
            'employees' => Employee::where('origin_id', $empOrigin)->get(),
            // 'employees' => Employee::doesntHave('employeeActive')
            //     ->where('origin_id', $empOrigin)
            //     ->get(),
            'activeEmployees' => $activeEmployees,
            'activePic' => $activePic,
            'activeMh' => $activeMh,
            'histories' => $histories,
            'manHenkaten' => $manHenkaten,
            'henkatenManagements' => HenkatenManagement::where('origin_id', $empOrigin)->get(),
            'daftarLine' => $daftarLine,
            'lineSebelum' => $lineSebelum,
            'lineSesudah' => $lineSesudah,
            'abnormalityBerulang' => Henkaten::berulangDiLine($line->id),
            'saranIsian' => Troubleshoot::saranIsian($line->id),
        ]);
    }

    public function report(Request $request, $originId = null)
    {
        $empOrigin = auth()->user()->originAktif($originId);
        abort_unless($empOrigin, 403);

        $origin = Origin::findOrFail($empOrigin);
        try {
            $month = Carbon::createFromFormat('!Y-m', $request->query('month', Carbon::now()->format('Y-m')));
        } catch (\Throwable) {
            $month = Carbon::now();
        }
        $start = $month->copy()->startOfMonth();
        $end = $month->copy()->endOfMonth();
        $baseRecords = Henkaten::query()
            ->whereHas('line', fn ($query) => $query->where('origin_id', $empOrigin))
            ->whereBetween('date', [$start, $end]);

        $totalRecords = (clone $baseRecords)->count();
        $affectedLines = (clone $baseRecords)->distinct()->count('line_id');
        $dailyCounts = (clone $baseRecords)
            ->selectRaw('DATE(date) as day, COUNT(*) as total')
            ->groupByRaw('DATE(date)')
            ->pluck('total', 'day');

        $pareto4M = (clone $baseRecords)
            ->selectRaw('`4M` as label, COUNT(*) as total')
            ->groupBy('4M')
            ->orderByDesc('total')
            ->get();

        $paretoLines = (clone $baseRecords)
            ->join('lines', 'henkatens.line_id', '=', 'lines.id')
            ->select('lines.id as line_id', 'lines.name as label')
            ->selectRaw('COUNT(*) as total')
            ->groupBy('lines.id', 'lines.name')
            ->orderByDesc('total')
            ->orderBy('lines.name')
            ->limit(8)
            ->get();

        $paretoCategories = (clone $baseRecords)
            ->whereNotNull('category')
            ->select('category as label')
            ->selectRaw('COUNT(*) as total')
            ->groupBy('category')
            ->orderByDesc('total')
            ->limit(8)
            ->get();

        $repeatIssues = (clone $baseRecords)
            ->join('lines', 'henkatens.line_id', '=', 'lines.id')
            ->whereNotNull('henkatens.abnormality')
            ->where('henkatens.abnormality', '<>', '')
            ->select('lines.id as line_id', 'lines.name as line_name', 'henkatens.4M as type')
            ->selectRaw('LOWER(TRIM(henkatens.abnormality)) as issue_key')
            ->selectRaw('MAX(henkatens.abnormality) as abnormality, COUNT(*) as total')
            ->groupBy('lines.id', 'lines.name', 'henkatens.4M')
            ->groupByRaw('LOWER(TRIM(henkatens.abnormality))')
            ->havingRaw('COUNT(*) >= 2')
            ->orderByDesc('total')
            ->orderBy('lines.name')
            ->limit(10)
            ->get();

        $resolvedRecords = (clone $baseRecords)
            ->whereHas('approval', fn ($query) => $query->lengkap())
            ->with('approval:id,henkaten_id,updated_at')
            ->get(['id', 'date']);
        $resolutionSeconds = $resolvedRecords
            ->map(function ($record) {
                $openedAt = Carbon::parse($record->date);
                $closedAt = $record->approval?->updated_at;

                if (! $closedAt || $closedAt->lt($openedAt)) {
                    return null;
                }

                return $openedAt->diffInSeconds($closedAt);
            })
            ->filter(fn ($seconds) => $seconds !== null);
        $averageResolutionHours = $resolutionSeconds->isNotEmpty()
            ? round($resolutionSeconds->avg() / 3600, 1)
            : null;

        $records = (clone $baseRecords)
            ->with(['line:id,name', 'shift:id,name'])
            ->withExists([
                'troubleshoot as sudah_ditangani',
                'approval as approval_lengkap' => fn ($query) => $query->lengkap(),
            ])
            ->orderByDesc('date')
            ->limit(20)
            ->get();

        return view('pages.website.report', compact(
            'records',
            'origin',
            'start',
            'end',
            'totalRecords',
            'affectedLines',
            'dailyCounts',
            'pareto4M',
            'paretoLines',
            'paretoCategories',
            'repeatIssues',
            'resolvedRecords',
            'averageResolutionHours'
        ));
    }

    public function updateLineStatus(Line $lineId, Request $request)
    {
        $onOffSwitch = $request->onOffSwitch;

        if (! in_array($onOffSwitch, ['off', 'running'], true)) {
            return [
                'status' => 'error',
                'message' => 'Status tujuan harus OFF atau running!',
            ];
        }

        try {
            DB::beginTransaction();

            $line = Line::whereKey($lineId->id)->lockForUpdate()->firstOrFail();
            $statuses = $line->only([
                'status_man',
                'status_method',
                'status_machine',
                'status_material',
            ]);

            if (collect($statuses)->contains(fn ($status) => ! in_array($status, ['off', 'running'], true))) {
                DB::rollBack();

                return [
                    'status' => 'error',
                    'message' => 'Status Line harus OFF atau running!',
                ];
            }

            $resolvedStatuses = $this->lineStatuses->syncAll($line, $onOffSwitch);

            if (collect($resolvedStatuses)->contains(fn ($status) => $status !== $onOffSwitch)) {
                DB::rollBack();

                return [
                    'status' => 'error',
                    'message' => 'Masih ada HENKATEN atau STOP yang belum diselesaikan!',
                ];
            }

            $line->save();
            $this->pushData(true);

            DB::commit();

            return ['status' => 'success'];
        } catch (\Throwable $th) {
            DB::rollBack();

            return [
                'status' => 'error',
                'message' => $th->getMessage(),
            ];
        }
    }

    public function selectTheme(Request $request)
    {
        // get origin id
        if (json_decode(auth()->user()->origin_id)) {
            if (count(json_decode(auth()->user()->origin_id)) == 1) {
                $empOrigin = json_decode(auth()->user()->origin_id)[0];
            } else {
                $empOrigin = $request->origin;
            }
        } else {
            $empOrigin = $request->origin ? $request->origin : auth()->user()->origin_id;
        }

        // get theme name
        $parts = explode('/', $request->path());
        $customTheme = explode('-', $parts[2]);

        $theme_name = Theme::select('name')
            ->where('id', $parts[2])
            ->first();

        // get current pivot
        $current_date = Carbon::now()->toDateString();
        $pivot = Pivot::where('active_date', $current_date)
                        ->where('origin_id', $empOrigin)
                        ->first();
        if (! $pivot) {
            if ($theme_name == null) {
                try {
                    DB::beginTransaction();
                    // insert new data if pivot table is empty
                    Pivot::create([
                        'origin_id' => $empOrigin,
                        'custom_theme' => urldecode($customTheme[0]),
                        'active_date' => $current_date,
                    ]);

                    DB::commit();
                } catch (\Throwable $th) {
                    DB::rollBack();

                    return response()->json(
                        [
                            'status' => 'error',
                            'message' => $th,
                        ], 500);
                }
            } else {
                try {
                    DB::beginTransaction();

                    // insert new data if pivot table is empty
                    Pivot::create([
                        'origin_id' => $empOrigin,
                        'theme_id' => $parts[2],
                        'active_date' => $current_date,
                    ]);

                    DB::commit();
                } catch (\Throwable $th) {
                    DB::rollBack();

                    return response()->json(
                        [
                            'status' => 'error',
                            'message' => $th,
                        ],
                        500
                    );
                }
            }
        } else {
            if ($theme_name == null) {
                try {
                    DB::beginTransaction();

                    // insert new data if pivot table is empty
                    $pivot->update([
                        'custom_theme' => urldecode($customTheme[0]),
                        'theme_id' => null,
                    ]);

                    DB::commit();
                } catch (\Throwable $th) {
                    DB::rollBack();

                    return response()->json(
                        [
                            'status' => 'error',
                            'message' => $th,
                        ],
                        500
                    );
                }
            } else {
                try {
                    DB::beginTransaction();

                    // insert new data if pivot table is empty
                    $pivot->update([
                        'custom_theme' => null,
                        'theme_id' => $parts[2],
                    ]);

                    DB::commit();
                } catch (\Throwable $th) {
                    DB::rollBack();

                    return response()->json(
                        [
                            'status' => 'error',
                            'message' => $th,
                        ],
                        500
                    );
                }
            }
        }

        $custom_theme = Pivot::select('custom_theme')
            ->where('custom_theme', urldecode($customTheme[0]))
            ->first();

        $theme_name_final = '';
        if (isset($custom_theme)) {
            $decoded_custom_theme = $custom_theme->custom_theme;
            $theme_name_final = $decoded_custom_theme;
        } elseif (isset($theme_name)) {
            $theme_name_final = $theme_name->name;
        }

        // push to websocket
        $this->pushData(true);
        // $this->mqttConnect('update' , '1');

        // Mengembalikan respons JSON tanpa if-else
        return response()->json(
            [
                'status' => 'success',
                'message' => 'Tema berhasil ditambahkan!',
                'theme_id' => $parts[2],
                'theme_name' => $theme_name_final,
            ],
            200
        );
    }

    public function selectSupervisor(Request $request, $id)
    {
        // get origin id
        if (json_decode(auth()->user()->origin_id)) {
            if (count(json_decode(auth()->user()->origin_id)) == 1) {
                $empOrigin = json_decode(auth()->user()->origin_id)[0];
            } else {
                $empOrigin = $request->origin;
            }
        } else {
            $empOrigin = $request->origin ? $request->origin : auth()->user()->origin_id;
        }

        $pic = $id;
        if ($pic == 0) {
            return response()->json([
                'status' => 'error',
                'message' => 'Pilih karyawan yang tersedia!',
            ]);
        }

        // get current pivot
        $current_date = Carbon::now()->toDateString();
        $pivot = Pivot::where('active_date', $current_date)
                        ->where('origin_id', $empOrigin)
                        ->first();

        $employee = Employee::where('id', $pic)->where('origin_id', $empOrigin)->first();
        if (! $employee) {
            return response()->json(
                [
                    'status' => 'error',
                    'message' => 'karyawan tidak terdaftar!',
                ],
                404
            );
        }

        if (! $pivot) {
            try {
                DB::beginTransaction();

                // insert new data if pivot table is empty
                Pivot::create([
                    'origin_id' => $empOrigin,
                    'supervisor_id' => $pic,
                    'active_date' => $current_date,
                ]);

                DB::commit();

                // insert the value into session
                session(['selected_supervisor' => $pic]);
            } catch (\Throwable $th) {
                DB::rollBack();

                return response()->json(
                    [
                        'status' => 'error',
                        'message' => $th,
                    ], 500);
            }
        } else {
            try {
                DB::beginTransaction();

                $pivot->update([
                    'supervisor_id' => $pic,
                ]);

                DB::commit();
            } catch (\Throwable $th) {
                DB::rollBack();

                return response()->json(
                    [
                        'status' => 'error',
                        'message' => $th,
                    ], 500);
            }
        }

        // push to websocket
        $this->pushData(true);
        // $this->mqttConnect('update' , '1');

        return response()->json(
            [
                'status' => 'success',
                'message' => 'Supervisor berhasil ditambahkan!',
                'name' => $employee->name,
                'photo' => $employee->photo,
                'role' => $employee->role,
                'npk' => $employee->npk,
            ],
            200
        );
    }

    public function selectFirstPic(Request $request, $id)
    {
        // get origin id
        if (json_decode(auth()->user()->origin_id)) {
            if (count(json_decode(auth()->user()->origin_id)) == 1) {
                $empOrigin = json_decode(auth()->user()->origin_id)[0];
            } else {
                $empOrigin = $request->origin;
            }
        } else {
            $empOrigin = $request->origin ? $request->origin : auth()->user()->origin_id;
        }

        $pic = $id;
        if ($pic == 0) {
            return response()->json([
                'status' => 'error',
                'message' => 'Pilih karyawan yang tersedia!',
            ]);
        }

        if (Pivot::briefingPerson($empOrigin, 'secondPic', now()->toDateString())?->id === $pic) {
            return response()->json([
                'status' => 'error',
                'message' => 'Karyawan ini sudah menjadi Leader 1 atau Leader 2.',
            ]);
        }

        // get current pivot
        $current_date = Carbon::now()->toDateString();
        $pivot = Pivot::where('active_date', $current_date)
                        ->where('origin_id', $empOrigin)
                        ->first();

        $employee = Employee::where('id', $pic)->where('origin_id', $empOrigin)->first();
        if (! $employee) {
            return response()->json(
                [
                    'status' => 'error',
                    'message' => 'karyawan tidak terdaftar!',
                ],
                404
            );
        }

        if (! $pivot) {
            try {
                DB::beginTransaction();

                // insert new data if pivot table is empty
                Pivot::create([
                    'origin_id' => $empOrigin,
                    'first_pic_id' => $pic,
                    'active_date' => $current_date,
                ]);

                DB::commit();

                // insert the value into session
                session(['selected_pic1' => $pic]);
            } catch (\Throwable $th) {
                DB::rollBack();

                return response()->json(
                    [
                        'status' => 'error',
                        'message' => $th,
                    ],
                    500
                );
            }
        } else {
            try {
                DB::beginTransaction();

                $pivot->update([
                    'first_pic_id' => $pic,
                ]);

                DB::commit();
            } catch (\Throwable $th) {
                DB::rollBack();

                return response()->json(
                    [
                        'status' => 'error',
                        'message' => $th,
                    ],
                    500
                );
            }
        }

        // push to websocket
        $this->pushData(true);
        // $this->mqttConnect('update' , '1');

        return response()->json(
            [
                'status' => 'success',
                'message' => 'Leader 1 berhasil ditambahkan!',
                'name' => $employee->name,
                'photo' => $employee->photo,
                'role' => $employee->role,
                'npk' => $employee->npk,
            ],
            200
        );
    }

    public function selectSecondPic(Request $request, $id)
    {
        // get origin id
        if (json_decode(auth()->user()->origin_id)) {
            if (count(json_decode(auth()->user()->origin_id)) == 1) {
                $empOrigin = json_decode(auth()->user()->origin_id)[0];
            } else {
                $empOrigin = $request->origin;
            }
        } else {
            $empOrigin = $request->origin ? $request->origin : auth()->user()->origin_id;
        }

        $pic = $id;
        if ($pic == 0) {
            return response()->json([
                'status' => 'error',
                'message' => 'Pilih karyawan yang tersedia!',
            ]);
        }

        if (Pivot::briefingPerson($empOrigin, 'firstPic', now()->toDateString())?->id === $pic) {
            return response()->json([
                'status' => 'error',
                'message' => 'Karyawan ini sudah menjadi Leader 1 atau Leader 2.',
            ]);
        }

        // get current pivot
        $current_date = Carbon::now()->toDateString();
        $pivot = Pivot::where('active_date', $current_date)
                        ->where('origin_id', $empOrigin)
                        ->first();

        $employee = Employee::where('id', $pic)->where('origin_id', $empOrigin)->first();
        if (! $employee) {
            return response()->json(
                [
                    'status' => 'error',
                    'message' => 'karyawan tidak terdaftar!',
                ],
                404
            );
        }

        if (! $pivot) {
            try {
                DB::beginTransaction();

                // insert new data if pivot table is empty
                Pivot::create([
                    'origin_id' => $empOrigin,
                    'second_pic_id' => $pic,
                    'active_date' => $current_date,
                ]);

                DB::commit();

                // insert the value into session
                session(['selected_pic2' => $pic]);
            } catch (\Throwable $th) {
                DB::rollBack();

                return response()->json(
                    [
                        'status' => 'error',
                        'message' => $th,
                    ],
                    500
                );
            }
        } else {
            try {
                DB::beginTransaction();

                $pivot->update([
                    'second_pic_id' => $pic,
                ]);

                DB::commit();
            } catch (\Throwable $th) {
                DB::rollBack();

                return response()->json(
                    [
                        'status' => 'error',
                        'message' => $th,
                    ],
                    500
                );
            }
        }

        // push to websocket
        $this->pushData(true);
        // $this->mqttConnect('update' , '1');

        return response()->json(
            [
                'status' => 'success',
                'message' => 'Leader 2 berhasil ditambahkan!',
                'name' => $employee->name,
                'photo' => $employee->photo,
                'role' => $employee->role,
                'npk' => $employee->npk,
            ],
            200
        );
    }

    public function safetyThemeHistory($originId = null)
    {
        // Get the origin id from the authenticated user
        if (json_decode(auth()->user()->origin_id)) {
            if (count(json_decode(auth()->user()->origin_id)) == 1) {
                $empOrigin = json_decode(auth()->user()->origin_id)[0]; // Get the first origin ID from the JSON field
                $origins = Origin::where('id', $empOrigin)->first();
            } else {
                $empOrigin = $originId ? $originId : auth()->user()->origin_id;
                $origins = Origin::where('id', $empOrigin)->first();
            }
        } else {
            $empOrigin = $originId ? $originId : auth()->user()->origin_id;
            $origins = Origin::where('id', $empOrigin)->first();
        }

        $safetyThemeHistory = Yell::all();

        return view('pages.website.safetyThemeHistory', [
            'safetyThemeHistories' => $safetyThemeHistory,
            'lines' => Line::where('origin_id', $empOrigin)->get(),
        ]);
    }
}
