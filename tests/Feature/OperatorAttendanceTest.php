<?php

namespace Tests\Feature;

use App\Models\Attendance;
use App\Models\Employee;
use App\Models\EmployeeActive;
use App\Models\Line;
use App\Models\Origin;
use App\Models\PicActive;
use App\Models\PicAttendance;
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

    public function test_live_map_refreshes_both_views_on_check_in_and_check_out(): void
    {
        $line = $this->planning->line;
        Position::findOrFail($this->planning->pos_id)->update(['left' => 80, 'top' => 50]);
        $line->update(['photo' => 'AS1.png']);
        $url = route('line.map.live', $line).'?arah=1';
        $before = $this->getJson($url)->assertOk();
        $this->assertStringNotContainsString('Operator Test', $before->json('iso'));
        $this->assertStringContainsString('data-station="unscanned"', $before->json('iso'));
        $this->getJson(route('attendance.store', ['npk' => '003067']))->assertJsonPath('status', 'success');
        $during = $this->getJson($url.'&scene='.$before->json('scene'))->assertOk();
        $this->assertStringContainsString('Operator Test', $during->json('iso'));
        $this->assertStringContainsString('data-station="present"', $during->json('iso'));
        $this->assertStringContainsString('Operator Test', $during->json('pins'));
        $this->assertStringContainsString('Hadir', $during->json('people'));
        $this->getJson(route('attendance.rollback', ['id' => Attendance::sole()->id, 'status' => 'Pulang']))
            ->assertJsonPath('status', 'success');
        $after = $this->getJson($url.'&scene='.$during->json('scene'))->assertOk();
        $this->assertStringNotContainsString('Operator Test', $after->json('iso'));
        $this->assertStringContainsString('data-station="left"', $after->json('iso'));
        $this->assertStringNotContainsString('Operator Test', $after->json('pins'));
        $this->assertStringContainsString('Pulang', $after->json('people'));
    }

    public function test_empty_positions_follow_the_master_and_invalidate_rotated_views(): void
    {
        $line = $this->planning->line;
        $line->update(['photo' => 'AS1.png']);
        $url = route('line.map.live', $line).'?arah=2';
        $initial = $this->getJson($url)->assertOk();
        $this->assertStringContainsString('Tanpa koordinat', $initial->json('iso'));
        $empty = $line->position()->create(['pos' => 'A7', 'left' => 100, 'top' => 85]);
        $next = $this->getJson($url.'&scene='.$initial->json('scene'))->assertOk();
        $this->assertStringContainsString('data-station="empty" data-pos="A7"', $next->json('iso'));
        $this->assertStringNotContainsString('class="iso-man"', $next->json('iso'));
        $empty->update(['left' => 115]);
        $this->getJson($url.'&scene='.$next->json('scene'))->assertOk()->assertJsonStructure(['iso']);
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

    /** @dataProvider nightShifts */
    public function test_midnight_keeps_the_same_planning_and_attendance_record(string $shiftName, string $startsAt): void
    {
        $night = Shift::create(['name' => $shiftName, 'time_start' => $startsAt, 'time_end' => '06:00:00']);
        $this->planning->update(['shift_id' => $night->id, 'active_from' => '2026-10-12', 'expired_at' => '2026-10-18']);
        $nextWeek = $this->planning->replicate();
        $nextWeek->forceFill(['active_from' => '2026-10-19', 'expired_at' => '2026-10-25'])->save();

        Carbon::setTestNow('2026-10-18 23:50:00');
        $scan = route('attendance.store', ['npk' => '003067']);
        $this->getJson($scan)->assertJsonPath('status', 'success');
        $record = Attendance::sole();

        Carbon::setTestNow('2026-10-19 00:10:00');
        $this->getJson($scan)->assertJsonPath('status', 'error')->assertJsonPath('message', 'Karyawan npk 003067 sudah absen!');
        $this->get(route('attendance.index', $this->planning->line->origin_id))->assertOk()
            ->assertSeeText('23:50')->assertSee('data-id="'.$record->id.'"', false)
            ->assertDontSee('data-active-id="'.$nextWeek->id.'"', false);
        $this->get(route('dashboard.line', ['lineId' => $this->planning->line_id, 'originId' => $this->planning->line->origin_id]))
            ->assertOk()->assertViewHas('attendance', fn ($records) => $records->sole()->id === $record->id);

        $this->getJson(route('attendance.rollback', ['id' => $record->id, 'status' => 'Pulang']))->assertJsonPath('status', 'success');
        $this->assertSame('00:10:00', $record->fresh()->time_out);
        $this->getJson($scan)->assertJsonPath('status', 'success');
        $this->assertNull($record->fresh()->time_out);
        $this->assertDatabaseCount('attendance', 1);

        Carbon::setTestNow('2026-10-19 23:50:00');
        $this->getJson($scan)->assertJsonPath('status', 'success');
        $this->assertDatabaseHas('attendance', ['employee_active_id' => $nextWeek->id, 'time_in' => '23:50:00']);
        $this->assertDatabaseCount('attendance', 2);
    }

    public static function nightShifts(): array
    {
        return [['Shift 3', '22:16:00'], ['Shift 3 Long', '18:30:00']];
    }

    public function test_jp_first_scan_after_midnight_uses_the_previous_day_planning(): void
    {
        $night = Shift::create(['name' => 'Shift 3', 'time_start' => '22:16:00', 'time_end' => '06:00:00']);
        $employee = $this->planning->employee;
        $employee->update(['role' => 'JP']);
        $plan = PicActive::create([
            'employee_id' => $employee->id, 'line_id' => $this->planning->line_id, 'shift_id' => $night->id,
            'active_from' => '2026-10-12', 'expired_at' => '2026-10-18',
        ]);
        $secondLine = $this->planning->line->replicate(['id']);
        $secondLine->name = 'MA002';
        $secondLine->save();
        $otherPlan = $plan->replicate();
        $otherPlan->line_id = $secondLine->id;
        $otherPlan->save();

        $scan = fn (PicActive $assignment) => route('attendance.store', ['npk' => $employee->npk, 'active_id' => $assignment->id]);
        Carbon::setTestNow('2026-10-18 23:50:00');
        $this->getJson($scan($plan))->assertJsonPath('status', 'success');
        Carbon::setTestNow('2026-10-19 00:10:00');
        $this->getJson($scan($otherPlan))->assertJsonPath('status', 'error');
        $this->assertSame($plan->id, PicAttendance::sole()->pic_active_id);
        $this->get(route('attendance.index', $employee->origin_id))->assertOk()->assertSeeText('23:50');

        PicAttendance::sole()->delete();
        $this->getJson($scan($plan))->assertJsonPath('status', 'success');
        $this->assertSame($plan->id, PicAttendance::sole()->pic_active_id);
        $this->get(route('attendance.index', $employee->origin_id))->assertOk()->assertSeeText('00:10');
    }
}
