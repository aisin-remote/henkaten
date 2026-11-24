<?php

namespace Tests\Feature;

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

class PlanningRecommendationsTest extends TestCase
{
    use RefreshDatabase;

    public function test_recommendations_require_all_skills_active_status_and_the_same_origin(): void
    {
        $this->travelTo(now()->setDate(2026, 11, 24)->setTime(8, 0));
        $origin = Origin::create(['name' => 'DC']);
        $other = Origin::create(['name' => 'MA']);
        $line = Line::create(['name' => 'DCAA01', 'origin_id' => $origin->id, 'photo' => 'AS1.png',
            'status_man' => 'running', 'status_machine' => 'running', 'status_method' => 'running', 'status_material' => 'running']);
        $position = Position::create(['line_id' => $line->id, 'pos' => '1']);
        Position::create(['line_id' => $line->id, 'pos' => '2']);
        $skills = [];
        foreach (['ASSEMBLY', 'INSPECTION'] as $name) {
            foreach ([1, 2, 3] as $level) {
                $skills[$name][$level] = Skill::create(['name' => $name, 'level' => (string) $level, 'origin_id' => $origin->id]);
            }
            MinimumSkill::create(['line_id' => $line->id, 'pos' => '1', 'skill_id' => $skills[$name][2]->id]);
        }
        $qualified = $this->employee($origin, 'Alif', 'active', [$skills['ASSEMBLY'][3], $skills['INSPECTION'][2]]);
        $low = $this->employee($origin, 'Beni', 'active', [$skills['ASSEMBLY'][1], $skills['INSPECTION'][2]]);
        $missing = $this->employee($origin, 'Candra', 'active', [$skills['ASSEMBLY'][3]]);
        $inactive = $this->employee($origin, 'Doni', 'inactive', [$skills['ASSEMBLY'][3], $skills['INSPECTION'][3]]);
        $foreign = $this->employee($other, 'Private operator', 'active', []);
        $jp = $this->employee($origin, 'Zaki', 'active', [$skills['ASSEMBLY'][3], $skills['INSPECTION'][3]]);
        $jp->update(['role' => 'JP']);
        $shift = Shift::create(['name' => 'Shift 1', 'time_start' => '06:00:00', 'time_end' => '14:15:00']);
        EmployeeActive::create(['employee_id' => $qualified->id, 'line_id' => $line->id, 'shift_id' => $shift->id,
            'pos_id' => $position->id, 'active_from' => '2026-11-23', 'expired_at' => '2026-11-29']);
        $this->actingAs($this->user([$origin->id]));

        $response = $this->get(route('employeePlanning.index', $origin->id))->assertOk();
        $positions = $this->maps($response->getContent())[$line->id]['positions'];
        $this->assertTrue($positions[0]['minimumConfigured']);
        $this->assertTrue($positions[0]['minimumValid']);
        $this->assertSame([$qualified->id, $jp->id], $positions[0]['recommended']);
        foreach ([$low, $missing, $inactive, $foreign] as $employee) {
            $this->assertNotContains($employee->id, $positions[0]['recommended']);
        }
        $this->assertFalse($positions[1]['minimumConfigured']);
        $this->assertSame([], $positions[1]['recommended']);
        $this->assertTrue($response->viewData('operators')->every(fn ($employee) => $employee->relationLoaded('employeeSkill')
            && $employee->employeeSkill->every(fn ($skill) => $skill->relationLoaded('skill'))));
        $response->assertDontSeeText('Private operator')->assertSee('data-line-id="'.$line->id.'" data-pos="1"', false)
            ->assertSee('Direkomendasikan berdasarkan skill')->assertSee('Jadwal tetap diperiksa saat menyimpan.');
    }

    public function test_trial_recommendations_follow_browser_owned_skill_levels(): void
    {
        $user = $this->user([]);
        $user->update(['is_trial' => true]);
        $this->actingAs($user);
        $state = json_decode(file_get_contents(base_path('tests/Fixtures/trial-state.json')), true);
        $state['skills'][] = array_replace($state['skills'][0], ['id' => 'higher', 'level' => 3]);
        $state['skills'][] = array_replace($state['skills'][0], ['id' => 'lower', 'level' => 1]);
        $state['employees'][0]['skillIds'] = ['higher'];
        $state['employees'][1]['skillIds'] = ['lower'];
        $response = $this->postJson(route('trial.render'), ['page' => 'planning', 'state' => $state])->assertOk();
        $positions = $this->maps($response->json('html'))['line-1']['positions'];
        $this->assertContains('emp-1', $positions[0]['recommended']);
        $this->assertNotContains('emp-2', $positions[0]['recommended']);
        $this->assertFalse($positions[1]['minimumConfigured']);
        $this->assertDatabaseCount('employee_active', 0);
    }

    private function maps(string $html): array
    {
        preg_match('/const planningMaps = (.+);/', $html, $matches);

        return json_decode($matches[1], true, 512, JSON_THROW_ON_ERROR);
    }

    private function employee(Origin $origin, string $name, string $status, array $skills): Employee
    {
        $employee = Employee::create(['name' => $name, 'npk' => substr(uniqid(), -6), 'role' => 'Operator',
            'origin_id' => $origin->id, 'status' => $status, 'photo' => '']);
        foreach ($skills as $skill) {
            EmployeeSkill::create(['employee_id' => $employee->id, 'skill_id' => $skill->id]);
        }

        return $employee;
    }

    private function user(array $origins): User
    {
        return User::create(['name' => 'Leader', 'npk' => '123456', 'role' => 'LDR',
            'origin_id' => json_encode($origins), 'password' => bcrypt('test')]);
    }
}
