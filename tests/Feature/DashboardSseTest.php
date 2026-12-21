<?php

namespace Tests\Feature;

use App\Models\Employee;
use App\Models\Line;
use App\Models\MhActive;
use App\Models\Origin;
use App\Models\Shift;
use App\Models\User;
use App\Services\DashboardNotifier;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DashboardSseTest extends TestCase
{
    use RefreshDatabase;

    public function test_dashboard_listens_to_sse_and_live_endpoint_only_renders_operational_status(): void
    {
        [$origin, $user] = $this->dashboardUser();

        $dashboard = $this->actingAs($user)->get(route('dashboard.index', $origin->id));

        $dashboard
            ->assertOk()
            ->assertSee('id="dashboardLive"', false)
            ->assertSee('js/dashboard-live.js', false)
            ->assertDontSee('new Pusher', false)
            ->assertDontSee('pusher.min.js', false);

        $partial = $this->actingAs($user)->get(route('dashboard.live', $origin->id));

        $partial
            ->assertOk()
            ->assertSeeText('RUNNING')
            ->assertSeeText('Status 4M')
            ->assertDontSeeText('Briefing shift');
    }

    public function test_dashboard_stream_is_an_authenticated_event_stream(): void
    {
        config(['dashboard.sse_seconds' => 0]);
        [$origin, $user] = $this->dashboardUser();

        $this->get(route('dashboard.stream', $origin->id))->assertRedirect('/login');

        $response = $this->actingAs($user)->get(route('dashboard.stream', $origin->id).'?last=stale');

        $response
            ->assertOk()
            ->assertHeader('content-type', 'text/event-stream; charset=UTF-8')
            ->assertHeader('x-accel-buffering', 'no');

        $this->assertStringContainsString('event: DashboardUpdated', $response->streamedContent());
    }

    public function test_mh_readiness_counts_covered_lines_instead_of_assignments(): void
    {
        $this->travelTo(now()->startOfDay()->setTime(8, 0));
        [$origin, $user] = $this->dashboardUser();
        $first = Line::sole();
        $second = Line::create(['name' => 'DCAA02', 'origin_id' => $origin->id]);
        $shift = Shift::create(['name' => 'Shift 1', 'time_start' => '06:00:00', 'time_end' => '14:00:00']);
        foreach (['000001', '000002'] as $npk) {
            $employee = Employee::create(['name' => 'Operator '.$npk, 'npk' => $npk, 'origin_id' => $origin->id,
                'role' => 'Operator', 'status' => 'active', 'photo' => '']);
            $assignment = MhActive::create(['employee_id' => $employee->id, 'line_id' => $first->id, 'shift_id' => $shift->id,
                'active_from' => now()->toDateString(), 'expired_at' => now()->toDateString()]);
        }

        $this->actingAs($user);
        foreach (['dashboard.index', 'dashboard.live'] as $route) {
            $this->get(route($route, $origin))->assertOk()
                ->assertSee('<div class="d-label">MH</div><b>1<span class="unit">/2</span>', false)
                ->assertSeeText('1 line belum ada MH');
        }

        $assignment->update(['line_id' => $second->id]);
        $this->get(route('dashboard.live', $origin))->assertOk()
            ->assertSee('<div class="d-label">MH</div><b>2<span class="unit">/2</span>', false)
            ->assertDontSeeText('line belum ada MH');
    }

    public function test_dashboard_stream_uses_last_event_id_and_rejects_unassigned_origins(): void
    {
        config(['dashboard.sse_seconds' => 0]);
        [$origin, $user] = $this->dashboardUser();
        $otherOrigin = Origin::create(['name' => 'MA']);
        $notifier = app(DashboardNotifier::class);

        $this->actingAs($user)->get(route('dashboard.stream', $otherOrigin->id))->assertForbidden();

        $response = $this->withHeader('Last-Event-ID', $notifier->version())
            ->get(route('dashboard.stream', $origin->id).'?last=stale')->assertOk();
        $this->assertStringContainsString(': connected', $response->streamedContent());
        $this->assertStringNotContainsString('event: DashboardUpdated', $response->streamedContent());
    }

    public function test_idle_stream_releases_worker_after_one_check_by_default(): void
    {
        if (env('DASHBOARD_SSE_SECONDS') !== null) {
            $this->markTestSkipped('Server overrides the default stream duration.');
        }
        $this->assertSame(0, config('dashboard.sse_seconds'));
        [$origin, $user] = $this->dashboardUser();
        $this->mock(DashboardNotifier::class)->shouldReceive('version')->once()->andReturn('unchanged');

        $content = $this->actingAs($user)->get(route('dashboard.stream', $origin->id).'?last=unchanged')
            ->assertOk()->streamedContent();

        $this->assertStringContainsString('retry: 3000', $content);
        $this->assertStringNotContainsString('event: DashboardUpdated', $content);
    }

    public function test_open_stream_waits_for_a_new_version_and_only_emits_it_once(): void
    {
        config(['dashboard.sse_seconds' => 2]);
        [$origin, $user] = $this->dashboardUser();
        $notifier = $this->mock(DashboardNotifier::class);
        $notifier->shouldReceive('version')->times(3)->andReturn('before', 'after', 'after');

        $response = $this->actingAs($user)->get(route('dashboard.stream', $origin->id).'?last=before')->assertOk();
        $content = $response->streamedContent();

        $this->assertSame(1, substr_count($content, 'event: DashboardUpdated'));
        $this->assertStringContainsString("id: after\nevent: DashboardUpdated\ndata: {\"version\":\"after\"}\n\n", $content);
    }

    public function test_notifier_changes_dashboard_version_without_pusher(): void
    {
        $notifier = app(DashboardNotifier::class);
        $before = $notifier->version();

        $notifier->send();

        $this->assertNotSame($before, $notifier->version());
    }

    private function dashboardUser(): array
    {
        $origin = Origin::create(['name' => 'DC']);

        Line::create([
            'name' => 'DCAA01',
            'origin_id' => $origin->id,
            'status_man' => 'running',
            'status_machine' => 'running',
            'status_method' => 'running',
            'status_material' => 'running',
            'photo' => 'AS1.png',
            'total_emp' => 6,
        ]);

        $user = User::create([
            'name' => 'Manager',
            'npk' => '123456',
            'role' => 'MGR',
            'password' => bcrypt('rahasia'),
            'origin_id' => $origin->id,
        ]);

        return [$origin, $user];
    }
}
