<?php

namespace Database\Seeders;

use App\Models\Approval;
use App\Models\Attendance;
use App\Models\Employee;
use App\Models\EmployeeActive;
use App\Models\Henkaten;
use App\Models\HenkatenManagement;
use App\Models\HenkatenManPeriod;
use App\Models\Line;
use App\Models\Machine;
use App\Models\MhActive;
use App\Models\Origin;
use App\Models\PicActive;
use App\Models\PicAttendance;
use App\Models\Pivot;
use App\Models\Shift;
use App\Models\Theme;
use App\Models\Troubleshoot;
use App\Models\Yell;
use App\Services\HenkatenNumber;
use App\Services\LineStatusService;
use Carbon\Carbon;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class DevOperationalSeeder extends Seeder
{
    public function run(): void
    {
        $origins = Origin::whereIn('name', OriginSeeder::DEFAULT_ORIGINS)
            ->orderBy('name')
            ->get()
            ->keyBy('name');

        $shifts = Shift::all()->keyBy('name');
        $shift1 = $shifts->get('Shift 1');
        $shift2 = $shifts->get('Shift 2');
        $shift3 = $shifts->get('Shift 3');

        if ($origins->isEmpty() || ! $shift1 || ! $shift2 || ! $shift3) {
            $this->command?->warn('Origin atau Shift belum tersedia. Jalankan OriginSeeder dan ShiftSeeder terlebih dahulu.');

            return;
        }

        $now = Carbon::now();
        $currentShift = Shift::currentProductionAt($now) ?? $shift1;
        $otherShift = $currentShift->id === $shift1->id ? $shift2 : $shift1;
        $prevShiftForCurrent = match ($currentShift->name) {
            'Shift 1' => $shift2,
            'Shift 2' => $shift3,
            default => $shift1,
        };

        $thisWeekStart = $now->copy()->startOfWeek(Carbon::MONDAY)->toDateString();
        $thisWeekEnd = $now->copy()->endOfWeek(Carbon::SUNDAY)->toDateString();
        $prevWeekStart = $now->copy()->subWeek()->startOfWeek(Carbon::MONDAY)->toDateString();
        $prevWeekEnd = $now->copy()->subWeek()->endOfWeek(Carbon::SUNDAY)->toDateString();

        $theme = Theme::first();
        $yellToday = Yell::forCalendarDate($now)->first() ?? Yell::first();
        $lineStatusService = app(LineStatusService::class);

        foreach (OriginSeeder::DEFAULT_ORIGINS as $originName) {
            $origin = $origins->get($originName);
            if (! $origin) {
                continue;
            }

            $lines = Line::where('origin_id', $origin->id)->orderBy('name')->get();
            if ($lines->isEmpty()) {
                continue;
            }

            $employees = Employee::where('origin_id', $origin->id)->orderBy('npk')->get();
            $spv = $employees->firstWhere('role', 'SPV');
            $leader = $employees->firstWhere('role', 'Leader');
            $jps = $employees->where('role', 'JP')->values();
            $operators = $employees->where('role', 'Operator')->values();

            // 1. Briefing harian (pivots)
            Pivot::updateOrCreate(
                [
                    'origin_id' => $origin->id,
                    'active_date' => $now->toDateString(),
                ],
                [
                    'theme_id' => $theme?->id,
                    'yell_id' => $yellToday?->id,
                    'supervisor_id' => $spv?->id,
                    'first_pic_id' => $jps->get(0)?->id ?? $leader?->id,
                    'second_pic_id' => $jps->get(1)?->id ?? $leader?->id,
                ]
            );

            // 2. Planning minggu lalu & minggu ini (operator + JP + MH)
            $line1 = $lines->get(0);
            $line2 = $lines->get(1);

            if ($line1) {
                $positions1 = $line1->position()->orderBy('pos')->get()->values();
                $line1Ops = $operators->take(4)->values();

                $this->seedPlanningAndAttendance(
                    line: $line1,
                    positions: $positions1,
                    operators: $line1Ops,
                    jp: $jps->get(0),
                    mh: $operators->get(5),
                    currentShift: $currentShift,
                    prevShift: $prevShiftForCurrent,
                    thisWeekStart: $thisWeekStart,
                    thisWeekEnd: $thisWeekEnd,
                    prevWeekStart: $prevWeekStart,
                    prevWeekEnd: $prevWeekEnd,
                    leaveLastUnscanned: true,
                    now: $now
                );
            }

            if ($line2 && $operators->count() >= 5) {
                $positions2 = $line2->position()->orderBy('pos')->get()->values();
                $line2Ops = $operators->slice(4, 2)->values();

                $this->seedPlanningAndAttendance(
                    line: $line2,
                    positions: $positions2,
                    operators: $line2Ops,
                    jp: $jps->get(1),
                    mh: null,
                    currentShift: $otherShift,
                    prevShift: $shift3,
                    thisWeekStart: $thisWeekStart,
                    thisWeekEnd: $thisWeekEnd,
                    prevWeekStart: $prevWeekStart,
                    prevWeekEnd: $prevWeekEnd,
                    leaveLastUnscanned: false,
                    now: $now
                );
            }

            // 3. Sample kasus Henkaten (idempoten: hanya dibuat jika origin belum punya kasus sama sekali)
            $hasIncidents = Henkaten::whereHas('line', fn ($q) => $q->where('origin_id', $origin->id))->exists();
            if (! $hasIncidents && $line1) {
                DB::transaction(fn () => $this->seedIncidentsForOrigin($origin, $line1, $currentShift, $employees, $now));
            }

            // 4. Sinkronkan status 4M line dari kasus aktif (sekaligus mengisi line_status_events lewat Observer)
            foreach ($lines as $line) {
                $lineStatusService->syncAll($line, 'running', $now);
                $line->save();
            }
        }
    }

    private function seedPlanningAndAttendance(
        Line $line,
        $positions,
        $operators,
        ?Employee $jp,
        ?Employee $mh,
        Shift $currentShift,
        Shift $prevShift,
        string $thisWeekStart,
        string $thisWeekEnd,
        string $prevWeekStart,
        string $prevWeekEnd,
        bool $leaveLastUnscanned,
        Carbon $now
    ): void {
        $weeks = [
            [$prevWeekStart, $prevWeekEnd, $prevShift, false],
            [$thisWeekStart, $thisWeekEnd, $currentShift, true],
        ];

        $scanTime = $now->copy()->format('H:i:s');

        foreach ($weeks as [$from, $to, $shift, $withAttendance]) {
            foreach ($operators as $idx => $operator) {
                $pos = $positions->get($idx);
                if (! $pos) {
                    continue;
                }

                $assignment = EmployeeActive::firstOrCreate(
                    [
                        'employee_id' => $operator->id,
                        'line_id' => $line->id,
                        'shift_id' => $shift->id,
                        'pos_id' => $pos->id,
                        'active_from' => $from,
                        'expired_at' => $to,
                    ]
                );

                // Tandai hadir pada shift berjalan, sisakan 1 operator belum scan di line pertama
                $shouldSkipScan = $leaveLastUnscanned && $idx === $operators->count() - 1;
                if ($withAttendance && ! $shouldSkipScan) {
                    $alreadyScanned = Attendance::where('employee_active_id', $assignment->id)
                        ->whereDate('created_at', $now->toDateString())
                        ->exists();

                    if (! $alreadyScanned) {
                        Attendance::create([
                            'employee_active_id' => $assignment->id,
                            'time_in' => $scanTime,
                            'time_out' => null,
                            'created_at' => $now->copy()->startOfDay()->setTimeFromTimeString($scanTime),
                        ]);
                    }
                }
            }

            if ($jp) {
                $picActive = PicActive::firstOrCreate([
                    'employee_id' => $jp->id,
                    'line_id' => $line->id,
                    'shift_id' => $shift->id,
                    'active_from' => $from,
                    'expired_at' => $to,
                ]);

                if ($withAttendance) {
                    $picAlreadyScanned = PicAttendance::where('pic_active_id', $picActive->id)
                        ->whereDate('created_at', $now->toDateString())
                        ->exists();

                    if (! $picAlreadyScanned) {
                        PicAttendance::create([
                            'pic_active_id' => $picActive->id,
                            'time_in' => $scanTime,
                            'time_out' => null,
                            'created_at' => $now->copy()->startOfDay()->setTimeFromTimeString($scanTime),
                        ]);
                    }
                }
            }

            if ($mh) {
                MhActive::firstOrCreate([
                    'employee_id' => $mh->id,
                    'line_id' => $line->id,
                    'shift_id' => $shift->id,
                    'active_from' => $from,
                    'expired_at' => $to,
                ]);
            }
        }
    }

    private function seedIncidentsForOrigin(
        Origin $origin,
        Line $line,
        Shift $shift,
        $employees,
        Carbon $now
    ): void {
        $mgmt = HenkatenManagement::where('origin_id', $origin->id)->get()->groupBy('4M');
        $machines = Machine::where('line_id', $line->id)->orderBy('code')->get();
        $machine1 = $machines->get(0);
        $machine2 = $machines->get(1) ?? $machine1;

        $jp = $employees->firstWhere('role', 'JP');
        $leader = $employees->firstWhere('role', 'Leader');
        $spv = $employees->firstWhere('role', 'SPV');
        $operators = $employees->where('role', 'Operator')->values();

        if ($origin->name === 'DC') {
            // 1. Kasus MACHINE stop — belum ditangani (muncul berkedip merah di peta ISO + antrean JP/LDR)
            $this->createCase(
                line: $line,
                shift: $shift,
                type4M: 'machine',
                planType: 'unplanned',
                status: 'stop',
                category: 'Productivity Issue',
                abnormality: 'Sensor ejector tidak terbaca',
                mgmt: $mgmt->get('machine')?->first(),
                machine: $machine1,
                date: $now->copy()->subMinutes(25),
                isDone: '0'
            );

            // 2. Kasus METHOD henkaten — sudah troubleshoot, menunggu approval LDR
            $case2 = $this->createCase(
                line: $line,
                shift: $shift,
                type4M: 'method',
                planType: 'planned',
                status: 'henkaten',
                category: 'Other',
                categories: ['Quality Issue'],
                abnormality: 'Penyesuaian parameter suhu mold sementara',
                mgmt: $mgmt->get('method')?->first(),
                machine: null,
                date: $now->copy()->subHours(2),
                isDone: '0'
            );
            $this->attachTroubleshoot($case2, 'Verifikasi first piece OK sesuai standar WI terbaru.', $jp);

            // 3. Kasus MATERIAL henkaten — troubleshoot + LDR signed, menunggu SPV
            $case3 = $this->createCase(
                line: $line,
                shift: $shift,
                type4M: 'material',
                planType: 'planned',
                status: 'henkaten',
                category: 'Cost Issue',
                abnormality: 'Penggunaan lot material cadangan dari supplier B',
                mgmt: $mgmt->get('material')?->first(),
                machine: null,
                date: $now->copy()->subHours(4),
                isDone: '1'
            );
            $this->attachTroubleshoot($case3, 'Sampling 5 pcs dimensi & visual OK.', $jp);
            Approval::create([
                'henkaten_id' => $case3->id,
                'ldr' => "Leader {$origin->name}",
                'status' => 'Leader',
            ]);

            // 4. Kasus MAN henkaten dengan periode — troubleshoot + LDR + SPV signed, menunggu MGR
            $case4 = $this->createCase(
                line: $line,
                shift: $shift,
                type4M: 'man',
                planType: 'unplanned',
                status: 'henkaten',
                category: 'Safety Issue',
                abnormality: 'Penggantian operator pos 1 sementara karena izin',
                mgmt: $mgmt->get('man')?->first(),
                machine: null,
                date: $now->copy()->subHours(3),
                isDone: '1'
            );
            HenkatenManPeriod::create([
                'henkaten_id' => $case4->id,
                'starts_at' => $now->copy()->subHours(3),
                'expected_end_at' => $now->copy()->addHours(3),
                'ended_at' => null,
            ]);
            Troubleshoot::create([
                'henkaten_id' => $case4->id,
                'troubleshoot' => 'Digantikan oleh operator backup yang sudah bersertifikasi.',
                'employee_before_id' => $operators->get(0)?->id,
                'employee_after_id' => $operators->get(4)?->id,
                'result_check' => 'ok',
                'pic_safety' => $leader?->name ?? "Leader {$origin->name}",
                'inspection_report' => 'no need',
                'before_treatment' => 'ok',
                'after_treatment' => 'ok',
                'pic_quality' => $jp?->name ?? "JP {$origin->name}",
                'done_by' => $jp?->id,
            ]);
            Approval::create([
                'henkaten_id' => $case4->id,
                'ldr' => "Leader {$origin->name}",
                'spv' => "Supervisor {$origin->name}",
                'status' => 'Supervisor',
            ]);

            // 5. Kasus MACHINE selesai kemarin (sama persis dengan abnormality #1 untuk demo fitur "Berulang di Line")
            $case5 = $this->createCase(
                line: $line,
                shift: $shift,
                type4M: 'machine',
                planType: 'unplanned',
                status: 'henkaten',
                category: 'Productivity Issue',
                abnormality: 'Sensor ejector tidak terbaca',
                mgmt: $mgmt->get('machine')?->first(),
                machine: $machine2,
                date: $now->copy()->subDay()->setHour(9),
                isDone: '1'
            );
            $this->attachTroubleshoot($case5, 'Bersihkan konektor sensor & kalibrasi ulang jarak deteksi.', $jp);
            Approval::create([
                'henkaten_id' => $case5->id,
                'ldr' => "Leader {$origin->name}",
                'spv' => "Supervisor {$origin->name}",
                'mgr' => "Manager {$origin->name}",
                'status' => 'Manager',
            ]);

            return;
        }

        // Origin lainnya (MA, ASSY, ELECTRIC): 1 kasus MACHINE terbuka + 1 kasus METHOD selesai
        $this->createCase(
            line: $line,
            shift: $shift,
            type4M: 'machine',
            planType: 'unplanned',
            status: 'henkaten',
            category: 'Productivity Issue',
            abnormality: "Pengecekan tekanan udara & sensor di {$line->name}",
            mgmt: $mgmt->get('machine')?->first(),
            machine: $machine1,
            date: $now->copy()->subMinutes(40),
            isDone: '0'
        );

        $doneCase = $this->createCase(
            line: $line,
            shift: $shift,
            type4M: 'method',
            planType: 'planned',
            status: 'henkaten',
            category: 'Other',
            categories: ['Quality Issue'],
            abnormality: "Verifikasi WI revisi terbaru di {$line->name}",
            mgmt: $mgmt->get('method')?->first(),
            machine: null,
            date: $now->copy()->subDay()->setHour(10),
            isDone: '1'
        );
        $this->attachTroubleshoot($doneCase, 'Sosialisasi briefing awal shift & pengecekan sample OK.', $jp);
        Approval::create([
            'henkaten_id' => $doneCase->id,
            'ldr' => "Leader {$origin->name}",
            'spv' => "Supervisor {$origin->name}",
            'mgr' => "Manager {$origin->name}",
            'status' => 'Manager',
        ]);
    }

    private function createCase(
        Line $line,
        Shift $shift,
        string $type4M,
        string $planType,
        string $status,
        string $category,
        string $abnormality,
        ?HenkatenManagement $mgmt,
        ?Machine $machine,
        Carbon $date,
        string $isDone,
        ?array $categories = null
    ): Henkaten {
        $tables = $mgmt
            ? [[
                'id' => $mgmt->id,
                'table_no' => $mgmt->table_no,
                'henkaten_item' => $mgmt->henkaten_item,
            ]]
            : null;

        $incident = new Henkaten([
            'type' => $planType,
            '4M' => $type4M,
            'status' => $status,
            'shift_id' => $shift->id,
            'line_id' => $line->id,
            'category' => $category,
            'categories' => $categories ?? [$category],
            'henkaten_management_id' => $mgmt?->id,
            'henkaten_tables' => $tables,
            'abnormality' => $abnormality,
            'start_date' => $date->toDateString(),
            'end_date' => $date->toDateString(),
            'date' => $date,
            'is_done' => $isDone,
        ]);
        $incident->created_at = $date;
        $incident->updated_at = $date;
        $incident->save();

        $incident->setRelation('line', $line);
        HenkatenNumber::assign($incident, $machine);

        return $incident;
    }

    private function attachTroubleshoot(Henkaten $incident, string $note, ?Employee $employee): void
    {
        $picName = $employee?->name ?? 'PIC';

        Troubleshoot::create([
            'henkaten_id' => $incident->id,
            'troubleshoot' => $note,
            'result_check' => 'ok',
            'pic_safety' => $picName,
            'inspection_report' => 'no need',
            'before_treatment' => 'ng',
            'after_treatment' => 'ok',
            'pic_quality' => $picName,
            'done_by' => $employee?->id,
        ]);
    }
}
