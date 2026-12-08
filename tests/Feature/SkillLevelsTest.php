<?php

namespace Tests\Feature;

use App\Models\Employee;
use App\Models\EmployeeSkill;
use App\Models\Origin;
use App\Models\Skill;
use App\Models\User;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class SkillLevelsTest extends TestCase
{
    use RefreshDatabase;

    public function test_registration_sends_enum_labels_and_creates_all_four_levels(): void
    {
        $origin = Origin::create(['name' => 'DC']);
        $user = User::create([
            'name' => 'Manager', 'npk' => '111100', 'role' => 'MGR',
            'password' => bcrypt('rahasia'), 'origin_id' => $origin->id,
        ]);
        $bindings = [];
        DB::listen(function (QueryExecuted $query) use (&$bindings) {
            if (str_starts_with($query->sql, 'insert into "skills"')) {
                $bindings[] = $query->bindings;
            }
        });

        $this->actingAs($user)->post('/skill/regist', [
            'origin' => $origin->id,
            'repeater-group' => [['name' => 'ASSEMBLY']],
        ])->assertRedirect()->assertSessionHas('success');

        $this->assertSame(['1', '2', '3', '4'], Skill::where('origin_id', $origin->id)
            ->where('name', 'ASSEMBLY')->orderBy('level')->pluck('level')->all());
        $this->assertCount(4, $bindings);
        foreach ($bindings as $index => $values) {
            // SQLite does not reproduce MySQL's integer ENUM index coercion.
            $this->assertTrue(in_array((string) ($index + 1), $values, true));
            $this->assertFalse(in_array($index + 1, $values, true));
        }

        $this->get('/skill/'.$origin->id)->assertOk()->assertSee('>4</span>', false);
    }

    public function test_edit_employee_can_save_after_removing_the_last_skill(): void
    {
        $origin = Origin::create(['name' => 'DC']);
        $user = User::create([
            'name' => 'Manager', 'npk' => '111100', 'role' => 'MGR',
            'password' => bcrypt('rahasia'), 'origin_id' => $origin->id,
        ]);
        $employee = Employee::create([
            'name' => 'Operator Contoh', 'npk' => '654321', 'role' => 'Operator',
            'origin_id' => $origin->id, 'photo' => '', 'status' => 'active',
        ]);
        $skill = Skill::create(['origin_id' => $origin->id, 'name' => 'ASSEMBLY', 'level' => '3']);
        EmployeeSkill::create(['employee_id' => $employee->id, 'skill_id' => $skill->id]);

        $this->actingAs($user)->get(route('editEmployee', $employee))->assertOk()
            ->assertSee('name="level[]" value="3"', false);

        $this->post(route('employee.update', $employee), [
            'name' => 'Operator Baru', 'npk' => $employee->npk, 'role' => $employee->role,
        ])->assertRedirect()->assertSessionHas('success');

        $this->assertDatabaseMissing('employee_skills', ['employee_id' => $employee->id]);
        $this->assertSame('Operator Baru', $employee->fresh()->name);
    }

    public function test_repair_adds_missing_four_without_changing_existing_levels_or_other_origins(): void
    {
        $dc = Origin::create(['name' => 'DC']);
        $ma = Origin::create(['name' => 'MA']);
        $before = [];
        foreach ([[$dc, 'ASSEMBLY', ['0', '1', '2', '3']], [$ma, 'ASSEMBLY', ['1', '2', '3', '4', '5']],
            [$dc, 'WELDING', ['1', '2', '3']], [$dc, 'PARTIAL', ['1', '2']]] as [$origin, $name, $levels]) {
            foreach ($levels as $level) {
                $skill = Skill::create(['origin_id' => $origin->id, 'name' => $name, 'level' => $level]);
                $before[$skill->id] = $level;
            }
        }

        $migration = require database_path('migrations/2026_11_20_000001_add_missing_level_four_to_skills.php');
        $migration->up();
        $migration->up();

        foreach ($before as $id => $level) {
            $this->assertDatabaseHas('skills', ['id' => $id, 'level' => $level]);
        }
        foreach (['ASSEMBLY', 'WELDING'] as $name) {
            $this->assertSame(1, Skill::where('origin_id', $dc->id)->where('name', $name)->where('level', '4')->count());
        }
        $this->assertSame(5, Skill::where('origin_id', $ma->id)->where('name', 'ASSEMBLY')->count());
        $this->assertSame(2, Skill::where('origin_id', $dc->id)->where('name', 'PARTIAL')->count());
    }
}
