<?php

namespace Tests\Feature;

use App\Models\Approval;
use App\Models\Attendance;
use App\Models\Employee;
use App\Models\EmployeeActive;
use App\Models\EmployeeSkill;
use App\Models\Henkaten;
use App\Models\HenkatenManagement;
use App\Models\Line;
use App\Models\Machine;
use App\Models\MinimumSkill;
use App\Models\Origin;
use App\Models\Shift;
use App\Models\Skill;
use App\Models\User;
use App\Services\WeeklyPlanningRotation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MasterDataProtectionTest extends TestCase
{
    use RefreshDatabase;

    private Origin $origin;
    private Origin $other;
    private Line $line;
    private Employee $employee;
    private Shift $shift;

    protected function setUp(): void
    {
        parent::setUp();

        $this->origin = Origin::create(['name' => 'DC']);
        $this->other = Origin::create(['name' => 'MA']);
        $this->actingAs(User::create([
            'name' => 'Manager', 'npk' => '123456', 'role' => 'MGR',
            'origin_id' => $this->origin->id, 'password' => bcrypt('test'),
        ]));
        $this->line = Line::create(['origin_id' => $this->origin->id, 'name' => 'DC01', 'photo' => '', 'total_emp' => 2]);
        $this->employee = Employee::create([
            'origin_id' => $this->origin->id, 'name' => 'Operator', 'npk' => '234567', 'role' => 'Operator', 'photo' => '', 'status' => 'active',
        ]);
        $this->shift = Shift::create(['name' => 'Shift 1', 'time_start' => '06:00:00', 'time_end' => '14:15:00']);
    }

    public function test_line_edit_preserves_position_identity_planning_and_attendance(): void
    {
        $used = $this->line->position()->create(['pos' => '2', 'size' => 40]);
        $unused = $this->line->position()->create(['pos' => '1', 'size' => 40]);
        $assignment = EmployeeActive::create([
            'line_id' => $this->line->id, 'employee_id' => $this->employee->id, 'shift_id' => $this->shift->id,
            'pos' => '2', 'pos_id' => $used->id, 'active_from' => '2026-11-23', 'expired_at' => '2026-11-29',
        ]);
        $attendance = Attendance::create(['employee_active_id' => $assignment->id, 'time_in' => '06:00:00']);
        $kept = ['id' => $used->id, 'pos' => '2', 'size' => 45, 'top' => 15];

        $this->get(route('lines.index', $this->origin->id))
            ->assertOk()->assertSee('name="positions[1][id]" value="'.$used->id.'"', false);
        $response = $this->put(route('lines.update', $this->line->id), [
            'origin_id' => $this->origin->id, 'name' => 'DC renamed',
            'positions' => [$kept, ['id' => null, 'pos' => '3', 'size' => 40]],
        ]);
        $this->assertNull(session('error'), (string) session('error'));
        $response->assertSessionHas('success');

        $this->assertDatabaseHas('lines', ['id' => $this->line->id, 'name' => 'DC renamed', 'total_emp' => 2]);
        $this->assertDatabaseHas('positions', ['id' => $used->id, 'pos' => '2', 'size' => 45, 'top' => 15]);
        $this->assertDatabaseHas('positions', ['line_id' => $this->line->id, 'pos' => '3']);
        $this->assertDatabaseMissing('positions', ['id' => $unused->id]);
        $this->assertDatabaseHas('employee_active', ['id' => $assignment->id, 'pos_id' => $used->id]);
        $this->assertModelExists($attendance);

        $this->put(route('lines.update', $this->line->id), [
            'origin_id' => $this->origin->id, 'name' => 'Not saved',
            'positions' => [['id' => null, 'pos' => '1', 'size' => 40]],
        ])->assertSessionHas('error')->assertSessionMissing('success');
        $this->assertSame('DC renamed', $this->line->fresh()->name);
        $this->assertModelExists($used);
        $this->assertModelExists($attendance);
    }

    /** @dataProvider lineOriginDependencies */
    public function test_line_origin_can_only_change_before_operational_use(?string $dependency): void
    {
        $user = auth()->user();
        $user->update(['origin_id' => json_encode([$this->origin->id, $this->other->id])]);
        $position = $this->line->position()->create(['pos' => '1', 'size' => 40]);
        switch ($dependency) {
            case 'machine':
                Machine::create(['code' => 'DC-TEST', 'name' => 'Machine', 'line_id' => $this->line->id, 'origin_id' => $this->origin->id]);
                break;
            case 'planning':
                EmployeeActive::create([
                    'line_id' => $this->line->id, 'employee_id' => $this->employee->id, 'shift_id' => $this->shift->id,
                    'pos' => '1', 'pos_id' => $position->id, 'active_from' => '2026-11-23', 'expired_at' => '2026-11-29',
                ]);
                break;
            case 'henkaten':
                $master = HenkatenManagement::create(['origin_id' => $this->origin->id, '4M' => 'machine', 'table_no' => 'HK-1']);
                Henkaten::create([
                    'line_id' => $this->line->id, 'shift_id' => $this->shift->id, 'henkaten_management_id' => $master->id,
                    '4M' => 'machine', 'status' => 'henkaten', 'date' => now(), 'is_done' => '1',
                ]);
                break;
            case 'status':
                $this->line->refresh()->update(['status_machine' => 'off']);
                break;
        }

        $route = route('lines.update', $this->line);
        $payload = ['origin_id' => $this->other->id, 'name' => 'Moved', 'positions' => [['id' => $position->id, 'pos' => '1', 'size' => 45]]];
        $response = $this->put($route, $payload);
        if ($dependency === null) {
            $response->assertSessionHas('success');
            $this->assertSame($this->other->id, $this->line->fresh()->origin_id);
            $this->assertDatabaseHas('positions', ['id' => $position->id, 'size' => 45]);

            return;
        }

        $response->assertSessionHas('error', fn ($error) => str_contains($error, 'Origin tidak bisa diubah'));
        $this->assertDatabaseHas('lines', ['id' => $this->line->id, 'name' => 'DC01', 'origin_id' => $this->origin->id]);
        $this->assertDatabaseHas('positions', ['id' => $position->id, 'size' => 40]);
        $this->put($route, array_replace($payload, ['origin_id' => $this->origin->id]))->assertSessionHas('success');
    }

    public static function lineOriginDependencies(): array
    {
        return [['machine'], ['planning'], ['henkaten'], ['status'], [null]];
    }

    public function test_archive_preserves_incident_approval_and_legacy_table_label(): void
    {
        $master = HenkatenManagement::create(['origin_id' => $this->origin->id, '4M' => 'machine', 'table_no' => 'HK-1']);
        $other = HenkatenManagement::create(['origin_id' => $this->other->id, '4M' => 'machine', 'table_no' => 'HK-1']);
        $incident = Henkaten::create([
            'line_id' => $this->line->id, 'shift_id' => $this->shift->id, '4M' => 'machine', 'status' => 'henkaten',
            'henkaten_management_id' => $master->id, 'date' => now(), 'is_done' => '0',
        ]);
        $approval = Approval::create(['henkaten_id' => $incident->id, 'status' => 'Leader']);
        $this->delete(route('lines.destroy', $this->line))->assertSessionHas('error');
        $this->assertModelExists($incident);

        $route = route('henkatenManagement.remove');
        $this->delete($route, ['origin_id' => $this->other->id])->assertForbidden();
        $this->delete($route, ['origin_id' => $this->origin->id])->assertSessionHas('success');

        $this->assertSoftDeleted($master);
        $this->assertNotSoftDeleted($other);
        $this->assertModelExists($approval);
        $this->assertSame('HK-1', $incident->fresh()->table_numbers);
        $this->assertFalse(HenkatenManagement::whereKey($master->id)->exists());
        $this->post(route('dashboard.storeHenkaten'), [
            'origin' => $this->origin->id, 'line' => $this->line->id, 'type' => 'machine',
            'category' => ['Other'], 'henkatenManagement' => [$master->id], 'status' => 'henkaten',
            'unplanned' => '11/23/2026 - 11/23/2026',
        ])->assertSessionHasErrors('henkatenManagement.0');
        $this->assertDatabaseCount('henkatens', 1);
    }

    public function test_skill_delete_only_affects_the_selected_origin_and_blocks_used_skills(): void
    {
        $inUse = Skill::create(['origin_id' => $this->origin->id, 'name' => 'ASSEMBLY', 'level' => '1']);
        $free = Skill::create(['origin_id' => $this->origin->id, 'name' => 'ASSEMBLY', 'level' => '2']);
        $other = Skill::create(['origin_id' => $this->other->id, 'name' => 'ASSEMBLY', 'level' => '1']);
        $employeeSkill = EmployeeSkill::create(['employee_id' => $this->employee->id, 'skill_id' => $inUse->id]);
        $minimum = MinimumSkill::create(['line_id' => $this->line->id, 'pos' => '1', 'skill_id' => $inUse->id]);
        $this->delete(route('employee.destroy', $this->employee))->assertSessionHas('error');
        $this->assertModelExists($employeeSkill);
        $route = route('skill.destroy', 'ASSEMBLY');

        $this->delete($route, ['origin' => $this->other->id])->assertForbidden();
        $this->delete($route, ['origin' => $this->origin->id])->assertSessionHas('error');
        $this->assertModelExists($employeeSkill);
        $this->assertModelExists($minimum);
        $this->assertModelExists($free);

        $employeeSkill->delete();
        $minimum->delete();
        $this->delete($route, ['origin' => $this->origin->id])->assertSessionHas('success');
        $this->assertModelMissing($inUse);
        $this->assertModelMissing($free);
        $this->assertModelExists($other);
    }

    public function test_line_and_employee_with_planning_cannot_be_deleted_but_can_be_deactivated(): void
    {
        $pos = $this->line->position()->create(['pos' => '1', 'size' => 40]);
        $assignment = EmployeeActive::create([
            'line_id' => $this->line->id, 'employee_id' => $this->employee->id, 'shift_id' => $this->shift->id,
            'pos' => '1', 'pos_id' => $pos->id, 'active_from' => '2026-11-23', 'expired_at' => '2026-11-29',
        ]);
        $attendance = Attendance::create(['employee_active_id' => $assignment->id, 'time_in' => '06:00:00']);

        $this->delete(route('lines.destroy', $this->line))->assertSessionHas('error');
        $this->delete(route('employee.destroy', $this->employee))->assertSessionHas('error');
        $this->patch(route('lines.status', $this->line), ['is_active' => 0])->assertSessionHas('success');
        $this->patch(route('employee.status', $this->employee), ['is_active' => 0])->assertSessionHas('success');

        $this->assertFalse($this->line->fresh()->is_active);
        $this->assertSame('inactive', $this->employee->fresh()->status);
        $this->assertModelExists($pos);
        $this->assertModelExists($assignment);
        $this->assertModelExists($attendance);

        $this->get(route('lines.index', $this->origin->id))->assertOk()->assertSeeText('Nonaktif');
        $this->get(route('employee.index', $this->origin->id))->assertOk()->assertSeeText('Nonaktif');
        $page = $this->get(route('employeePlanning.index', $this->origin->id))->assertOk();
        $page->assertDontSee('<option value="'.$this->line->id.'">'.$this->line->name.'</option>', false);
        $page->assertDontSee('<option value="'.$this->employee->id.'">'.$this->employee->name.'</option>', false);

        $payload = ['origin' => $this->origin->id, 'line' => $this->line->id, 'shift' => $this->shift->id,
            'active_from' => '2026-11-30', 'employee_id' => [$this->employee->id], 'pos' => ['1']];
        $this->post(route('employeePlanning.store'), $payload)->assertSessionHas('error', 'Line nonaktif tidak bisa dipakai untuk planning baru.');

        $this->travelTo(now()->setDate(2026, 11, 30)->setTime(9, 0));
        Shift::create(['name' => 'Shift 3', 'time_start' => '22:00:00', 'time_end' => '06:00:00']);
        $rotation = app(WeeklyPlanningRotation::class);
        $this->assertSame(0, $rotation->rotate()['created']);

        $this->patch(route('lines.status', $this->line), ['is_active' => 1])->assertSessionHas('success');
        $this->post(route('employeePlanning.store'), $payload)->assertSessionHas('error', 'Pilih karyawan aktif dari origin line yang sama.');
        $this->assertSame(0, $rotation->rotate()['created']);

        $this->patch(route('employee.status', $this->employee), ['is_active' => 1])->assertSessionHas('success');
        $this->assertSame(1, $rotation->rotate()['created']);
        $this->assertModelExists($attendance);
    }

    public function test_empty_records_can_be_deleted_and_other_origin_is_out_of_scope(): void
    {
        $foreign = Line::create(['origin_id' => $this->other->id, 'name' => 'MA01', 'photo' => '', 'total_emp' => 1]);
        $this->patch(route('lines.status', $foreign), ['is_active' => 0])->assertNotFound();
        $this->delete(route('lines.destroy', $foreign))->assertNotFound();
        $this->delete(route('lines.destroy', $this->line))->assertSessionHas('success');
        $this->delete(route('employee.destroy', $this->employee))->assertSessionHas('success');
        $this->assertModelMissing($this->line);
        $this->assertModelMissing($this->employee);
        $this->assertModelExists($foreign);
    }
}
