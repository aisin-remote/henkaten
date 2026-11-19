<?php

namespace Tests\Feature;

use App\Jobs\SendWhatsAppNotification;
use App\Models\Origin;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class TrialModeTest extends TestCase
{
    use RefreshDatabase;

    private function trialUser(): User
    {
        return User::create([
            'npk' => '999900', 'name' => 'Trial', 'role' => 'MGR',
            'origin_id' => '[]', 'password' => bcrypt('trial-test-password'), 'is_trial' => true,
        ]);
    }

    public function test_trial_login_ignores_production_intended_url_and_loads_only_local_seed_assets(): void
    {
        $trial = $this->trialUser();
        $origin = Origin::create(['name' => 'INTERNAL PRODUCTION NAME']);
        $this->withSession(['url.intended' => route('dashboard.index', $origin)])
            ->post(route('login.authenticate'), ['npk' => $trial->npk, 'password' => 'trial-test-password'])
            ->assertRedirect(route('trial.index'));

        DB::enableQueryLog();
        $this->get(route('trial.index'))->assertOk()->assertSeeText('Mode trial')
            ->assertSee('trial-app.js')->assertDontSeeText('INTERNAL PRODUCTION NAME');
        $queries = DB::getQueryLog();
        DB::disableQueryLog();
        foreach ($queries as $query) {
            $this->assertDoesNotMatchRegularExpression('/from\s+["`]*(origins|lines|employees|henkatens|approvals)\b/i', $query['query']);
        }
    }

    public function test_trial_cannot_reach_production_reads_writes_or_legacy_get_mutations(): void
    {
        Bus::fake();
        Http::preventStrayRequests();
        $this->actingAs($this->trialUser());
        $originCount = Origin::count();
        foreach (['/dashboard', '/history', '/origins', '/admin', '/auto-update', '/employee/attendance/store?npk=900001', '/dashboard/updateStatus/anything'] as $url) {
            $this->get($url)->assertRedirect(route('trial.index'));
            $this->getJson($url)->assertForbidden();
        }
        $this->post('/dashboard/storeHenkaten', ['line' => 'production-line', 'abnormality' => 'trial'])->assertForbidden();
        $this->post('/register', ['npk' => '888888'])->assertForbidden();
        $this->post('/origins', ['name' => 'SHOULD NOT EXIST'])->assertForbidden();
        $this->delete('/dashboard/destroy')->assertForbidden();
        $this->patch('/origins/production/status', ['is_active' => false])->assertForbidden();
        $this->assertSame($originCount, Origin::count());
        $this->assertDatabaseCount('henkatens', 0);
        $this->assertDatabaseCount('jobs', 0);
        Bus::assertNotDispatched(SendWhatsAppNotification::class);
    }

    public function test_trial_can_logout_and_normal_users_cannot_open_trial(): void
    {
        $trial = $this->trialUser();
        $this->actingAs($trial)->post(route('logout.auth'))->assertRedirect(route('login.index'));
        $this->assertGuest();
        $trial->update(['is_trial' => false]);
        $this->actingAs($trial)->get(route('trial.index'))->assertForbidden();
        $this->postJson(route('trial.render'), [])->assertForbidden();
    }

    public function test_command_creates_only_a_trial_login_and_refuses_to_replace_an_existing_account(): void
    {
        $this->artisan('trial:create-user')->assertSuccessful();
        $account = User::where('npk', '999900')->sole();
        $this->assertTrue($account->isTrial());
        $this->assertSame([], $account->daftarOrigin());
        $this->assertDatabaseCount('origins', 0);
        $this->assertDatabaseCount('lines', 0);
        $this->artisan('trial:create-user')->assertFailed();
        $this->assertDatabaseCount('users', 1);
        $this->artisan('trial:create-user', ['npk' => User::SYSTEM_ADMIN_NPK])->assertFailed();
    }

    public function test_trial_uses_normal_page_templates_without_reading_or_writing_production_data(): void
    {
        $this->travelTo(\Carbon\Carbon::parse('2026-11-19 08:00:00'));
        $this->actingAs($this->trialUser());
        $snapshot = json_decode(file_get_contents(base_path('tests/Fixtures/trial-state.json')), true);
        $this->withoutExceptionHandling();
        $failures = [];
        DB::enableQueryLog();
        foreach (\App\Support\TrialViewData::PAGES as $page => $view) {
            try {
                $id = match ($page) {
                    'line' => 'line-1', 'employeeEdit', 'employeeDetail' => 'emp-1', 'minimumEdit' => 'minimum-1', default => null
                };
                $response = $this->postJson(route('trial.render'), ['state' => $snapshot, 'page' => $page, 'id' => $id]);
                $response->assertOk();
                $this->assertStringContainsString('app-scale-90', $response->json('html'), $page);
                $this->assertStringContainsString('trial-frame.js', $response->json('html'), $page);
            } catch (\Throwable $e) {
                $failures[] = $page.': '.$e->getMessage();
            }
        }
        $this->assertSame([], $failures);
        foreach (DB::getQueryLog() as $query) {
            $this->assertDoesNotMatchRegularExpression('/\b(?:from|into|update|join)\s+["`]*(origins|lines|employees|henkatens|approvals|jobs)\b/i', $query['query']);
        }
        DB::disableQueryLog();
        $this->assertDatabaseCount('henkatens', 0);
    }

    public function test_frame_post_renders_local_changes_without_persisting_the_simulated_role(): void
    {
        $this->travelTo(\Carbon\Carbon::parse('2026-11-19 08:00:00'));
        $user = $this->trialUser();
        $this->actingAs($user);
        $snapshot = json_decode(file_get_contents(base_path('tests/Fixtures/trial-state.json')), true);
        $snapshot['role'] = 'LDR';
        $snapshot['incidents'][] = array_replace($snapshot['incidents'][0], ['id' => 'local-repeat']);
        Bus::fake();
        Http::preventStrayRequests();

        $this->post(route('trial.render'), [
            'state' => json_encode($snapshot), 'page' => 'report', 'query' => json_encode(['month' => '2026-11']),
        ])->assertOk()->assertHeader('Cache-Control', 'no-store, private')
            ->assertSeeText('Analitik Henkaten')->assertSeeText('2 kali')->assertSee('trial-frame.js');

        $this->assertSame('MGR', auth()->user()->role);
        $this->assertSame('MGR', $user->fresh()->role);
        $this->assertDatabaseCount('henkatens', 0);
        $this->assertDatabaseCount('jobs', 0);
        Bus::assertNotDispatched(SendWhatsAppNotification::class);
    }
}
