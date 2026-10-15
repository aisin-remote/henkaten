<?php

namespace Tests\Feature;

use App\Models\Attendance;
use App\Models\Employee;
use App\Models\EmployeeActive;
use App\Models\Line;
use App\Models\Origin;
use App\Models\Position;
use App\Models\Shift;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class OperatorAttendanceTest extends TestCase
{
    use RefreshDatabase;

    private EmployeeActive $planning;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow('2026-10-15 07:32:00');

        $origin = Origin::create(['name' => 'DC']);
        $line = Line::create([
            'name' => 'MA001',
            'origin_id' => $origin->id,
            'status_man' => 'running',
            'status_method' => 'running',
            'status_machine' => 'running',
            'status_material' => 'running',
            'photo' => 'line.png',
            'total_emp' => 2,
        ]);
        $shift = Shift::create([
            'name' => 'Shift 1',
            'time_start' => '06:00:00',
            'time_end' => '14:15:00',
        ]);
        $position = Position::create(['line_id' => $line->id, 'pos' => '1']);
        $employee = Employee::create([
            'name' => 'Operator Test',
            'npk' => '003067',
            'role' => 'Operator',
            'status' => 'active',
            'photo' => 'operator.png',
            'origin_id' => $origin->id,
        ]);

        $this->planning = EmployeeActive::create([
            'employee_id' => $employee->id,
            'shift_id' => $shift->id,
            'line_id' => $line->id,
            'pos' => '1',
            'pos_id' => $position->id,
            'active_from' => '2026-10-15',
            'expired_at' => '2026-10-15',
        ]);

        $this->actingAs(User::create([
            'name' => 'Admin Test',
            'npk' => '999999',
            'role' => 'SPV',
            'password' => bcrypt('rahasia'),
            'origin_id' => $origin->id,
        ]));
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_operator_yang_belum_hadir_bisa_ditandai_hadir(): void
    {
        $this->getJson(route('attendance.store', ['npk' => '003067']))
            ->assertOk()
            ->assertJson(['status' => 'success']);

        $this->assertDatabaseHas('attendance', [
            'employee_active_id' => $this->planning->id,
            'time_in' => '07:32:00',
            'time_out' => null,
        ]);
    }

    public function test_operator_yang_sudah_pulang_bisa_ditandai_hadir_lagi(): void
    {
        $attendance = Attendance::create([
            'employee_active_id' => $this->planning->id,
            'time_in' => '06:10:00',
            'time_out' => '07:00:00',
        ]);

        $this->getJson(route('attendance.store', ['npk' => '003067']))
            ->assertOk()
            ->assertJson(['status' => 'success']);

        $this->assertDatabaseHas('attendance', [
            'id' => $attendance->id,
            'time_out' => null,
        ]);
    }

    public function test_tandai_hadir_mengikuti_planning_operator_yang_diklik(): void
    {
        $line = $this->planning->line;
        $position = Position::create(['line_id' => $line->id, 'pos' => '2']);
        $planningYangDiklik = EmployeeActive::create([
            'employee_id' => $this->planning->employee_id,
            'shift_id' => $this->planning->shift_id,
            'line_id' => $line->id,
            'pos' => '2',
            'pos_id' => $position->id,
            'active_from' => '2026-10-15',
            'expired_at' => '2026-10-15',
        ]);

        $this->getJson(route('attendance.store', [
            'npk' => '003067',
            'active_id' => $planningYangDiklik->id,
        ]))->assertOk()->assertJson(['status' => 'success']);

        $this->assertDatabaseMissing('attendance', ['employee_active_id' => $this->planning->id]);
        $this->assertDatabaseHas('attendance', ['employee_active_id' => $planningYangDiklik->id]);
    }
}
