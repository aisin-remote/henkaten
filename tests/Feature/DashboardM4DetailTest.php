<?php

namespace Tests\Feature;

use App\Models\Henkaten;
use App\Models\Line;
use App\Models\Origin;
use App\Models\Shift;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DashboardM4DetailTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    public function test_kartu_4m_membuka_detail_problem_aktif_per_line(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-10-12 08:00:00'));

        $origin = Origin::create(['name' => 'DC']);
        $line = Line::create([
            'name' => 'DCAA01',
            'origin_id' => $origin->id,
            'status_man' => 'running',
            'status_machine' => 'henkaten',
            'status_method' => 'running',
            'status_material' => 'running',
            'photo' => 'AS1.png',
            'total_emp' => 6,
        ]);
        $shift = Shift::create([
            'name' => 'Shift 1',
            'time_start' => '06:00:00',
            'time_end' => '14:15:00',
        ]);
        Henkaten::create([
            'line_id' => $line->id,
            'shift_id' => $shift->id,
            '4M' => 'machine',
            'status' => 'henkaten',
            'abnormality' => 'Getaran spindle melebihi batas',
            'date' => now(),
            'is_done' => '0',
        ]);
        $user = User::create([
            'name' => 'Manager',
            'npk' => '123456',
            'role' => 'MGR',
            'password' => bcrypt('rahasia'),
            'origin_id' => $origin->id,
        ]);

        $response = $this->actingAs($user)->get('/dashboard/'.$origin->id);

        $response
            ->assertOk()
            ->assertSee('data-bs-target="#dashboardM4MachineModal"', false)
            ->assertSeeText('1 line perlu perhatian')
            ->assertSeeText('DCAA01')
            ->assertSeeText('Getaran spindle melebihi batas')
            ->assertSee(route('dashboard.line', [
                'lineId' => $line->id,
                'originId' => $origin->id,
            ]), false);
    }
}
