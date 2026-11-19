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
}
