<?php

namespace Tests\Feature;

use App\Models\Employee;
use App\Models\Origin;
use App\Models\Pivot;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BriefingSelectionTest extends TestCase
{
    use RefreshDatabase;

    private Origin $origin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(now()->setDate(2026, 12, 17)->setTime(9, 0));
        $this->origin = Origin::create(['name' => 'DC']);
        $this->actingAs(User::create([
            'name' => 'Leader', 'npk' => '123456', 'role' => 'LDR',
            'origin_id' => $this->origin->id, 'password' => bcrypt('test'),
        ]));
    }

    private function employee(string $role, ?Origin $origin = null): Employee
    {
        return Employee::create([
            'name' => $role.' '.uniqid(), 'npk' => substr(uniqid(), -6), 'role' => $role,
            'origin_id' => ($origin ?? $this->origin)->id, 'photo' => 'fixture.png', 'status' => 'active',
        ]);
    }

    private function choose(string $role, Employee $employee, ?Origin $origin = null)
    {
        return $this->getJson(route('dashboard.'.$role, [
            'id' => $employee->id, 'origin' => ($origin ?? $this->origin)->id,
        ]));
    }

    public function test_supervisor_and_leaders_can_be_saved_and_replaced_without_losing_other_roles(): void
    {
        $supervisor = $this->employee('SPV');
        $leader1 = $this->employee('Leader');
        $leader2 = $this->employee('JP');
        $replacement = $this->employee('SPV');

        $this->choose('Supervisor', $supervisor)->assertOk()->assertJsonPath('status', 'success');
        $this->choose('firstPic', $leader1)->assertOk();
        $this->choose('SecondPic', $leader2)->assertOk();
        $this->choose('Supervisor', $replacement)->assertOk()->assertJsonPath('name', $replacement->name);

        $pivot = Pivot::sole();
        $this->assertSame($replacement->id, $pivot->supervisor_id);
        $this->assertSame($leader1->id, $pivot->first_pic_id);
        $this->assertSame($leader2->id, $pivot->second_pic_id);
        $this->assertSame('2026-12-17', $pivot->active_date);
    }

    public function test_new_supervisor_keeps_previous_day_briefing_history(): void
    {
        $old = $this->employee('SPV');
        $new = $this->employee('SPV');
        Pivot::create(['origin_id' => $this->origin->id, 'supervisor_id' => $old->id, 'active_date' => '2026-12-16']);
        $this->choose('Supervisor', $new)->assertOk();

        $this->assertSame($old->id, Pivot::briefingPerson($this->origin->id, 'supervisor', '2026-12-16')->id);
        $this->assertSame($new->id, Pivot::briefingPerson($this->origin->id, 'supervisor', '2026-12-17')->id);
    }

    public function test_spv_is_available_in_both_leader_options_and_can_be_saved(): void
    {
        $first = $this->employee('SPV');
        $second = $this->employee('SPV');
        $operator = $this->employee('Operator');
        $inactive = $this->employee('SPV');
        $inactive->update(['status' => 'inactive']);

        $this->get(route('dashboard.index', $this->origin->id))->assertOk()
            ->assertViewHas('employees', fn ($employees) => $employees->contains('id', $first->id)
                && $employees->contains('id', $second->id)
                && !$employees->contains('id', $operator->id) && !$employees->contains('id', $inactive->id));

        $this->choose('firstPic', $first)->assertOk();
        $this->choose('SecondPic', $first)->assertUnprocessable();
        $this->choose('SecondPic', $second)->assertOk();
        $this->choose('firstPic', $operator)->assertUnprocessable();
        $this->choose('firstPic', $inactive)->assertUnprocessable();
        $this->assertSame($first->id, Pivot::sole()->first_pic_id);
        $this->assertSame($second->id, Pivot::sole()->second_pic_id);
    }

    public function test_invalid_or_duplicate_assignments_return_readable_messages_without_changes(): void
    {
        $inactive = $this->employee('SPV');
        $inactive->update(['status' => 'inactive']);
        $leader = $this->employee('Leader');
        $this->choose('Supervisor', $inactive)->assertUnprocessable()->assertJsonPath('status', 'error');
        $this->choose('Supervisor', $leader)->assertUnprocessable();
        $this->choose('firstPic', $leader)->assertOk();
        $this->choose('SecondPic', $leader)->assertUnprocessable()
            ->assertJsonPath('message', 'Karyawan ini sudah menjadi Leader 1 atau Leader 2.');

        $this->assertNull(Pivot::sole()->second_pic_id);
    }

    public function test_foreign_origin_cannot_be_selected(): void
    {
        $foreign = Origin::create(['name' => 'MA']);
        $this->choose('Supervisor', $this->employee('SPV', $foreign), $foreign)->assertForbidden();
        $this->assertDatabaseCount('pivots', 0);
    }

    public function test_failed_database_write_returns_a_safe_string_and_not_an_exception_object(): void
    {
        $supervisor = $this->employee('SPV');
        Pivot::creating(function () {
            throw new \RuntimeException('Database fixture failure');
        });

        $response = $this->choose('Supervisor', $supervisor)->assertStatus(500)->assertJsonPath('status', 'error');
        $this->assertIsString($response->json('message'));
        $response->assertDontSee('Database fixture failure');
        $this->assertDatabaseCount('pivots', 0);
    }
}
