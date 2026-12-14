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
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AttendanceHistoryTest extends TestCase
{
    use RefreshDatabase;

    private Origin $origin;

    private Line $line;

    private Line $secondLine;

    private Shift $day;

    private Shift $night;

    private EmployeeActive $operator;

    private EmployeeActive $nightOperator;

    private PicActive $pic;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(\Carbon\Carbon::parse('2026-11-23 08:00:00'));
        $this->origin = Origin::create(['name' => 'DC']);
        $this->line = $this->line('DCAA01', $this->origin);
        $this->secondLine = $this->line('DCAA02', $this->origin);
        $this->day = Shift::create(['name' => 'Shift 1', 'time_start' => '06:00:00', 'time_end' => '14:15:00']);
        $this->night = Shift::create(['name' => 'Shift 3', 'time_start' => '22:00:00', 'time_end' => '06:00:00']);
        $this->operator = $this->operator('Rama Eka', '003067', $this->day, '1');
        $this->operator('Belum Scan', '002950', $this->day, '2');
        $this->nightOperator = $this->operator('Operator Malam', '003077', $this->night, '1');
        $this->pic = PicActive::create([
            'employee_id' => $this->employee('JP Dua Line', '000123', 'JP')->id,
            'line_id' => $this->line->id, 'shift_id' => $this->day->id,
            'active_from' => '2026-11-16', 'expired_at' => '2026-11-22',
        ]);
        $secondPic = $this->pic->replicate();
        $secondPic->line_id = $this->secondLine->id;
        $secondPic->save();
        Attendance::create(['employee_active_id' => $this->operator->id, 'time_in' => '06:10:00',
            'time_out' => '14:15:00', 'created_at' => '2026-11-20 06:10:00']);
        Attendance::create(['employee_active_id' => $this->nightOperator->id, 'time_in' => '23:10:00',
            'created_at' => '2026-11-20 23:10:00']);
        Attendance::create(['employee_active_id' => $this->nightOperator->id, 'time_in' => '01:10:00',
            'time_out' => '06:00:00', 'created_at' => '2026-11-21 01:10:00']);
        PicAttendance::create(['pic_active_id' => $this->pic->id, 'time_in' => '06:02:00', 'created_at' => '2026-11-20 06:02:00']);
        $this->actingAs(User::create(['name' => 'Supervisor', 'npk' => '111100', 'role' => 'SPV',
            'password' => bcrypt('test'), 'origin_id' => $this->origin->id]));
    }

    public function test_history_includes_expired_planning_attended_and_unscanned_people_without_mutations(): void
    {
        $this->get($this->url())->assertOk()->assertSeeText('Riwayat attendance')
            ->assertSeeText('003067')->assertSeeText('Rama Eka')->assertSeeText('Belum Scan')
            ->assertSeeText('06:10')->assertSeeText('14:15')
            ->assertViewHas('historySummary', ['scheduled' => 4, 'present' => 3, 'not_scanned' => 1, 'checked_out' => 2])
            ->assertViewHas('historyRows', fn ($rows) => $rows->total() === 4);
        $this->assertDatabaseCount('attendance', 3);
        $this->assertDatabaseCount('pic_attendance', 1);
    }

    public function test_overnight_scans_are_merged_under_the_shift_start_date(): void
    {
        $this->get($this->url(['shift' => $this->night->id]))->assertOk()
            ->assertViewHas('historyRows', function ($rows) {
                $row = $rows->sole();

                return $row->date === '2026-11-20' && $row->time_in === '23:10'
                    && $row->time_out === '06:00' && $row->status === 'checked_out';
            });
        $this->get($this->url(['date' => '2026-11-21', 'shift' => $this->night->id]))->assertOk()
            ->assertViewHas('historyRows', fn ($rows) => $rows->sole()->status === 'not_scanned');
    }

    public function test_jp_covering_two_lines_is_counted_once_and_filterable_by_either_line(): void
    {
        $this->get($this->url(['line' => $this->secondLine->id]))->assertOk()
            ->assertViewHas('historyRows', fn ($rows) => $rows->total() === 1
                && $rows->sole()->role === 'PIC / JP' && $rows->sole()->status === 'present'
                && $rows->sole()->line_name === 'DCAA01, DCAA02');
    }

    public function test_monday_midnight_scan_using_new_planning_is_still_visible_on_sunday_night(): void
    {
        $monday = $this->nightOperator->replicate();
        $monday->active_from = '2026-11-23';
        $monday->expired_at = '2026-11-29';
        $monday->save();
        Attendance::create(['employee_active_id' => $monday->id, 'time_in' => '01:00:00', 'created_at' => '2026-11-23 01:00:00']);
        $this->get($this->url(['date' => '2026-11-22', 'shift' => $this->night->id]))->assertOk()
            ->assertViewHas('historyRows', fn ($rows) => $rows->total() === 1 && $rows->sole()->time_in === '01:00'
                && $rows->sole()->status === 'present');
    }

    public function test_filters_search_and_show_all_use_the_selected_historical_day(): void
    {
        $this->get($this->url(['q' => '003067', 'status' => 'checked_out', 'per_page' => 'all']))->assertOk()
            ->assertViewHas('historyRows', fn ($rows) => $rows->total() === 1 && $rows->sole()->npk === '003067');
        $this->get($this->url(['status' => 'not_scanned']))->assertOk()
            ->assertViewHas('historyRows', fn ($rows) => $rows->total() === 1 && $rows->sole()->employee_name === 'Belum Scan');
        $this->get($this->url(['date' => '2026-11-15']))->assertOk()
            ->assertViewHas('historyRows', fn ($rows) => $rows->total() === 0);
    }

    public function test_duplicate_planning_rows_do_not_double_count_a_person_and_position(): void
    {
        $copy = $this->operator->replicate();
        $copy->save();
        $this->get($this->url())->assertOk()
            ->assertViewHas('historyRows', fn ($rows) => $rows->total() === 4);
    }

    public function test_history_cannot_read_an_origin_the_user_does_not_have(): void
    {
        $foreign = Origin::create(['name' => 'MA']);
        $line = $this->line('LINE RAHASIA', $foreign);
        $employee = $this->employee('NAMA RAHASIA', '999991');
        $employee->update(['origin_id' => $foreign->id]);
        EmployeeActive::create(['employee_id' => $employee->id, 'line_id' => $line->id,
            'shift_id' => $this->day->id, 'active_from' => '2026-11-16', 'expired_at' => '2026-11-22']);
        $this->get(route('attendance.history', ['originId' => $foreign->id, 'date' => '2026-11-20']))
            ->assertOk()->assertDontSeeText('LINE RAHASIA')->assertDontSeeText('NAMA RAHASIA')
            ->assertViewHas('originId', $this->origin->id);
        $this->get($this->url(['line' => $line->id]))->assertOk()
            ->assertViewHas('historyRows', fn ($rows) => $rows->total() === 0);
    }

    public function test_history_rejects_invalid_dates_and_limits(): void
    {
        $this->get($this->url(['date' => '2026-11-31']))->assertSessionHasErrors('date');
        $this->get($this->url(['date' => '2026-11-24']))->assertSessionHasErrors('date');
        $this->get($this->url(['per_page' => '100000']))->assertSessionHasErrors('per_page');
    }

    public function test_current_attendance_links_to_history_and_history_requires_login(): void
    {
        $this->get(route('attendance.index', $this->origin->id))->assertOk()
            ->assertSee(route('attendance.history', $this->origin->id));
        auth()->logout();
        $this->get($this->url())->assertRedirect(route('login.index'));
    }

    /** @dataProvider planningRemovalRoutes */
    public function test_planning_with_attendance_cannot_be_deleted(string $route): void
    {
        $this->delete('/employee/planning/'.$route, ['line' => $this->line->id, 'shift' => $this->day->id,
            'active_from' => $route === 'destroyLine' ? ['2026-11-16'] : '2026-11-16'])
            ->assertSessionHas('error');
        $this->assertNotNull($this->operator->fresh());
        $this->assertNotNull($this->pic->fresh());
        $this->assertDatabaseCount('attendance', 3);
        $this->assertDatabaseCount('pic_attendance', 1);
    }

    public static function planningRemovalRoutes(): array
    {
        return [['destroy'], ['destroyLine']];
    }

    public function test_moving_an_attended_plan_does_not_rewrite_historical_line_or_shift(): void
    {
        $destination = Shift::create(['name' => 'Shift 2', 'time_start' => '14:15:00', 'time_end' => '22:00:00']);
        $this->patchJson(route('planning.edit'), [
            'line' => $this->line->id, 'shift' => $this->day->id,
            'active_from' => '2026-11-16', 'expired_at' => '2026-11-22',
            'new_line' => $this->line->id, 'new_shift' => $destination->id,
        ])->assertStatus(422)->assertJsonPath('message',
                'Planning sudah memiliki riwayat absensi. Buat planning baru untuk memindahkan line atau shift.');
        $this->assertSame($this->day->id, $this->operator->fresh()->shift_id);
        $this->assertDatabaseCount('attendance', 3);
    }

    public function test_pic_attendance_alone_also_protects_the_planning(): void
    {
        Attendance::query()->delete();
        EmployeeActive::query()->delete();
        $this->delete('/employee/planning/destroy', ['line' => $this->line->id,
            'shift' => $this->day->id, 'active_from' => '2026-11-16'])->assertSessionHas('error');
        $this->assertNotNull($this->pic->fresh());
        $this->assertDatabaseCount('pic_attendance', 1);
    }

    public function test_pagination_keeps_filters_and_can_display_all_rows(): void
    {
        foreach (range(3, 14) as $number) {
            $this->operator('Operator '.$number, str_pad((string) $number, 6, '0', STR_PAD_LEFT), $this->day, (string) $number);
        }
        $this->get($this->url(['per_page' => '10']))->assertOk()->assertViewHas('historyRows',
            fn ($rows) => $rows->count() === 10 && $rows->total() === 16 && str_contains($rows->nextPageUrl(), 'date=2026-11-20'));
        $this->get($this->url(['per_page' => '10', 'page' => 2]))->assertOk()
            ->assertViewHas('historyRows', fn ($rows) => $rows->count() === 6);
        $this->get($this->url(['per_page' => 'all']))->assertOk()
            ->assertViewHas('historyRows', fn ($rows) => $rows->count() === 16);
    }

    private function url(array $filters = []): string
    {
        return route('attendance.history', array_replace(['originId' => $this->origin->id, 'date' => '2026-11-20'], $filters));
    }

    private function line(string $name, Origin $origin): Line
    {
        return Line::create(['name' => $name, 'origin_id' => $origin->id, 'photo' => 'AS1.png', 'total_emp' => 2,
            'status_man' => 'running', 'status_machine' => 'running', 'status_method' => 'running', 'status_material' => 'running']);
    }

    private function employee(string $name, string $npk, string $role = 'Operator'): Employee
    {
        return Employee::create(['name' => $name, 'npk' => $npk, 'role' => $role, 'status' => 'active',
            'origin_id' => $this->origin->id, 'photo' => 'x.png']);
    }

    private function operator(string $name, string $npk, Shift $shift, string $number): EmployeeActive
    {
        $position = Position::firstOrCreate(['line_id' => $this->line->id, 'pos' => $number]);

        return EmployeeActive::create(['employee_id' => $this->employee($name, $npk)->id,
            'line_id' => $this->line->id, 'shift_id' => $shift->id, 'pos_id' => $position->id,
            'active_from' => '2026-11-16', 'expired_at' => '2026-11-22']);
    }
}
