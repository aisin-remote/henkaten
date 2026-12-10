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
use App\Models\MinimumSkill;
use App\Models\Origin;
use App\Models\Shift;
use App\Models\Skill;
use App\Models\User;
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

    public function test_archive_preserves_incident_approval_and_legacy_table_label(): void
    {
        $master = HenkatenManagement::create(['origin_id' => $this->origin->id, '4M' => 'machine', 'table_no' => 'HK-1']);
        $other = HenkatenManagement::create(['origin_id' => $this->other->id, '4M' => 'machine', 'table_no' => 'HK-1']);
        $incident = Henkaten::create([
            'line_id' => $this->line->id, 'shift_id' => $this->shift->id, '4M' => 'machine', 'status' => 'henkaten',
            'henkaten_management_id' => $master->id, 'date' => now(), 'is_done' => '0',
        ]);
        $approval = Approval::create(['henkaten_id' => $incident->id, 'status' => 'Leader']);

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
}
