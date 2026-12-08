<?php

namespace Tests\Feature;

use App\Models\Employee;
use App\Models\EmployeeSkill;
use App\Models\Line;
use App\Models\MinimumSkill;
use App\Models\Origin;
use App\Models\Position;
use App\Models\Skill;
use App\Models\SkillMatrix;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class OperatorSkillCoverageTest extends TestCase
{
    use RefreshDatabase;

    public function test_pos_coverage_and_training_use_active_same_origin_operators_and_all_minimums(): void
    {
        $origin = Origin::create(['name' => 'MA ASSY']);
        $otherOrigin = Origin::create(['name' => 'DC']);
        $this->actingAs($this->user($origin->id));
        $line = Line::create(['name' => 'MA001', 'origin_id' => $origin->id, 'photo' => 'AS1.png']);
        foreach (['1', '2', '3', 'lastman'] as $pos) {
            Position::create(['line_id' => $line->id, 'pos' => $pos]);
        }

        $assembly2 = $this->skill($origin, 'ASSEMBLY', '2');
        $assembly3 = $this->skill($origin, 'ASSEMBLY', '3');
        $assembly4 = $this->skill($origin, ' assembly ', '4');
        $inspection = $this->skill($origin, 'INSPECTION', '2');
        $repair = $this->skill($origin, 'REPAIR', '4');
        $foreign = $this->skill($otherOrigin, 'ASSEMBLY', '4');
        foreach ([['1', $assembly2], ['1', $assembly3], ['1', $inspection], ['2', $assembly2], ['lastman', $repair]] as [$pos, $skill]) {
            MinimumSkill::create(['line_id' => $line->id, 'pos' => $pos, 'skill_id' => $skill->id]);
        }

        $qualified = $this->employee($origin, 'JP Siap', '812345', [$assembly4, $inspection], 'JP');
        $almost = $this->employee($origin, 'Operator Hampir', '812346', [$assembly2, $inspection]);
        $missing = $this->employee($origin, 'Operator Butuh Training', '812347', [$foreign, $inspection]);
        $this->employee($origin, 'Operator Nonaktif', '812348', [$assembly4, $inspection], 'Operator', 'inactive');
        $this->employee($origin, 'Supervisor Lokal', '812349', [$assembly4, $inspection], 'SPV');
        $this->employee($otherOrigin, 'Operator Origin Lain', '812350', [$foreign]);

        $response = $this->get(route('skillMatrix.index', [
            'originId' => $otherOrigin->id, 'line' => $line->id, 'pos' => '1',
        ]))->assertOk()->assertSeeText('Prioritas training')->assertSeeText($qualified->name)
            ->assertDontSeeText('Operator Nonaktif')->assertDontSeeText('Operator Origin Lain')->assertDontSeeText('Supervisor Lokal');
        $coverage = $response->viewData('coverage');
        $rows = collect($coverage['rows'])->keyBy('pos');
        $this->assertSame([1, 2, null, 0], $rows->pluck('count')->all());
        $this->assertSame(['single', 'covered', 'unconfigured', 'none'], $rows->pluck('state')->all());
        $this->assertSame([$qualified->id], collect($coverage['detail']['qualified'])->pluck('id')->all());
        $this->assertSame(['3', '2'], $coverage['detail']['required']->pluck('level')->map(fn ($level) => (string) $level)->all());

        $training = $coverage['detail']['training'];
        $this->assertSame([$almost->id, $missing->id], $training->pluck('employee.id')->all());
        $this->assertSame([['name' => 'ASSEMBLY', 'actual' => 2, 'minimum' => 3]], $training[0]['gaps']);
        $this->assertNull($training[1]['gaps'][0]['actual']);
    }

    public function test_documents_are_available_in_their_tab(): void
    {
        $origin = Origin::create(['name' => 'DC']);
        SkillMatrix::create(['origin_id' => $origin->id, 'file' => 'matriks-produksi.pdf']);

        $this->actingAs($this->user($origin->id))->get(route('skillMatrix.index', ['tab' => 'dokumen']))
            ->assertOk()->assertSeeText('matriks-produksi.pdf')->assertSeeText('Unggah matriks');
    }

    public function test_trial_coverage_is_calculated_from_browser_data(): void
    {
        $this->actingAs($this->user(null, true));
        $state = json_decode(file_get_contents(base_path('tests/Fixtures/trial-state.json')), true);
        $response = $this->postJson(route('trial.render'), [
            'page' => 'skillMatrix', 'state' => $state, 'query' => ['line' => 'line-1', 'pos' => '1'],
        ])->assertOk();

        $this->assertStringContainsString('LINE A01 · Pos 1', $response->json('html'));
        $this->assertStringContainsString('Pemeriksaan visual', $response->json('html'));
        $this->assertStringContainsString('Operator Contoh A', $response->json('html'));
        $this->assertDatabaseCount('employees', 0);
    }

    private function user(?string $origin, bool $trial = false): User
    {
        return User::create(['name' => 'Manager', 'npk' => '123456', 'role' => 'MGR',
            'password' => bcrypt('test'), 'origin_id' => $origin ?? '[]', 'is_trial' => $trial]);
    }

    private function skill(Origin $origin, string $name, string $level): Skill
    {
        return Skill::create(['name' => $name, 'level' => $level, 'origin_id' => $origin->id]);
    }

    private function employee(Origin $origin, string $name, string $npk, array $skills, string $role = 'Operator', string $status = 'active'): Employee
    {
        $employee = Employee::create(['origin_id' => $origin->id, 'name' => $name, 'npk' => $npk,
            'role' => $role, 'photo' => '', 'status' => $status]);
        foreach ($skills as $skill) {
            EmployeeSkill::create(['employee_id' => $employee->id, 'skill_id' => $skill->id]);
        }

        return $employee;
    }
}
