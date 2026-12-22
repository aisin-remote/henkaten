<?php

namespace App\Http\Controllers;

use Carbon\Carbon;
use App\Services\CurrentAttendance;
use App\Services\DashboardNotifier;
use App\Models\Line;
use App\Models\Shift;
use App\Models\Skill;
use App\Models\Origin;
use App\Models\Employee;
use App\Models\MhActive;
use App\Models\Position;
use App\Models\PicActive;
use App\Models\Attendance;
use App\Models\MinimumSkill;
use Illuminate\Http\Request;
use App\Models\EmployeeSkill;
use App\Models\PicAttendance;
use App\Models\EmployeeActive;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Cache;
use Intervention\Image\Facades\Image;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

class EmployeeController extends Controller
{

    /**
     * Origin yang sedang dibuka. originId dari URL cuma dipakai kalau memang
     * milik akun ini; sebelumnya dipakai apa adanya, sehingga
     * /employee/<origin orang lain> menampilkan karyawan plant tersebut.
     *
     * @return array{0: ?string, 1: ?Origin}
     */
    private function originDibuka($originId): array
    {
        $empOrigin = auth()->user()->originTerpilih($originId);

        return [$empOrigin, $empOrigin ? Origin::find($empOrigin) : null];
    }

    public function index(Request $request, $originId = null)
    {
        // Get the origin id from the authenticated user
        [$empOrigin, $origins] = $this->originDibuka($originId);

        $employees = Employee::where('origin_id', $empOrigin);
        $totalEmployees = (clone $employees)->count();
        $activeCount = (clone $employees)->whereRaw('LOWER(status) = ?', ['active'])->count();
        $newThisMonth = (clone $employees)->whereBetween('created_at', [now()->startOfMonth(), now()->endOfMonth()])->count();
        $withoutSkill = (clone $employees)->whereDoesntHave('employeeSkill')->count();

        $masterEmployees = (clone $employees)
            ->withCount('employeeSkill')
            ->when($request->filled('q'), function ($query) use ($request) {
                $search = (string) $request->string('q')->trim();
                $query->where(function ($employee) use ($search) {
                    $employee->where('name', 'like', "%{$search}%")
                        ->orWhere('npk', 'like', "%{$search}%")
                        ->orWhere('role', 'like', "%{$search}%");
                });
            })
            ->orderBy('name')
            ->paginate(25)
            ->withQueryString();

        // Retrieve all distinct skill names for dropdown or other purposes
        $nameSkills = Skill::distinct()->where('origin_id', $empOrigin)->pluck('name');

        return view('pages.website.registEmployee', [
            'skills' => $nameSkills,
            'masterEmployee' => $masterEmployees,
            'totalEmployees' => $totalEmployees,
            'activeCount' => $activeCount,
            'newThisMonth' => $newThisMonth,
            'withoutSkill' => $withoutSkill,
        ]);
    }

    private function compressAndStorePhoto($filename)
    {
        // Define storage paths
        $compressedPath = 'compressed-photos/';
        $originalPath = public_path('uploads/doc') . DIRECTORY_SEPARATOR . $filename;

        // Read the first few bytes to determine the image format
        $imageHeaders = file_get_contents($originalPath, false, null, 0, 10);
        $imageFormat = finfo_buffer(finfo_open(), $imageHeaders, FILEINFO_MIME_TYPE);

        // Compress the image based on its format
        switch ($imageFormat) {
            case 'image/jpeg':
                $image = imagecreatefromjpeg($originalPath);
                imagejpeg($image, public_path($compressedPath . $filename), 5); // Adjust quality as needed
                break;
            case 'image/png':
                $image = imagecreatefrompng($originalPath);
                imagepng($image, public_path($compressedPath . $filename), 9); // Adjust compression level as needed
                break;
            // Add more cases for other image formats if needed
            default:
                // Unsupported image format, handle accordingly
                return null;
        }

        // Return the URL to the compressed photo
        return Storage::url($compressedPath . $filename);
    }

    public function attendance(CurrentAttendance $currentAttendance, $originId = null)
    {
        // Get the origin id from the authenticated user
        [$empOrigin, $origins] = $this->originDibuka($originId);

        $now = Carbon::now();
        $currentShifts = Shift::activeAt($now);
        $shift = Shift::currentProductionAt($now);

        $activeEmployees = $currentAttendance->planning(EmployeeActive::with(['shift', 'employee', 'pos']), $now, $currentShifts)
            ->select(['id', 'line_id', 'employee_id', 'shift_id', 'pos_id'])
            ->whereHas('line', fn ($line) => $line->active())
            ->whereHas('employee', function($query) use ($empOrigin){
                $query->active()->where('origin_id', $empOrigin);
            })
            ->get();

        $activePics = $currentAttendance->planning(PicActive::with(['shift', 'employee', 'line']), $now, $currentShifts)
            ->whereHas('line', fn ($line) => $line->active())
            ->whereHas('employee', function($query) use ($empOrigin){
                $query->active()->where('origin_id', $empOrigin);
            })
            ->get();

        $activeEmployees = $currentAttendance->loadRecords($activeEmployees, $now)->groupBy('line_id');
        $activePics = $currentAttendance->loadRecords($activePics, $now)
            ->sortByDesc(fn ($pic) => $pic->attendance->isNotEmpty())
            ->unique(fn ($pic) => $pic->employee_id.'|'.$pic->shift_id);

        $lines = Line::active()->select('name', 'id')->where('origin_id', $empOrigin)->get();

        return view('pages.website.attendance', [
            'originId' => $empOrigin,
            'pics' => $activePics,
            'employees' => $activeEmployees,
            'shift' => $shift,
            'lines' => $lines,
        ]);
    }

    public function active(CurrentAttendance $currentAttendance, $originId = null)
    {
        // Halaman ini dulu jatuh ke origin pertama kalau tidak ada pilihan;
        // dipertahankan supaya yang berubah cuma penolakan origin asing.
        [$empOrigin] = $this->originDibuka($originId);
        $empOrigin ??= auth()->user()->daftarOrigin()[0] ?? null;
        $now = Carbon::now();
        $currentShifts = Shift::activeAt($now);

        $employees = $currentAttendance->planning(EmployeeActive::with(['shift', 'employee', 'pos', 'line.position']), $now, $currentShifts)
            ->whereHas('line', fn ($line) => $line->active())
            ->whereHas('employee', fn($query) => $query->active()->where('origin_id', $empOrigin))
            ->get();

        $lines = Line::active()->with('position')
            ->where('origin_id', $empOrigin)
            ->orderBy('name')
            ->get();

        return view('pages.website.employees', [
            'employees' => $employees,
            'lines' => $lines,
            'shift' => Shift::currentProductionAt($now),
            'origin' => Origin::find($empOrigin),
        ]);
    }

    public function storeAttendance(Request $request, CurrentAttendance $currentAttendance)
    {
        $npk = $request->npk;
        $now = Carbon::now();

        // get shift
        $shift = Shift::currentProductionAt($now);

        if (!$shift) {
            return response()->json([
                'status' => 'error',
                'message' => 'Shift produksi aktif tidak ditemukan',
            ], 422);
        }

        // check if employee exists
        $employee = Employee::active()->where('npk', $npk)->first();
        if (!$employee) {
            return response()->json([
                'status' => 'error',
                'message' => 'Karyawan tidak terdaftar'
            ]);
        }

        // check if employee is already planned
        if (!$employee->employeeActive()->exists() && !$employee->picActive()->exists()) {
            return response()->json([
                'status' => 'error',
                'message' => 'Karyawan belum masuk planning!'
            ]);
        }

        $currentShifts = Shift::activeAt($now);

        // get active employee
        $activeEmployee = $currentAttendance->planning(EmployeeActive::with('shift'), $now, $currentShifts)
            ->whereHas('line', fn ($line) => $line->active())
            ->when($request->active_id, fn ($query, $activeId) => $query->whereKey($activeId))
            ->where('employee_id', $employee->id)
            ->orderByDesc('active_from')->orderBy('id')
            ->first();


        // get active pic
        $activePic = $currentAttendance->planning(PicActive::with('shift'), $now, $currentShifts)
            ->whereHas('line', fn ($line) => $line->active())
            ->when($request->active_id, fn ($query, $activeId) => $query->whereKey($activeId))
            ->where('employee_id', $employee->id)
            ->orderByDesc('active_from')->orderBy('id')
            ->first();

        // check if neither activeEmployee nor activePic exists
        if (!$activeEmployee && !$activePic) {
            return response()->json([
                'status' => 'error',
                'message' => 'Karyawan npk ' . $npk . ' bukan ' . $shift->name . '!'
            ]);
        }

        try {
            return DB::transaction(function () use ($activeEmployee, $activePic, $now, $npk, $employee) {
                $selected = $activeEmployee ?? $activePic;
                if (!$activeEmployee) {
                    Employee::whereKey($employee->id)->lockForUpdate()->firstOrFail();
                }
                $assignment = $selected->newQuery()->whereKey($selected->id)->lockForUpdate()->firstOrFail();
                [$start, $end] = $selected->shift->boundsOn($selected->shift->occurrenceDate($now));
                $records = $assignment->attendance();
                if (!$activeEmployee) {
                    // JP can cover multiple lines, but has one attendance record per shift.
                    $records = PicAttendance::whereHas('picActive', fn ($plan) => $plan
                        ->where('employee_id', $employee->id)->where('shift_id', $selected->shift_id));
                }
                $record = $records->where('created_at', '>=', $start)->where('created_at', '<', $end)
                    ->orderBy('created_at')->orderBy('id')->lockForUpdate()->first();
                if ($record && $record->time_out === null) {
                    return response()->json([
                        'status' => 'error', 'message' => 'Karyawan npk '.$npk.' sudah absen!',
                    ]);
                }

                if ($record) {
                    $record->update(['time_out' => null]);
                } else {
                    $assignment->attendance()->create(['time_in' => $now->format('H:i:s'), 'created_at' => $now]);
                }
                app(DashboardNotifier::class)->afterCommit();

                return response()->json([
                    'status' => 'success', 'time' => $now->format('H:i:s'),
                    'message' => 'Data absen karyawan sudah tersimpan!',
                ]);
            }, 3);

        } catch (\Throwable $th) {
            return response()->json([
                'status' => 'error',
                'message' => $th->getMessage(),
            ]);
        }
    }

    public function rollbackAttendance(Request $request)
    {
        $attendanceId = $request->id;
        $status = $request->status;

        try {
            DB::beginTransaction();

            // Ambil data attendance dan pic_attendance
            $attendance = Attendance::find($attendanceId);
            $picAttendance = PicAttendance::find($attendanceId);

            // Jika keduanya tidak ditemukan, kembalikan error
            if (!$attendance && !$picAttendance) {
                DB::rollBack();
                return response()->json([
                    'status' => 'error',
                    'message' => "Attendance record with ID $attendanceId not found."
                ], 404);
            }

            // Jika status adalah "Pulang", update time_out
            if (strtolower($status) === 'pulang') {
                if ($attendance) {
                    $attendance->update([
                        'time_out' => now()->format('H:i:s')
                    ]);
                }

                if ($picAttendance) {
                    $picAttendance->update([
                        'time_out' => now()->format('H:i:s')
                    ]);
                }

            } else {
                // Jika bukan pulang, lakukan penghapusan seperti sebelumnya
                if ($attendance) {
                    $attendance->delete();
                }

                if ($picAttendance) {
                    $picAttendance->delete();
                }
            }

            app(DashboardNotifier::class)->afterCommit();
            DB::commit();
            return response()->json([
                'status' => 'success',
                'message' => $status === 'Pulang' ? 'Jam pulang berhasil dicatat!' : 'Data absen karyawan sudah terhapus!'
            ]);
        } catch (\Throwable $th) {
            DB::rollback();
            return response()->json([
                'status' => 'error',
                'message' => $th->getMessage(),
            ]);
        }
    }


    public function employeeStore(Request $request)
    {
        // get origin id
        if(json_decode(auth()->user()->origin_id)){
            if(count(json_decode(auth()->user()->origin_id)) == 1){
                $empOrigin = json_decode(auth()->user()->origin_id)[0];
            }else{
                $empOrigin = $request->origin;
            }
        }else{
            $empOrigin = $request->origin ? $request->origin : auth()->user()->origin_id;
        }

        $skills = $request->skill_name;
        $levels = $request->level;
        $arraySkill = [];

        if($skills !== null){
            // mapping each skill
            for ($i = 0; $i < count($skills); $i++) {            // check if any data empty
                if($skills[$i] == 0){
                    return redirect()->back()->with('warning', 'Belum input skill');
                }

                if($levels[$i] == 0){
                    return redirect()->back()->with('warning', 'Belum input level');
                }


                $skillId = Skill::select('id')->where('origin_id', $empOrigin)
                    ->where('name', $skills[$i])->where('level', $levels[$i])->first();
                if (!$skillId) {
                    return redirect()->back()->with('error', 'Skill atau level berlum terdaftar!');
                }

                array_push($arraySkill, $skillId);
            }
        }

        $validatedData =  $request->validate([
            'name' => 'required|max:255|min:3',
            'npk' => 'required|max:6|min:6',
            'role' => 'required',
            'photo' => 'required|max:3072',
        ]);

        // set origin id for new employee
        $validatedData['origin_id'] = $empOrigin;

        // npk exist
        $existingNpk = Employee::where('npk', $validatedData['npk'])->first();
        if ($existingNpk){
            return redirect()->back()->with('error', 'Npk sudah terdaftar!');
        }

        if ($request->has('photo')) {
            $doc = $request->file('photo');
            $docName = time() . '-' . $validatedData['name'];
            $doc->move(public_path('uploads/doc'), $docName);

            //store doc name
            $validatedData['photo'] = $docName;
        }

        try {
            DB::beginTransaction();

            // insert into employee table
            $employee = Employee::create($validatedData);

            if($skills !== null){
                // insert into employee skill
                foreach ($arraySkill as $skill) {
                    EmployeeSkill::create([
                        'employee_id' => $employee->id,
                        'skill_id' => $skill->id,
                    ]);
                }
            }

            DB::commit();
            return redirect()->to(url()->previous())->with('success', 'Karyawan berhasil ditambah!');
        } catch (\Throwable $th) {
            DB::rollback();
            return redirect()->to(url()->previous())->with('error', $th->getMessage());
        }
    }

    public function employeePlanning(Request $request, $originId = null)
    {
        // get origin id
        [$empOrigin, $origins] = $this->originDibuka($originId);
        
        // get selected planning week
        $selectedDate = Carbon::parse($request->query('active_from', Carbon::now()->toDateString()));
        $firstDay = $selectedDate->copy()->startOfWeek(Carbon::MONDAY)->format('Y-m-d');
        $lastDay = $selectedDate->copy()->endOfWeek(Carbon::SUNDAY)->format('Y-m-d');

        // get active employee at this period of time (this week)
        $activeEmployees = DB::table('employee_active')
                ->join('positions', 'employee_active.pos_id', '=', 'positions.id')
                ->join('shifts', 'employee_active.shift_id', '=', 'shifts.id')
                ->join('lines', 'employee_active.line_id', '=', 'lines.id')
                ->join('employees', 'employee_active.employee_id', '=', 'employees.id')
                ->select(
                    'shifts.id as shift_id',
                    'shifts.name as shift_name',
                    'lines.id as line_id',
                    'lines.name as line_name',
                    'employee_active.active_from',
                    'employee_active.expired_at',
                    'employee_active.pos_id',
                    'employees.name',
                    'employees.npk',
                    'employees.id as employee_id',
                    'positions.pos'
                )
                ->where(function ($query) use ($empOrigin) {
                    $query->where('lines.origin_id', $empOrigin);
                })
                ->whereDate('employee_active.active_from', '<=', $lastDay)
                ->whereDate('employee_active.expired_at', '>=', $firstDay)
                ->get();

        $activePic = PicActive::with(['employee:id,name', 'line:id,name', 'shift:id,name'])
                ->whereDate('active_from', '<=', $lastDay)
                ->whereDate('expired_at', '>=', $firstDay)
                ->whereHas('line', function($query) use ($empOrigin){
                    $query->where('origin_id', $empOrigin);
                })
                ->get();

        $activeMh = MhActive::with(['employee:id,name', 'line:id,name', 'shift:id,name'])
                ->whereDate('active_from', '<=', $lastDay)
                ->whereDate('expired_at', '>=', $firstDay)
                ->whereHas('line', function($query) use ($empOrigin){
                    $query->where('origin_id', $empOrigin);
                })
                ->get();

        // Manually group by shift, line, and week
        $groupedEmployees = $activeEmployees->groupBy(function ($employee) {
            return $employee->shift_name . '|' . $employee->line_name . '|' . Carbon::parse($employee->active_from)->format('Y-m-d') . '|' . Carbon::parse($employee->expired_at)->format('Y-m-d') . '|' . $employee->line_id . '|' . $employee->shift_id;
        });

        foreach ($activePic->concat($activeMh) as $assignment) {
            $key = implode('|', [$assignment->shift->name, $assignment->line->name,
                Carbon::parse($assignment->active_from)->format('Y-m-d'),
                Carbon::parse($assignment->expired_at)->format('Y-m-d'), $assignment->line_id, $assignment->shift_id]);
            if (! $groupedEmployees->has($key)) {
                $groupedEmployees->put($key, collect());
            }
        }

        // Convert the grouped collection to a standard array
        $groupedArray = $groupedEmployees->toArray();

        return view('pages.website.planning', [
            'origin' => $origins,
            'operators' => Employee::select('id', 'name', 'origin_id', 'status')->with('employeeSkill.skill')
                ->active()
                ->whereIn('role', ['Operator','JP'])
                ->where('origin_id', $empOrigin)
                ->orderBy('name')->get(),
            'minimumSkills' => MinimumSkill::with('skill')->whereIn('line_id', Line::where('origin_id', $empOrigin)->select('id'))->get(),
            'pics' =>  Employee::select('id', 'name')
                ->active()
                ->whereNotIn('role', ['Operator'])
                ->where('origin_id', $empOrigin)
                ->get(),
            'shifts' => Shift::select('id', 'name')->get(),
            'lines' => Line::with('position:id,line_id,pos,size,top,left')
                ->select('id', 'name', 'photo', 'origin_id', 'is_active')
                ->where('origin_id', $empOrigin)
                ->get(),
            'activePics' => $activePic,
            'activeMhs' => $activeMh,
            'groupedArray' => $groupedArray,
        ]);
    }

    public function employeePlanningStore(Request $request)
    {   
        if ($request->shift == '0') {
            return redirect()->back()->with('error', 'Shift tidak boleh kosong!');
        }

        if ($request->line == '0') {
            return redirect()->back()->with('error', 'Line tidak boleh kosong!');
        }

        foreach (['employee_id', 'pic_name'] as $field) {
            if (is_array($request->input($field))) {
                $request->merge([$field => array_map(fn ($value) => $value === '0' || $value === 0 ? null : $value, $request->input($field))]);
            }
        }
        if ($request->input('mh_name') === '0' || $request->input('mh_name') === 0) {
            $request->merge(['mh_name' => null]);
        }

        $request->validate([
            'shift' => 'required|string|exists:shifts,id',
            'line' => 'required|exists:lines,id',
            'employee_id' => 'nullable|array',
            'employee_id.*' => 'nullable|string|exists:employees,id',
            'pos' => 'nullable|array',
            'pos.*' => 'required|distinct',
            'pic_name' => 'nullable|array|max:1',
            'pic_name.*' => 'nullable|string|exists:employees,id',
            'mh_name' => 'nullable|string|exists:employees,id',
            'active_from' => 'required|date',
        ], ['shift.exists' => 'Shift tidak ditemukan. Muat ulang halaman Planning dan pilih shift kembali.']);

        // get origin id
        if(json_decode(auth()->user()->origin_id)){
            if(count(json_decode(auth()->user()->origin_id)) == 1){
                $empOrigin = json_decode(auth()->user()->origin_id)[0];
            }else{
                $empOrigin = $request->origin;
            }
        }else{
            $empOrigin = $request->origin ? $request->origin : auth()->user()->origin_id;
        }
        
        $employeeIds = $request->input('employee_id') ?? [];
        $employees = array_filter($employeeIds, function($item) {
            return $item !== '0' && $item !== 0 && $item !== null && $item !== '';
        });
        $picId = $request->input('pic_name.0');
        $mhId = $request->input('mh_name');
        $pos = $request->input('pos') ?? [];

        if (array_keys($employeeIds) !== array_keys($pos)) {
            return redirect()->back()->with('error', 'Jumlah operator dan pos tidak cocok!');
        }

        // count same value of input
        $nameCounts = array_count_values(array_map('strtoupper', $employees));

        // Check for duplicates
        $duplicates = [];
        foreach ($nameCounts as $value => $count) {
            if ($count > 1) {
                $duplicates[] = $value;
            }
        }

        // Check if there are duplicates
        if (!empty($duplicates)) {
            return redirect()->back()->with('error', 'Karyawan tidak boleh sama!');
        }

        $planningLine = Line::findOrFail($request->line);
        if ($error = $this->planningSkillError($planningLine, $employees, $pos)) {
            return redirect()->back()->with('error', $error);
        }

        $activeFrom = Carbon::parse($request->active_from)->format('Y-m-d');
        $endDate = Carbon::parse($activeFrom)->endOfWeek(Carbon::SUNDAY)->format('Y-m-d');
        $positionNumbers = collect(array_keys($employees))
            ->map(fn ($key) => $pos[$key] ?? null)
            ->filter()
            ->unique();
        $positions = Position::where('line_id', $request->line)
            ->whereIn('pos', $positionNumbers)
            ->get()
            ->keyBy(fn (Position $position) => (string) $position->pos);

        foreach ($positionNumbers as $positionNumber) {
            if (! $positions->has((string) $positionNumber)) {
                return redirect()->back()->with('error', 'Pos '.$positionNumber.' belum disetup untuk line ini!');
            }
        }

        try {
            DB::beginTransaction();

            $line = Line::whereKey($request->line)->lockForUpdate()->firstOrFail();
            $requestedShift = $this->planningShiftForUpdate($request->shift);
            if (!$line->is_active) {
                throw new \DomainException('Line nonaktif tidak bisa dipakai untuk planning baru.');
            }
            $this->ensureActivePlanningEmployees($line, array_filter([...$employees, $picId, $mhId]));
            $this->ensureOperatorsAreUnassigned($employees, $activeFrom, $endDate);

            $conflict = EmployeeActive::findPositionConflict(
                $request->line,
                $requestedShift,
                $activeFrom,
                $endDate,
                $positions->pluck('id')->all()
            );

            if ($conflict) {
                DB::rollBack();

                return redirect()->back()->with('error', $this->planningConflictMessage($conflict, $requestedShift));
            }

            foreach (['JP' => [PicActive::class, $picId], 'MH' => [MhActive::class, $mhId]] as $role => [$model, $employeeId]) {
                if (!$employeeId) {
                    continue;
                }

                $occupied = $model::with('shift')->where('line_id', $line->id)
                    ->whereDate('active_from', '<=', $endDate)
                    ->whereDate('expired_at', '>=', $activeFrom)
                    ->lockForUpdate()->get()
                    ->contains(fn ($assignment) => $assignment->shift?->overlaps($requestedShift));

                if ($occupied) {
                    throw new \DomainException($role.' sudah terisi pada line dan waktu yang bertumpang tindih. Gunakan Ubah tim untuk menggantinya.');
                }
            }

            foreach ($employees as $key => $employeeId) {
                EmployeeActive::create([
                    'employee_id' => $employeeId,
                    'shift_id' => $requestedShift->id,
                    'line_id' => $request->line,
                    'pos_id' => $positions->get((string) $pos[$key])->id,
                    'active_from' => $activeFrom,
                    'expired_at' => $endDate
                ]);
            }

            // add to pic table
            if ($picId) {
                PicActive::create([
                    'employee_id' => $picId,
                    'shift_id' => $requestedShift->id,
                    'line_id' => $request->line,
                    'active_from' => $activeFrom,
                    'expired_at' => $endDate
                ]);
            }

            // add to mh table
            if ($mhId) {
                MhActive::create([
                    'employee_id' => $mhId,
                    'shift_id' => $requestedShift->id,
                    'line_id' => $request->line,
                    'active_from' => $activeFrom,
                    'expired_at' => $endDate
                ]);
            }

            if ($employees || $picId || $mhId) {
                app(DashboardNotifier::class)->afterCommit();
            }
            DB::commit();
            return redirect()->route('employeePlanning.index', [
                'originId' => $empOrigin,
                'active_from' => $activeFrom,
            ])->with('success', $employees || $picId || $mhId ? 'Planning berhasil dibuat!' : 'Tidak ada penempatan yang ditambahkan.');
        } catch (QueryException $error) {
            DB::rollBack();
            return redirect()->back()->with('error', $this->planningDatabaseError($error));
        } catch (\Throwable $th) {
            DB::rollBack();
            return redirect()->back()->with('error', $th->getMessage());
        }
    }

    private function planningShiftForUpdate(string $id): Shift
    {
        return Shift::whereKey($id)->sharedLock()->first()
            ?? throw new \DomainException('Shift tidak ditemukan. Muat ulang halaman Planning dan pilih shift kembali.');
    }

    private function planningDatabaseError(QueryException $error): string
    {
        report($error);

        if ((int) ($error->errorInfo[1] ?? 0) === 1452
            && preg_match('/(?:employee_active|pic_active|mh_active)_shift_id_foreign/i', $error->getMessage())) {
            return 'Referensi shift pada database bermasalah. Muat ulang halaman Planning dan coba kembali. Jika masih gagal, hubungi admin.';
        }

        return 'Planning gagal disimpan karena gangguan database. Silakan coba kembali atau hubungi admin.';
    }

    private function ensureActivePlanningEmployees(Line $line, array $ids): void
    {
        $ids = array_values(array_unique($ids));
        if (count($ids) !== Employee::active()->where('origin_id', $line->origin_id)
            ->whereKey($ids)->orderBy('id')->lockForUpdate()->get(['id'])->count()) {
            throw new \DomainException('Pilih karyawan aktif dari origin line yang sama.');
        }
    }

    private function ensureOperatorsAreUnassigned(array $ids, string $from, string $until, array $ignore = []): void
    {
        if ($ids === []) {
            return;
        }

        $conflict = EmployeeActive::with(['employee:id,name', 'line:id,name', 'shift:id,name'])
            ->whereIn('employee_id', $ids)
            ->whereDate('active_from', '<=', $until)->whereDate('expired_at', '>=', $from)
            ->when($ignore, fn ($query) => $query->whereNotIn('id', $ignore))
            ->orderBy('id')->lockForUpdate()->first();
        if ($conflict) {
            throw new \DomainException(sprintf(
                '%s sudah dijadwalkan di %s (%s) pada periode yang bertumpang tindih.',
                $conflict->employee?->name ?? 'Operator', $conflict->line?->name ?? 'line lain',
                $conflict->shift?->displayLabel() ?? '-'
            ));
        }
    }

    private function planningSkillError(Line $line, array $employees, array $positionNumbers): ?string
    {
        if ($employees === []) {
            return null;
        }
        $requirements = MinimumSkill::with('skill')->where('line_id', $line->id)
            ->whereIn('pos', array_values($positionNumbers))->get()->groupBy(fn ($row) => (string) $row->pos);
        $operators = Employee::with('employeeSkill.skill')->whereIn('id', array_values($employees))->get()->keyBy('id');
        foreach ($employees as $index => $employeeId) {
            $employee = $operators->get($employeeId);
            $pos = (string) $positionNumbers[$index];
            if (! $employee || $employee->origin_id !== $line->origin_id) {
                return 'Operator pada pos '.$pos.' tidak sesuai dengan origin line!';
            }
            if ($error = $employee->minimumSkillError($line, $pos, $requirements->get($pos, collect()))) {
                return $error;
            }
        }

        return null;
    }

    public function updatePlanningEmployees(Request $request)
    {
        if (is_array($request->input('employee_id'))) {
            $request->merge(['employee_id' => array_map(fn ($value) => $value === '0' || $value === 0 ? null : $value, $request->input('employee_id'))]);
        }

        $data = $request->validate([
            'line' => 'required|string',
            'shift' => 'required|string',
            'active_from' => 'required|date',
            'employee_id' => 'required|array|min:1',
            'employee_id.*' => 'nullable|string|exists:employees,id',
            'pos_id' => 'required|array|min:1',
            'pos_id.*' => 'required|string|distinct',
        ]);

        try {
            DB::transaction(function () use ($data) {
                $line = Line::whereKey($data['line'])->lockForUpdate()->firstOrFail();
                $shift = $this->planningShiftForUpdate($data['shift']);
                $scope = ['line_id' => $line->id, 'shift_id' => $shift->id, 'active_from' => $data['active_from']];
                $current = EmployeeActive::where($scope)->lockForUpdate()->get();

                $expiredAt = $current->first()?->expired_at
                    ?? PicActive::where($scope)->value('expired_at')
                    ?? MhActive::where($scope)->value('expired_at');
                if (!$expiredAt) {
                    throw new \DomainException('Planning tidak ditemukan!');
                }

                $this->applyPlanningOperators($line, $shift, $scope + ['expired_at' => $expiredAt], $current, $data['pos_id'], $data['employee_id']);
                app(DashboardNotifier::class)->afterCommit();
            }, 3);

            return back()->with('success', 'Operator planning berhasil diperbarui!');
        } catch (\DomainException $error) {
            return back()->with('error', $error->getMessage());
        } catch (QueryException $error) {
            return back()->with('error', $this->planningDatabaseError($error));
        } catch (\Throwable $error) {
            return back()->with('error', 'Gagal memperbarui operator: '.$error->getMessage());
        }
    }

    private function applyPlanningOperators(Line $line, Shift $shift, array $period, \Illuminate\Support\Collection $current, array $positions, array $selection): void
    {
        if (array_keys($selection) !== array_keys($positions)) {
            throw new \DomainException('Jumlah operator dan pos tidak cocok!');
        }

        $employees = array_filter($selection);
        if (collect($employees)->duplicates()->isNotEmpty()) {
            throw new \DomainException('Ada operator yang dipilih lebih dari sekali!');
        }

        $positionNumbers = $line->position()->whereIn('id', $positions)->pluck('pos', 'id');
        if ($positionNumbers->count() !== count($positions)) {
            throw new \DomainException('Pos tidak sesuai dengan line planning!');
        }
        $numbers = array_map(fn ($id) => $positionNumbers->get($id), $positions);
        if ($error = $this->planningSkillError($line, $employees, $numbers)) {
            throw new \DomainException($error);
        }

        $conflict = EmployeeActive::findPositionConflict(
            $line->id, $shift, $period['active_from'], $period['expired_at'],
            array_values(array_intersect_key($positions, $employees)), $current->pluck('id')->all()
        );
        if ($conflict) {
            throw new \DomainException($this->planningConflictMessage($conflict, $shift));
        }

        $retained = collect();
        foreach ($employees as $i => $employeeId) {
            $existing = $current->first(fn ($assignment) => $assignment->employee_id === $employeeId
                && $assignment->pos_id === $positions[$i]);
            if ($existing) {
                $retained->push($existing);
            }
        }

        $newEmployees = array_filter($employees, fn ($id, $i) => !$retained->contains('pos_id', $positions[$i]), ARRAY_FILTER_USE_BOTH);
        if ($newEmployees && !$line->is_active) {
            throw new \DomainException('Line nonaktif tidak bisa menerima penempatan baru.');
        }
        $this->ensureActivePlanningEmployees($line, $newEmployees);
        $this->ensureOperatorsAreUnassigned($newEmployees, $period['active_from'], $period['expired_at'], $current->modelKeys());

        $removed = $current->whereNotIn('id', $retained->pluck('id'));
        foreach ($removed as $assignment) {
            $identical = $retained->first(fn ($kept) => $kept->employee_id === $assignment->employee_id
                && $kept->pos_id === $assignment->pos_id);

            if ($identical) {
                Attendance::where('employee_active_id', $assignment->id)->update(['employee_active_id' => $identical->id]);
            } elseif ($assignment->attendance()->lockForUpdate()->first(['id'])) {
                throw new \DomainException('Penempatan yang akan dihapus sudah memiliki riwayat kehadiran. Hubungi admin untuk koreksi tanpa menghapus attendance.');
            }
        }

        EmployeeActive::whereIn('id', $removed->pluck('id'))->delete();
        foreach ($employees as $i => $employeeId) {
            if (!$retained->contains('pos_id', $positions[$i])) {
                EmployeeActive::create($period + ['employee_id' => $employeeId, 'pos_id' => $positions[$i]]);
            }
        }
    }

    public function updatePlanningRoles(Request $request)
    {
        $data = $request->validate([
            'line' => 'required|string',
            'shift' => 'required|string',
            'active_from' => 'required|date_format:Y-m-d',
            'expired_at' => 'required|date_format:Y-m-d|after_or_equal:active_from',
            'jp_id' => 'present|nullable|string|max:191',
            'mh_id' => 'present|nullable|string|max:191',
            'employee_id' => 'required_with:pos_id|array|min:1',
            'employee_id.*' => 'nullable|string|exists:employees,id',
            'pos_id' => 'required_with:employee_id|array|min:1',
            'pos_id.*' => 'required|string|distinct',
        ]);

        try {
            $changed = DB::transaction(function () use ($request, $data) {
                $line = Line::whereKey($data['line'])->lockForUpdate()->firstOrFail();
                abort_unless(in_array($line->origin_id, $request->user()->activeOriginIds(), true), 403);
                $shift = $this->planningShiftForUpdate($data['shift']);

                $period = [
                    'line_id' => $line->id, 'shift_id' => $shift->id,
                    'active_from' => $data['active_from'], 'expired_at' => $data['expired_at'],
                ];
                $roles = ['jp_id' => PicActive::class, 'mh_id' => MhActive::class];
                $current = [
                    'jp_id' => PicActive::where($period)->lockForUpdate()->get(),
                    'mh_id' => MhActive::where($period)->lockForUpdate()->get(),
                ];
                $operators = EmployeeActive::where($period)->lockForUpdate()->get();
                if ($current['jp_id']->isEmpty() && $current['mh_id']->isEmpty() && $operators->isEmpty()) {
                    throw new \DomainException('Planning tidak ditemukan. Muat ulang halaman untuk melihat planning terbaru.');
                }

                $changed = isset($data['pos_id']);
                if ($changed) {
                    $this->applyPlanningOperators($line, $shift, $period, $operators, $data['pos_id'], $data['employee_id']);
                }
                foreach ($roles as $field => $model) {
                    $employeeId = $data[$field];
                    if ($employeeId === '__keep') {
                        continue;
                    }

                    $assignments = $current[$field];
                    $removed = $assignments->where('employee_id', '!==', $employeeId)->pluck('id');
                    $needsAssignment = $employeeId !== null && !$assignments->contains('employee_id', $employeeId);
                    if ($needsAssignment) {
                        $eligible = Employee::active()->whereKey($employeeId)->where('origin_id', $line->origin_id);
                        $field === 'jp_id' ? $eligible->where('role', '!=', 'Operator') : $eligible->whereIn('role', ['Operator', 'JP']);
                        if (!$line->is_active || !$eligible->lockForUpdate()->first(['id'])) {
                            $label = $field === 'jp_id' ? 'JP' : 'MH';
                            throw ValidationException::withMessages([$field => 'Pilih '.$label.' yang terdaftar untuk origin line ini.']);
                        }
                    }

                    if ($field === 'jp_id' && $removed->isNotEmpty()
                        && PicAttendance::whereIn('pic_active_id', $removed)->lockForUpdate()->first(['id'])) {
                        throw ValidationException::withMessages([$field => 'JP sudah memiliki riwayat kehadiran pada planning ini.']);
                    }

                    if ($removed->isNotEmpty()) {
                        $model::whereIn('id', $removed)->delete();
                    }
                    if ($needsAssignment) {
                        $model::create($period + ['employee_id' => $employeeId]);
                    }
                    $changed = $changed || $removed->isNotEmpty() || $needsAssignment;
                }

                if ($changed) {
                    app(DashboardNotifier::class)->afterCommit();
                }
                return $changed;
            }, 3);
        } catch (\DomainException $error) {
            return back()->with('error', $error->getMessage());
        } catch (QueryException $error) {
            return back()->with('error', $this->planningDatabaseError($error));
        }

        return back()->with('success', $changed ? 'Tim planning berhasil diperbarui.' : 'Tidak ada perubahan tim planning.');
    }

    public function editPlanning(Request $request, DashboardNotifier $notifier)
    {
        $data = $request->validate([
            'line' => 'required|string|max:191',
            'shift' => 'required|string|max:191',
            'active_from' => 'required|date_format:Y-m-d',
            'expired_at' => 'required|date_format:Y-m-d|after_or_equal:active_from',
            'new_line' => 'required|string|max:191',
            'new_shift' => 'required|string|exists:shifts,id',
        ], ['new_shift.exists' => 'Shift tujuan tidak ditemukan. Muat ulang halaman Planning dan pilih shift kembali.']);

        $source = [
            'line_id' => $data['line'], 'shift_id' => $data['shift'],
            'active_from' => $data['active_from'], 'expired_at' => $data['expired_at'],
        ];
        $target = ['line_id' => $data['new_line'], 'shift_id' => $data['new_shift']];

        try {
            return DB::transaction(function () use ($request, $source, $target, $notifier) {
                $lines = Line::whereIn('id', [$source['line_id'], $target['line_id']])
                    ->orderBy('id')->lockForUpdate()->get()->keyBy('id');
                $sourceLine = $lines->get($source['line_id']);
                abort_if(!$sourceLine, 404, 'Line asal tidak ditemukan.');

                $destinationLine = $lines->get($target['line_id']);
                $origins = $request->user()->activeOriginIds();
                abort_unless(in_array($sourceLine->origin_id, $origins, true), 403);
                if ($destinationLine) {
                    abort_unless(in_array($destinationLine->origin_id, $origins, true), 403);
                }
                if (!$destinationLine || !$destinationLine->is_active) {
                    throw new \DomainException('Line tujuan tidak tersedia atau nonaktif.');
                }
                $destinationShift = $this->planningShiftForUpdate($target['shift_id']);
                $target['shift_id'] = $destinationShift->id;

                $roles = ['JP' => PicActive::class, 'MH' => MhActive::class];
                $operators = EmployeeActive::where($source)->lockForUpdate()->get();
                $sourceRoles = collect($roles)->map(fn ($model) => $model::where($source)->lockForUpdate()->get());
                abort_if($operators->isEmpty() && $sourceRoles->every(fn ($rows) => $rows->isEmpty()), 404,
                    'Planning tidak ditemukan. Muat ulang halaman untuk melihat planning terbaru.');

                if ($sourceLine->id === $destinationLine->id && $source['shift_id'] === $target['shift_id']) {
                    return response()->json(['status' => 'success', 'message' => 'Line dan shift planning tidak berubah.']);
                }

                $operatorIds = $operators->modelKeys();
                $jpIds = $sourceRoles['JP']->modelKeys();
                if (($operatorIds && Attendance::whereIn('employee_active_id', $operatorIds)->lockForUpdate()->first(['id']))
                    || ($jpIds && PicAttendance::whereIn('pic_active_id', $jpIds)->lockForUpdate()->first(['id']))) {
                    throw new \DomainException('Planning sudah memiliki riwayat absensi. Buat planning baru untuk memindahkan line atau shift.');
                }

                $employeeIds = $operators->pluck('employee_id')
                    ->concat($sourceRoles->flatMap(fn ($rows) => $rows->pluck('employee_id')))->all();
                $this->ensureActivePlanningEmployees($destinationLine, $employeeIds);

                $sourcePositions = $sourceLine->position()->get()->keyBy('id');
                $targetPositions = $destinationLine->position()->get()->keyBy('pos');
                $positionMap = [];

                foreach ($operators as $assignment) {
                    $number = $sourcePositions->get($assignment->pos_id)?->pos;
                    $targetPosition = $number === null ? null : $targetPositions->get($number);

                    if (!$targetPosition || in_array($targetPosition->id, $positionMap, true)) {
                        throw new \DomainException('Pos planning tidak sesuai atau terisi lebih dari satu operator. Periksa planning asal dan pos line tujuan!');
                    }

                    $positionMap[$assignment->id] = $targetPosition->id;
                }

                if ($sourceLine->id !== $destinationLine->id && $operators->isNotEmpty()) {
                    $numbers = $operators->mapWithKeys(fn ($row) => [$row->id => $sourcePositions->get($row->pos_id)->pos])->all();
                    if ($error = $this->planningSkillError($destinationLine, $operators->pluck('employee_id', 'id')->all(), $numbers)) {
                        throw new \DomainException($error);
                    }
                }

                if ($operators->isNotEmpty()) {
                    $conflict = EmployeeActive::findPositionConflict(
                        $destinationLine->id, $destinationShift, $source['active_from'], $source['expired_at'],
                        array_values($positionMap), $operatorIds
                    );

                    if ($conflict) {
                        throw new \DomainException($this->planningConflictMessage($conflict, $destinationShift));
                    }
                }

                foreach ($roles as $role => $model) {
                    $ids = $sourceRoles[$role]->modelKeys();
                    if ($ids === []) {
                        continue;
                    }

                    $occupied = $model::with('shift')->where('line_id', $destinationLine->id)
                        ->whereDate('active_from', '<=', $source['expired_at'])
                        ->whereDate('expired_at', '>=', $source['active_from'])
                        ->whereNotIn('id', $ids)->lockForUpdate()->get()
                        ->contains(fn ($assignment) => $assignment->shift?->overlaps($destinationShift));

                    if ($occupied) {
                        throw new \DomainException($role.' sudah terisi pada line tujuan dan waktu yang bertumpang tindih.');
                    }
                }

                foreach ($roles as $role => $model) {
                    if ($sourceRoles[$role]->isNotEmpty()) {
                        $model::whereKey($sourceRoles[$role]->modelKeys())->update($target);
                    }
                }

                foreach ($operators as $assignment) {
                    $assignment->update($target + ['pos_id' => $positionMap[$assignment->id]]);
                }

                $notifier->afterCommit();

                return response()->json(['status' => 'success', 'message' => 'Planning berhasil dipindahkan.']);
            }, 3);
        } catch (\DomainException $error) {
            return response()->json(['status' => 'error', 'message' => $error->getMessage()], 422);
        } catch (QueryException $error) {
            return response()->json(['status' => 'error', 'message' => $this->planningDatabaseError($error)], 500);
        }
    }

    private function planningConflictMessage(EmployeeActive $conflict, Shift $requestedShift): string
    {
        $conflict->loadMissing(['employee:id,name', 'pos:id,pos']);

        return sprintf(
            'Pos %s sudah diisi %s pada %s yang waktunya overlap dengan %s.',
            $conflict->pos?->pos ?? '-',
            $conflict->employee?->name ?? 'karyawan lain',
            $conflict->shift?->name ?? 'shift lain',
            $requestedShift->name
        );
    }

    public function getEmployees(Request $request)
    {
        $line = $request->line;

        // get total employee in spesific line
        $total = Line::select('total_emp')->where('name', $line)->first();
        if ($total->total_emp == null || $total->total_emp == 0 || !$total){
            return response()->json([
                'status' => 'error',
                'message' => 'Jumlah karyawan belum disetup pada line ' . $line . ' harap hubungi ITD!'
            ]);
        }

        return response()->json([
            'status' => 'success',
            'total' => $total->total_emp
        ]);
    }

    public function getPic(Request $request)
    {
        $shift = $request->shift;
        $line = $request->line;

        if(!$shift){
            return response()->json([
                'status' => 'error',
                'message' => 'belum memilih shift!'
            ]);
        }
        if(!$line){
            return response()->json([
                'status' => 'error',
                'message' => 'belum memilih line!'
            ]);
        }

        $pic = PicActive::select('employee_id')
                ->where('shift_id', $shift)
                ->where('line_id', $line)
                ->first();

        if(!$pic){
            return response()->json([
                'status' => 'error',
                'message' => 'belum memiliki pic!'
            ]);
        }

        return response()->json([
            'status' => 'success',
            'employee' => $pic->employee_id
        ]);
    }

    public function getSkillEmp(Request $request)
    {
        $skills = EmployeeSkill::with('skill')->where('employee_id', $request->employee)->get();
        if (!$skills) {
            return response()->json([
                'status' => 'error',
                'message' => 'Skill tidak ditemukan'
            ], 400);
        }

        return response()->json([
            'status' => 'success',
            'data' => $skills
        ], 200);
    }

    public function getSkillPos(Request $request)
    {
        $line = $request->line;
        $pos = $request->pos;
        $employee = $request->employee;

        if(!$line){
            return response()->json([
                'status' => 'warning',
                'message' => 'Pilih line!'
            ]);
        }

        if(!$employee || !$employee === '0' || $employee === null){
            return response()->json([
                'status' => 'warning',
                'message' => 'Pilih karyawan!'
            ]);
        }

        if(!$pos || $pos === '0' || $pos === null){
            return response()->json([
                'status' => 'warning',
                'message' => 'Pilih pos!'
            ]);
        }

        $skills = MinimumSkill::with('skill')
            ->where('line_id', $request->line)
            ->where('pos', $request->pos)
            ->get();

        if (!$skills) {
            return response()->json([
                'status' => 'error',
                'message' => 'Skill tidak ditemukan'
            ], 400);
        }

        return response()->json([
            'status' => 'success',
            'data' => $skills
        ], 200);
    }

    public function employeeEdit($id)
    {
        $employee = Employee::findOrFail($id);
        $skills = $employee->employeeSkill()->with('skill:id,name,level')->get();
        $nameSkills = Skill::where('origin_id', $employee->origin_id)
            ->select('name')->distinct()->orderBy('name')->get();

        return view('pages.website.editEmployee', compact('employee', 'skills', 'nameSkills'));
    }

    public function getSkill(Request $request)
    {
        $employeeId = $request->employeeId;

        $skills = EmployeeSkill::with('skill')->where('employee_id', $employeeId)->get();

        // get xAxis (skill Name)
        $skillsName = $skills->pluck('skill.name');
        $skillsLevel = $skills->pluck('skill.level');

        return response()->json([
            'status' => 'success',
            'x' => $skillsName,
            'y' => $skillsLevel
        ]);
    }

    public function employeeUpdate(Request $request,  $id)
    {
        $employeeOrigin = Employee::findOrFail($id)->origin_id;
        $skills = $request->skill_name ?? [];

        // count same value of input
        $nameCounts = array_count_values(array_map('strtoupper', $skills));

        // Check for duplicates
        $duplicates = [];
        foreach ($nameCounts as $value => $count) {
            if ($count > 1) {
                $duplicates[] = $value;
            }
        }

        // Check if there are duplicates
        if (!empty($duplicates)) {
            return redirect()->back()->with('error', 'Skill cant be same!');
        }

        $levels = $request->level;
        $arraySkill = [];

        if($skills !== null){
            // mapping each skill
            for ($i = 0; $i < count($skills); $i++) {
                if($skills[$i] == 0){
                    return redirect()->back()->with('warning', 'Belum input skill');
                }

                if($levels[$i] == 0){
                    return redirect()->back()->with('warning', 'Belum input level');
                }

                $skillId = Skill::select('id')->where('origin_id', $employeeOrigin)
                    ->where('name', $skills[$i])->where('level', $levels[$i])->first();
                if (!$skillId) {
                    return redirect()->back()->with('error', 'Skill atau level belum terdaftar!');
                }

                array_push($arraySkill, $skillId);
            }
        }

        $validatedData =  $request->validate([
            'name' => 'required|max:255|min:3',
            'npk' => 'required|max:6|min:6',
            'role' => 'required',
            'photo' => 'nullable|max:3072'
        ]);


        // get npk of user
        $currentNpk = Employee::where('id', $id)->first();
        if ($currentNpk->npk !== $validatedData['npk']){
            // npk exist
            $existingNpk = Employee::where('npk', $validatedData['npk'])->first();
            if ($existingNpk){
                return redirect()->back()->with('error', 'Npk sudah terdaftar!');
            }
        }


        if ($request->has('photo')) {
            $doc = $request->file('photo');
            $docName = time() . '-' . $validatedData['name'];
            $doc->move(public_path('uploads/doc'), $docName);

            //store doc name
            $validatedData['photo'] = $docName;
        }

        try {
            DB::beginTransaction();

            // insert into employee table
            $employee = Employee::findOrFail($id);
            $employee->update($validatedData);

            // insert into employee skill
            foreach ($arraySkill as $skill) {
                $employeeSkill = EmployeeSkill::where('employee_id', $employee->id)
                    ->where('skill_id', $skill->id)
                    ->first();

                if($skills !== null){
                    if ($employeeSkill) {
                        $employeeSkill->update([
                            'employee_id' => $employee->id,
                            'skill_id' => $skill->id,
                        ]);
                    } else {
                        EmployeeSkill::create([
                            'employee_id' => $employee->id,
                            'skill_id' => $skill->id,
                        ]);
                    }
                }
            }

            $existingSkills = EmployeeSkill::where('employee_id', $employee->id)->pluck('skill_id')->toArray();

            $skillsToDelete = array_diff($existingSkills, array_column($arraySkill, 'id'));

            EmployeeSkill::where('employee_id', $employee->id)->whereIn('skill_id', $skillsToDelete)->delete();

            DB::commit();
            return redirect()->to(url()->previous())->with('success', 'Karyawan berhasil diperbarui!');
        } catch (\Throwable $th) {
            DB::rollback();
            return redirect()->to(url()->previous())->with('error', $th->getMessage());
        }
    }

    public function employeeDetail($id)
    {
        // Mengambil data karyawan berdasarkan ID
        $employee = Employee::find($id);
        $skills = EmployeeSkill::where('employee_id', $id)->get();
        $allSkills = Skill::select('id', 'name', 'level')->get();
        $nameSkills = Skill::select('name')->groupBy('name')->get();

        // Mengirim data karyawan ke view edit
        return view('pages.website.detailEmployee', compact('employee', 'skills', 'allSkills', 'nameSkills'));
    }

    /**
     * Hapus SELURUH planning satu line pada satu periode — semua shift sekaligus.
     *
     * destroyPlanning() hanya menghapus satu kombinasi line+shift+periode, jadi
     * membersihkan satu line berarti mengulang langkah yang sama sebanyak shift
     * yang terisi.
     *
     * Dibatasi pada periode (active_from) yang sedang ditampilkan. Tanpa batas
     * itu, menghapus "satu line" akan ikut membuang planning minggu-minggu lain
     * yang tidak terlihat di layar.
     */
    public function destroyPlanningLine(Request $request)
    {
        $request->validate([
            'line' => 'required|string',
            'active_from' => 'required|array',
            'active_from.*' => 'required|date',
        ]);

        try {
            DB::beginTransaction();

            // Tiap shift bisa dibuat terpisah dengan active_from sendiri, jadi
            // periodenya diterima sebagai daftar, bukan satu tanggal.
            $kriteria = fn($q) => $q
                ->where('line_id', $request->line)
                ->whereIn('active_from', $request->active_from);

            if ($this->planningHasAttendance($kriteria)) {
                DB::rollBack();

                return redirect()->back()->with('error', 'Planning sudah memiliki riwayat absensi dan tidak dapat dihapus.');
            }

            $jumlahOperator = EmployeeActive::where($kriteria)->count();

            if ($jumlahOperator === 0 && ! PicActive::where($kriteria)->exists() && ! MhActive::where($kriteria)->exists()) {
                DB::rollBack();

                return redirect()->to(url()->previous())
                    ->with('error', 'Tidak ada planning pada line ini untuk periode tersebut.');
            }

            EmployeeActive::where($kriteria)->delete();

            PicActive::where($kriteria)->delete();
            MhActive::where($kriteria)->delete();

            app(DashboardNotifier::class)->afterCommit();
            DB::commit();

            return redirect()->to(url()->previous())
                ->with('success', "Planning line dihapus ({$jumlahOperator} penempatan operator).");
        } catch (\Throwable $th) {
            DB::rollBack();

            return redirect()->to(url()->previous())
                ->with('error', 'Gagal menghapus planning line: ' . $th->getMessage());
        }
    }

    public function destroyPlanning(Request $request)
    {
        $request->validate([
            'line' => 'required|string',
            'shift' => 'required|string',
            'active_from' => 'required|date',
        ]);

        try {
            DB::beginTransaction();

            $criteria = fn ($query) => $query->where('line_id', $request->line)->where('shift_id', $request->shift)
                ->where('active_from', $request->active_from);
            if ($this->planningHasAttendance($criteria)) {
                DB::rollBack();

                return redirect()->back()->with('error', 'Planning sudah memiliki riwayat absensi dan tidak dapat dihapus.');
            }

            foreach ([EmployeeActive::class, PicActive::class, MhActive::class] as $model) {
                $model::where($criteria)->delete();
            }

            app(DashboardNotifier::class)->afterCommit();
            DB::commit();
            return redirect()->to(url()->previous())->with('success', 'Planning deleted successfully!');
        } catch (\Throwable $th) {
            DB::rollback();
            return redirect()->to(url()->previous())->with('error', $th->getMessage());
        }
    }

    private function planningHasAttendance(\Closure $scope): bool
    {
        return EmployeeActive::where($scope)->whereHas('attendance')->exists()
            || PicActive::where($scope)->whereHas('attendance')->exists();
    }

    public function updateMasterStatus(Request $request, $id, DashboardNotifier $notifier)
    {
        $request->validate(['is_active' => 'required|boolean']);
        $employee = Employee::whereIn('origin_id', $request->user()->activeOriginIds())->findOrFail($id);
        $active = $request->boolean('is_active');
        $employee->update(['status' => $active ? 'active' : 'inactive']);
        $notifier->afterCommit();

        return back()->with('success', $active ? 'Karyawan diaktifkan.' : 'Karyawan dinonaktifkan. Riwayat tetap tersimpan.');
    }

    public function destroyEmployee(Request $request, $id)
    {
        return DB::transaction(function () use ($request, $id) {
            $employee = Employee::whereIn('origin_id', $request->user()->activeOriginIds())->lockForUpdate()->findOrFail($id);
            foreach ([
                'employee_active' => ['employee_id'], 'pic_active' => ['employee_id'], 'mh_active' => ['employee_id'],
                'employee_skills' => ['employee_id'], 'pivots' => ['supervisor_id', 'first_pic_id', 'second_pic_id'],
                'henkaten_man' => ['employee_before_id', 'employee_after_id'],
                'troubleshoots' => ['done_by', 'employee_before_id', 'employee_after_id', 'pic_before_id', 'pic_after_id'],
            ] as $table => $columns) {
                foreach ($columns as $column) {
                    if (DB::table($table)->where($column, $employee->id)->exists()) {
                        return back()->with('error', 'Karyawan masih memiliki data terkait. Nonaktifkan karyawan untuk menyimpan riwayat.');
                    }
                }
            }

            $employee->delete();

            return back()->with('success', 'Karyawan berhasil dihapus.');
        }, 3);
    }
}
