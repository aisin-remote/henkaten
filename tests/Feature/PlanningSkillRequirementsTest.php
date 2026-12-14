<?php

namespace Tests\Feature;

use App\Models\Attendance;
use App\Models\Employee;
use App\Models\EmployeeActive;
use App\Models\EmployeeSkill;
use App\Models\Line;
use App\Models\MinimumSkill;
use App\Models\Origin;
use App\Models\Position;
use App\Models\Shift;
use App\Models\Skill;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PlanningSkillRequirementsTest extends TestCase
{
    use RefreshDatabase;

    private Origin $origin;
    private Line $line;
    private Position $position;
    private Shift $shift;
    private Employee $employee;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(now()->setDate(2026, 11, 24)->setTime(8, 0));
        $this->origin = Origin::create(['name' => 'DC']);
        $this->line = Line::create(['name' => 'DCAA01', 'origin_id' => $this->origin->id, 'photo' => 'AS1.png',
            'status_man' => 'running', 'status_machine' => 'running', 'status_method' => 'running', 'status_material' => 'running']);
        $this->position = Position::create(['line_id' => $this->line->id, 'pos' => '1']);
        Position::create(['line_id' => $this->line->id, 'pos' => '2']);
        $this->shift = Shift::create(['name' => 'Shift 1', 'time_start' => '06:00:00', 'time_end' => '14:15:00']);
        $this->employee = Employee::create(['name' => 'Operator Contoh', 'npk' => '654321', 'role' => 'Operator',
            'origin_id' => $this->origin->id, 'photo' => '', 'status' => 'active']);
        $this->actingAs(User::create(['name' => 'Leader', 'npk' => '123456', 'role' => 'LDR',
            'origin_id' => $this->origin->id, 'password' => bcrypt('test')]));
    }

    /** @dataProvider qualificationLevels */
    public function test_create_compares_skill_type_and_level_instead_of_skill_row_id(?int $level, string $name, bool $allowed): void
    {
        $this->requireSkill($this->skill('ASSEMBLY', 2));
        if ($level !== null) {
            $this->giveSkill($this->skill($name, $level));
        }
        $response = $this->post('/employee/planning/store', $this->payload());
        if ($allowed) {
            $response->assertSessionHasNoErrors()->assertSessionMissing('error')->assertSessionHas('success');
            $this->assertDatabaseHas('employee_active', ['employee_id' => $this->employee->id, 'pos_id' => $this->position->id]);
        } else {
            $response->assertSessionHas('error');
            $this->assertDatabaseCount('employee_active', 0);
        }
    }

    public static function qualificationLevels(): array
    {
        return ['same level, separate ID' => [2, 'ASSEMBLY', true], 'higher level' => [3, 'ASSEMBLY', true],
            'level four' => [4, 'ASSEMBLY', true], 'case and surrounding spaces' => [3, ' assembly ', true],
            'lower level' => [1, 'ASSEMBLY', false], 'different skill' => [4, 'WELDING', false],
            'missing skill' => [null, '', false]];
    }

    public function test_duplicate_requirements_use_the_highest_required_level(): void
    {
        $this->requireSkill($this->skill('ASSEMBLY', 2));
        $this->requireSkill($this->skill('ASSEMBLY', 3));
        $this->giveSkill($this->skill('ASSEMBLY', 3));
        $this->post('/employee/planning/store', $this->payload())->assertSessionMissing('error');
        $this->assertDatabaseCount('employee_active', 1);
    }

    public function test_every_distinct_required_skill_must_be_satisfied(): void
    {
        $this->requireSkill($this->skill('ASSEMBLY', 2));
        $this->requireSkill($this->skill('INSPECTION', 2));
        $this->giveSkill($this->skill('ASSEMBLY', 4));
        $this->giveSkill($this->skill('WELDING', 4));
        $this->post('/employee/planning/store', $this->payload())->assertSessionHas('error');
        $this->assertDatabaseCount('employee_active', 0);
    }

    public function test_position_without_requirements_can_use_an_operator_without_skills(): void
    {
        $this->post('/employee/planning/store', $this->payload())->assertSessionMissing('error');
        $this->assertDatabaseCount('employee_active', 1);
    }

    /** @dataProvider editedLevels */
    public function test_edit_uses_the_same_requirement_and_preserves_planning_and_attendance_on_rejection(int $level, bool $allowed): void
    {
        $this->requireSkill($this->skill('ASSEMBLY', 2));
        $this->giveSkill($this->skill('ASSEMBLY', $level));
        $oldEmployee = $this->employee->replicate();
        $oldEmployee->npk = '654322';
        $oldEmployee->save();
        $old = EmployeeActive::create(['employee_id' => $oldEmployee->id, 'line_id' => $this->line->id,
            'shift_id' => $this->shift->id, 'pos_id' => $this->position->id, 'active_from' => '2026-11-30', 'expired_at' => '2026-12-06']);
        $otherPosition = $this->line->position()->where('pos', '2')->first();
        $retained = $old->replicate();
        $retained->pos_id = $otherPosition->id;
        $retained->save();
        EmployeeSkill::create(['employee_id' => $oldEmployee->id, 'skill_id' => $this->skill('ASSEMBLY', 3)->id]);
        $attendance = Attendance::create(['employee_active_id' => $retained->id, 'time_in' => '06:00:00']);
        $response = $this->post('/employee/planning/employees', ['line' => $this->line->id,
            'shift' => $this->shift->id, 'active_from' => '2026-11-30',
            'pos_id' => [$this->position->id, $otherPosition->id], 'employee_id' => [$this->employee->id, $oldEmployee->id]]);
        if ($allowed) {
            $response->assertSessionMissing('error')->assertSessionHas('success');
            $this->assertNull($old->fresh());
        } else {
            $response->assertSessionHas('error');
            $this->assertNotNull($old->fresh());
        }
        $this->assertSame($retained->id, $attendance->fresh()->employee_active_id);
        $this->assertDatabaseCount('employee_active', 2);
    }

    public static function editedLevels(): array
    {
        return [[3, true], [1, false]];
    }

    public function test_skill_with_the_same_name_from_another_origin_does_not_satisfy_local_requirements(): void
    {
        $other = Origin::create(['name' => 'MA']);
        $this->requireSkill($this->skill('ASSEMBLY', 2));
        $this->giveSkill(Skill::create(['name' => 'ASSEMBLY', 'level' => '4', 'origin_id' => $other->id]));
        $this->post('/employee/planning/store', $this->payload())->assertSessionHas('error');
        $this->assertDatabaseCount('employee_active', 0);
    }

    /** @dataProvider editedLevels */
    public function test_moving_to_another_line_checks_the_destination_requirements(int $level, bool $allowed): void
    {
        $destination = $this->line->replicate();
        $destination->name = 'DCAA02';
        $destination->save();
        Position::create(['line_id' => $destination->id, 'pos' => '1']);
        MinimumSkill::create(['line_id' => $destination->id, 'pos' => '1', 'skill_id' => $this->skill('ASSEMBLY', 2)->id]);
        $this->giveSkill($this->skill('ASSEMBLY', $level));
        $assignment = EmployeeActive::create(['employee_id' => $this->employee->id, 'line_id' => $this->line->id,
            'shift_id' => $this->shift->id, 'pos_id' => $this->position->id, 'active_from' => '2026-11-30', 'expired_at' => '2026-12-06']);
        $this->patchJson(route('planning.edit'), [
            'line' => $this->line->id, 'shift' => $this->shift->id,
            'active_from' => '2026-11-30', 'expired_at' => '2026-12-06',
            'new_line' => $destination->id, 'new_shift' => $this->shift->id,
        ])->assertStatus($allowed ? 200 : 422);
        $this->assertSame($allowed ? $destination->id : $this->line->id, EmployeeActive::sole()->line_id);
        if (! $allowed) {
            $this->assertNotNull($assignment->fresh());
        }
    }

    public function test_employee_and_minimum_skill_updates_use_their_own_origin_master(): void
    {
        $other = Origin::create(['name' => 'MA']);
        foreach ([2, 3] as $level) {
            Skill::create(['name' => 'ASSEMBLY', 'level' => (string) $level, 'origin_id' => $other->id]);
        }
        $local = $this->skill('ASSEMBLY', 2);
        $higher = $this->skill('ASSEMBLY', 3);
        $this->post(route('employee.update', $this->employee), ['name' => $this->employee->name, 'npk' => $this->employee->npk,
            'role' => 'Operator', 'skill_name' => ['ASSEMBLY'], 'level' => ['2']])
            ->assertSessionMissing('error')->assertSessionHas('success');
        $this->assertSame($local->id, EmployeeSkill::where('employee_id', $this->employee->id)->sole()->skill_id);

        $this->post(route('skill.minimum.regist'), ['skill' => ['ASSEMBLY'], 'level' => ['2'],
            'line' => [$this->line->id], 'pos' => ['1']])->assertSessionMissing('error')->assertSessionHas('success');
        $minimum = MinimumSkill::sole();
        $this->assertSame($local->id, $minimum->skill_id);
        $this->post(route('minimumSkill.update', $minimum), ['skill' => 'ASSEMBLY', 'level' => '3',
            'line' => $this->line->id, 'pos' => '1'])->assertSessionMissing('error')->assertSessionHas('success');
        $this->assertSame($higher->id, $minimum->fresh()->skill_id);
    }

    public function test_edit_employee_only_offers_skills_from_the_employees_origin(): void
    {
        $other = Origin::create(['name' => 'MA']);
        foreach (['ASSEMBLY', 'STAMPING MA'] as $name) {
            Skill::create(['name' => $name, 'level' => '2', 'origin_id' => $other->id]);
        }
        $assigned = $this->skill('ASSEMBLY', 3);
        $this->skill('ASSEMBLY', 4);
        $this->skill('INSPECTION', 1);
        $this->giveSkill($assigned);

        $this->get(route('editEmployee', $this->employee))->assertOk()
            ->assertViewHas('nameSkills', fn ($skills) => $skills->pluck('name')->all() === ['ASSEMBLY', 'INSPECTION'])
            ->assertSee('value="ASSEMBLY" selected', false)
            ->assertSee('name="level[]" value="3"', false)
            ->assertDontSee('value="STAMPING MA"', false);

        $profile = ['name' => $this->employee->name, 'npk' => $this->employee->npk, 'role' => $this->employee->role];
        $this->post(route('employee.update', $this->employee), $profile + ['skill_name' => ['STAMPING MA'], 'level' => ['2']])
            ->assertSessionHas('error');
        $this->assertSame($assigned->id, EmployeeSkill::sole()->skill_id);

        $this->post(route('employee.update', $this->employee), $profile + ['skill_name' => ['ASSEMBLY'], 'level' => ['3']])
            ->assertSessionHas('success');
        $this->assertSame($assigned->id, EmployeeSkill::sole()->skill_id);
    }

    private function payload(): array
    {
        return ['origin' => $this->origin->id, 'line' => $this->line->id, 'shift' => $this->shift->id,
            'active_from' => '2026-11-30', 'pos' => ['1', '2'], 'employee_id' => [$this->employee->id, '']];
    }

    private function skill(string $name, int $level): Skill
    {
        return Skill::create(['name' => $name, 'level' => (string) $level, 'origin_id' => $this->origin->id]);
    }

    private function giveSkill(Skill $skill): void
    {
        EmployeeSkill::create(['employee_id' => $this->employee->id, 'skill_id' => $skill->id]);
    }

    private function requireSkill(Skill $skill): void
    {
        MinimumSkill::create(['line_id' => $this->line->id, 'pos' => '1', 'skill_id' => $skill->id]);
    }
}
