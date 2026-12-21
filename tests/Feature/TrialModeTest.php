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
        foreach (['/dashboard', '/history', '/origins', '/admin', '/auto-update', '/employee/attendance/store?npk=900001', '/dashboard/updateStatus/anything', '/line/production/machines/map'] as $url) {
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
                    'line' => 'line-1', 'employeeEdit', 'employeeDetail' => 'emp-1', 'minimumEdit' => 'minimum-1', 'machineHistory' => 'machine-1', default => null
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
            $this->assertDoesNotMatchRegularExpression('/\b(?:from|into|update|join)\s+["`]*(origins|lines|machines|machine_map_positions|henkaten_references|henkaten_number_sequences|employees|henkatens|approvals|jobs)\b/i', $query['query']);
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

    public function test_multiple_selections_render_in_trial_history_details_and_report_without_database_writes(): void
    {
        $this->travelTo(\Carbon\Carbon::parse('2026-11-19 08:00:00'));
        $this->actingAs($this->trialUser());
        $snapshot = json_decode(file_get_contents(base_path('tests/Fixtures/trial-state.json')), true);
        $snapshot['incidents'][0]['categories'] = ['Cost Issue', 'Quality Issue'];
        $snapshot['incidents'][0]['tables'] = [
            ['id' => 'table-one', 'table_no' => 'HK-01', 'henkaten_item' => 'Cek sensor'],
            ['id' => 'table-two', 'table_no' => 'HK-02', 'henkaten_item' => 'Ganti tool'],
        ];
        foreach (['line', 'history', 'report'] as $page) {
            $response = $this->postJson(route('trial.render'), ['state' => $snapshot, 'page' => $page,
                'id' => 'line-1', 'query' => ['month' => '2026-11']]);
            $response->assertOk();
            $html = $response->json('html');
            $this->assertTrue(str_contains($html, 'Quality Issue'), $page);
            if ($page === 'history') {
                $this->assertTrue(str_contains($html, 'HK-01, HK-02'), $page);
            } elseif ($page === 'line') {
                $this->assertTrue(str_contains($html, 'Ganti tool · Table no. HK-02'), $page);
            }
        }
        $this->assertDatabaseCount('henkatens', 0);
    }

    public function test_trial_report_uses_the_same_handling_and_approval_calculations(): void
    {
        $this->travelTo(\Carbon\Carbon::parse('2026-11-23 18:00:00'));
        $this->actingAs($this->trialUser());
        $snapshot = json_decode(file_get_contents(base_path('tests/Fixtures/trial-state.json')), true);
        $snapshot['incidents'][0] = array_replace($snapshot['incidents'][0], [
            'date' => '2026-11-23T08:00:00+07:00', 'closedAt' => '2026-11-23T14:00:00+07:00',
            'troubleshoot' => array_replace($snapshot['incidents'][1]['troubleshoot'], ['date' => '2026-11-23T10:00:00+07:00']),
            'approvalLevel' => 'Leader', 'approvals' => ['Leader' => ['name' => 'Leader Contoh']],
        ]);
        $snapshot['incidents'][1] = array_replace($snapshot['incidents'][1], [
            'date' => '2026-11-23T09:00:00+07:00', 'closedAt' => null,
            'troubleshoot' => array_replace($snapshot['incidents'][1]['troubleshoot'], ['date' => '2026-11-23T13:00:00+07:00']),
            'approvalLevel' => 'Supervisor', 'approvals' => ['Leader' => ['name' => 'Leader Contoh']],
        ]);
        $snapshot['incidents'][2] = array_replace($snapshot['incidents'][2], [
            'date' => '2026-11-23T07:00:00+07:00', 'closedAt' => null, 'troubleshoot' => null, 'approvals' => [],
        ]);

        DB::enableQueryLog();
        $response = $this->postJson(route('trial.render'), ['state' => $snapshot, 'page' => 'report', 'query' => ['month' => '2026-11']]);
        $response->assertOk();
        $html = $response->json('html');
        foreach (['3,0 jam', '4,0 jam', '6,0 jam', '5,0 jam', 'masih menunggu'] as $text) {
            $this->assertStringContainsString($text, $html);
        }
        foreach (DB::getQueryLog() as $query) {
            $this->assertDoesNotMatchRegularExpression('/\b(?:from|into|update|join)\s+["`]*(henkatens|troubleshoots|approvals|jobs)\b/i', $query['query']);
        }
        DB::disableQueryLog();
        $this->assertDatabaseCount('henkatens', 0);
        $this->assertDatabaseCount('jobs', 0);
    }

    public function test_trial_man_recommendations_and_manpower_report_use_browser_data(): void
    {
        $this->travelTo(\Carbon\Carbon::parse('2026-11-19 08:30:00'));
        $this->actingAs($this->trialUser());
        $snapshot = json_decode(file_get_contents(base_path('tests/Fixtures/trial-state.json')), true);
        $snapshot['skills'][] = array_replace($snapshot['skills'][0], ['id' => 'higher', 'level' => 3]);
        $snapshot['skills'][] = array_replace($snapshot['skills'][0], ['id' => 'lower', 'level' => 1]);
        $snapshot['employees'][1]['skillIds'] = ['lower'];
        $snapshot['employees'][2]['skillIds'] = ['higher'];
        $snapshot['incidents'][] = array_replace($snapshot['incidents'][1], [
            'id' => 'backup-case', 'lineId' => 'line-1',
            'manPeriod' => ['startsAt' => '2026-11-19T08:00', 'expectedEndAt' => '2026-11-19T09:00', 'endedAt' => null],
            'replacements' => [['beforeId' => 'emp-1', 'afterId' => 'emp-3', 'kind' => 'operator']],
        ]);
        $line = $this->postJson(route('trial.render'), ['state' => $snapshot, 'page' => 'line', 'id' => 'line-1'])->assertOk()->json('html');
        preg_match('/<optgroup label="Memenuhi minimum skill">(.*?)<\/optgroup>/s', $line, $group);
        $this->assertStringContainsString('value="emp-3"', $group[1] ?? '');
        $this->assertStringNotContainsString('value="emp-2"', $group[1] ?? '');
        $report = $this->postJson(route('trial.render'), ['state' => $snapshot, 'page' => 'report', 'query' => ['month' => '2026-11']])
            ->assertOk()->json('html');
        $this->assertStringContainsString('Manpower Analytics', $report);
        $this->assertStringContainsString('Operator Contoh C', $report);
        $this->assertStringContainsString('30 menit', $report);
        $this->assertDatabaseCount('henkatens', 0);
    }

    public function test_trial_origin_whatsapp_settings_are_rendered_from_browser_data_only(): void
    {
        $this->actingAs($this->trialUser());
        $snapshot = json_decode(file_get_contents(base_path('tests/Fixtures/trial-state.json')), true);
        $snapshot['role'] = 'ADMIN';
        $snapshot['settings']['whatsappGroups'] = ['origin-1' => '120363000000000002@g.us'];
        DB::enableQueryLog();
        $this->postJson(route('trial.render'), ['state' => $snapshot, 'page' => 'origins'])->assertOk()
            ->assertJsonPath('html', fn ($html) => str_contains($html, 'data-wa-group="120363000000000002@g.us"'));
        foreach (DB::getQueryLog() as $query) {
            $this->assertDoesNotMatchRegularExpression('/\b(?:from|into|update|join)\s+["`]*(system_settings|origins|jobs)\b/i', $query['query']);
        }
        DB::disableQueryLog();
        $this->assertDatabaseCount('system_settings', 0);
        $this->assertDatabaseCount('jobs', 0);
    }

    public function test_trial_attendance_history_can_open_a_previous_day_without_production_queries(): void
    {
        $this->travelTo(\Carbon\Carbon::parse('2026-11-19 08:00:00'));
        $this->actingAs($this->trialUser());
        $snapshot = json_decode(file_get_contents(base_path('tests/Fixtures/trial-state.json')), true);
        $snapshot['shiftId'] = 'shift-3';
        $snapshot['attendance'][0]['date'] = '2026-11-18';
        $snapshot['attendance'][0]['timeIn'] = '2026-11-18T06:12:00+07:00';
        $snapshot['attendance'][0]['timeOut'] = '2026-11-18T14:15:00+07:00';
        DB::enableQueryLog();
        $this->postJson(route('trial.render'), ['state' => $snapshot, 'page' => 'attendanceHistory', 'query' => ['date' => '2026-11-18']])
            ->assertOk()->assertJsonPath('html', fn ($html) => str_contains($html, 'Riwayat attendance') && str_contains($html, '06:12') && str_contains($html, '14:15'));
        foreach (DB::getQueryLog() as $query) {
            $this->assertDoesNotMatchRegularExpression('/\b(?:from|into|update|join)\s+["`]*(attendance|pic_attendance|employee_active|pic_active|employees|lines|origins)\b/i', $query['query']);
        }
        DB::disableQueryLog();
        $this->assertDatabaseCount('attendance', 0);
    }
}
