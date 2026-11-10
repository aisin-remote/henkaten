<?php

namespace Tests\Feature;

use App\Models\Henkaten;
use App\Models\Approval;
use App\Models\Line;
use App\Models\Origin;
use App\Models\Shift;
use App\Models\User;
use App\Models\Troubleshoot;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DashboardLatestIncidentsTest extends TestCase
{
    use RefreshDatabase;

    private Origin $origin;
    private Line $line;
    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::parse('2026-10-21 13:00:00'));
        foreach ([['Shift 1', '06:00:00', '14:15:00'], ['Shift 2', '14:16:00', '22:15:00'], ['Shift 3', '22:16:00', '06:00:00']] as [$name, $start, $end]) {
            Shift::create(['name' => $name, 'time_start' => $start, 'time_end' => $end]);
        }
        $this->origin = Origin::create(['name' => 'DC']);
        $this->line = $this->makeLine($this->origin, 'DCAA01');
        $this->user = User::create([
            'name' => 'Manager', 'npk' => '123456', 'role' => 'MGR',
            'password' => bcrypt('test'), 'origin_id' => $this->origin->id,
        ]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_full_dashboard_and_live_show_the_two_latest_incidents_including_solved_henkaten(): void
    {
        $this->incident('Older open problem', '2026-10-20 08:00:00');
        $done = $this->incident('Solved henkaten on this shift', '2026-10-21 10:00:00', true);
        $latest = $this->incident('Latest stop', '2026-10-21 11:00:00', false, 'stop');
        // A recent insertion must not push a more recent actual incident out.
        $this->incident('Backdated entry', '2026-10-19 08:00:00')->update(['created_at' => now()]);
        $foreignLine = $this->makeLine(Origin::create(['name' => 'MA']), 'MA001');
        $this->incident('Other origin', '2026-10-21 12:00:00')->update(['line_id' => $foreignLine->id]);

        foreach (['dashboard.index', 'dashboard.live'] as $route) {
            $response = $this->actingAs($this->user)->get(route($route, $this->origin->id));
            $response->assertOk()->assertViewHas('histories', fn ($items) => $items->pluck('id')->all() === [$latest->id, $done->id]);
            $response->assertSeeText('Kejadian terakhir')->assertSeeText('Selesai')
                ->assertSeeText('Menunggu troubleshoot')->assertDontSeeText('Kejadian aktif');
        }
    }

    public function test_solved_incident_disappears_at_the_next_shift_but_open_incident_remains(): void
    {
        $open = $this->incident('Still open', '2026-10-20 08:00:00');
        $done = $this->incident('Done during shift one', '2026-10-21 10:00:00', true);
        Carbon::setTestNow(Carbon::parse('2026-10-21 14:15:59'));
        $this->assertIncidentIds([$done->id, $open->id]);
        Carbon::setTestNow(Carbon::parse('2026-10-21 14:16:00'));
        $this->assertIncidentIds([$open->id]);
    }

    public function test_full_dashboard_and_live_distinguish_waiting_for_troubleshoot_and_approval(): void
    {
        $this->incident('Not handled yet', '2026-10-21 10:00:00');
        $pending = $this->incident('Handled and awaiting approval', '2026-10-21 11:00:00');
        $this->troubleshoot($pending);

        foreach (['dashboard.index', 'dashboard.live'] as $route) {
            $response = $this->actingAs($this->user)->get(route($route, $this->origin->id))->assertOk();
            $response->assertSee('<span class="badge bg-light-danger">Menunggu troubleshoot</span>', false)
                ->assertSee('<span class="badge bg-light-warning">Menunggu approval</span>', false)
                ->assertDontSeeText('Belum selesai');
        }

        Approval::create(['henkaten_id' => $pending->id, 'status' => 'Leader', 'ldr' => null]);
        $this->actingAs($this->user)->get(route('dashboard.live', $this->origin->id))
            ->assertOk()->assertSee('<span class="badge bg-light-warning">Menunggu approval</span>', false);
    }

    public function test_done_flag_alone_does_not_mark_incomplete_approval_as_finished(): void
    {
        $pending = $this->incident('Incomplete supervisor approval', '2026-10-21 11:00:00', true);
        $pending->approval()->update(['status' => 'Supervisor', 'spv' => null]);

        foreach (['dashboard.index', 'dashboard.live'] as $route) {
            $response = $this->actingAs($this->user)->get(route($route, $this->origin->id))->assertOk();
            $incidents = explode('<h2>Kejadian terakhir</h2>', $response->getContent(), 2)[1];
            $incidents = explode('<h2>Semua line</h2>', $incidents, 2)[0];
            $this->assertStringContainsString('<span class="badge bg-light-warning">Menunggu approval</span>', $incidents);
            $this->assertStringNotContainsString('<span class="badge bg-light-success">Selesai</span>', $incidents);
        }
    }

    public function test_solved_shift_three_incident_survives_midnight_and_expires_at_six_am(): void
    {
        $open = $this->incident('Unsolved overnight', '2026-10-19 08:00:00');
        $done = $this->incident('Night shift solved', '2026-10-20 23:00:00', true);
        Carbon::setTestNow(Carbon::parse('2026-10-20 23:59:59'));
        $this->assertIncidentIds([$done->id, $open->id]);
        Carbon::setTestNow(Carbon::parse('2026-10-21 00:00:00'));
        $this->assertIncidentIds([$done->id, $open->id]);
        Carbon::setTestNow(Carbon::parse('2026-10-21 05:59:59'));
        $this->assertIncidentIds([$done->id, $open->id]);
        Carbon::setTestNow(Carbon::parse('2026-10-21 06:00:00'));
        $this->assertIncidentIds([$open->id]);
    }

    public function test_old_incident_solved_now_remains_until_the_current_shift_ends(): void
    {
        $old = $this->incident('Old incident solved now', '2026-10-19 08:00:00');
        $old->update(['is_done' => '1']);
        $this->assertIncidentIds([$old->id]);
        Carbon::setTestNow(Carbon::parse('2026-10-21 14:16:00'));
        $this->assertIncidentIds([]);
    }

    public function test_solved_previous_shift_and_future_incidents_are_not_displayed(): void
    {
        $this->incident('Previous shift done', '2026-10-21 05:00:00', true);
        $this->incident('Future event', '2026-10-21 18:00:00');
        $this->assertIncidentIds([]);
        $this->actingAs($this->user)->get(route('dashboard.live', $this->origin->id))
            ->assertOk()->assertSeeText('Belum ada kejadian yang perlu ditampilkan.');
    }

    private function assertIncidentIds(array $ids): void
    {
        $this->actingAs($this->user)->get(route('dashboard.live', $this->origin->id))
            ->assertOk()->assertViewHas('histories', fn ($items) => $items->pluck('id')->all() === $ids);
    }

    private function incident(string $description, string $date, bool $done = false, string $status = 'henkaten'): Henkaten
    {
        $incident = Henkaten::create([
            'line_id' => $this->line->id, '4M' => 'machine', 'status' => $status,
            'category' => 'Other', 'abnormality' => $description,
            'date' => $date, 'created_at' => $date, 'updated_at' => $date,
            'is_done' => $done ? '1' : '0',
        ]);

        if ($done) {
            $this->troubleshoot($incident);
            Approval::create(['henkaten_id' => $incident->id, 'status' => 'Leader', 'ldr' => 'Leader']);
        }

        return $incident;
    }

    private function troubleshoot(Henkaten $incident): void
    {
        Troubleshoot::create([
            'henkaten_id' => $incident->id, 'troubleshoot' => 'Perbaikan mesin',
            'result_check' => 'ok', 'inspection_report' => 'no need',
            'before_treatment' => 'ng', 'after_treatment' => 'ok',
        ]);
    }

    private function makeLine(Origin $origin, string $name): Line
    {
        return Line::create([
            'name' => $name, 'origin_id' => $origin->id,
            'status_man' => 'running', 'status_machine' => 'henkaten',
            'status_method' => 'running', 'status_material' => 'running',
            'photo' => 'AS1.png', 'total_emp' => 6,
        ]);
    }
}
