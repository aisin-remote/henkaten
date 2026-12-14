<?php

namespace Tests\Feature;

use App\Jobs\SendWhatsAppNotification;
use App\Models\Approval;
use App\Models\Employee;
use App\Models\Henkaten;
use App\Models\HenkatenManagement;
use App\Models\Line;
use App\Models\Origin;
use App\Models\Shift;
use App\Models\SystemSetting;
use App\Models\Troubleshoot;
use App\Models\User;
use App\Models\WhatsAppDelivery;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class HenkatenWhatsAppQueueTest extends TestCase
{
    use RefreshDatabase;

    private User $user;
    private Line $line;
    private HenkatenManagement $management;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::parse('2026-10-21 08:00:00'));
        $origin = Origin::create(['name' => 'DC']);
        $this->line = Line::create([
            'name' => 'DCAA01', 'origin_id' => $origin->id, 'photo' => 'AS1.png', 'total_emp' => 6,
            'status_man' => 'running', 'status_machine' => 'running',
            'status_method' => 'running', 'status_material' => 'running',
        ]);
        $this->management = HenkatenManagement::create(['4M' => 'machine', 'henkaten_item' => 'Mesin', 'origin_id' => $origin->id]);
        Shift::create(['name' => 'Shift 1', 'time_start' => '06:00:00', 'time_end' => '14:15:00']);
        $this->user = User::create([
            'name' => 'Leader', 'npk' => '123456', 'role' => 'LDR',
            'password' => bcrypt('test'), 'origin_id' => $origin->id,
        ]);
        config([
            'queue.default' => 'sync',
            'services.whatsapp.url' => 'https://wa.example.test/send',
            'services.whatsapp.api_key' => 'test-only',
            'services.whatsapp.groups' => [$origin->id => 'dc@g.us'],
        ]);
        Http::preventStrayRequests();
        Http::fake(['*' => Http::response([
            'message' => 'Perangkat tidak ditemukan!', 'status' => 500, 'success' => false,
        ], 500)]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_gateway_failure_does_not_rollback_input_even_with_sync_as_default(): void
    {
        // MySQL memberi enum NOT NULL nilai pertama saat kolom tidak dikirim;
        // SQLite test tidak punya default implisit tersebut.
        Approval::creating(function (Approval $approval) {
            $approval->status ??= 'Leader';
        });
        $this->actingAs($this->user)->post(route('dashboard.storeHenkaten'), [
            'origin' => $this->line->origin_id, 'line' => $this->line->id,
            'type' => 'machine', 'status' => 'henkaten', 'category' => 'Other',
            'henkatenManagement' => $this->management->id, 'abnormality' => 'Sensor error',
            'unplanned' => '10/21/2026 - 10/21/2026',
            '_draft_key' => 'hk-draft:test:new',
        ])->assertRedirect();
        $this->assertNull(session('error'), (string) session('error'));
        $this->assertSame('Data berhasil disimpan!', session('success'));
        $this->assertSame('hk-draft:test:new', session('draft_cleared'));

        Http::assertNothingSent();
        $this->assertDatabaseCount('henkatens', 1);
        $this->assertDatabaseCount('approvals', 1);
        $this->assertDatabaseCount('jobs', 1);
        $this->assertSame('henkaten', $this->line->fresh()->status_machine);

        // The real worker receives the same 500 response as in the screenshot.
        foreach ([0, 60, 300] as $delay) {
            Carbon::setTestNow(now()->addSeconds($delay));
            $this->artisan('queue:work', ['connection' => 'database', '--once' => true, '--sleep' => 0])->assertSuccessful();
        }
        Http::assertSentCount(3);
        $this->assertDatabaseCount('jobs', 0);
        $this->assertDatabaseCount('failed_jobs', 1);
        $this->assertDatabaseHas('henkatens', ['abnormality' => 'Sensor error', 'is_done' => '0']);
        $this->assertSame('henkaten', $this->line->fresh()->status_machine);
    }

    public function test_new_body_alert_queues_its_configured_group(): void
    {
        $body = Origin::create(['name' => 'BODY']);
        $this->line->update(['origin_id' => $body->id]);
        $this->management->update(['origin_id' => $body->id]);
        $this->user->update(['origin_id' => $body->id]);
        $phone = '120363000000000002@g.us';
        config(['services.whatsapp.groups.'.$body->id => $phone]);
        Approval::creating(function (Approval $approval) {
            $approval->status ??= 'Leader';
        });

        $this->actingAs($this->user)->post(route('dashboard.storeHenkaten'), [
            'origin' => $body->id, 'line' => $this->line->id,
            'type' => 'machine', 'status' => 'henkaten', 'category' => 'Other',
            'henkatenManagement' => $this->management->id, 'abnormality' => 'Sensor error',
            'unplanned' => '10/21/2026 - 10/21/2026',
        ])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertNull(session('error'), (string) session('error'));
        $this->assertSame('Data berhasil disimpan!', session('success'));

        $this->assertDatabaseHas('whatsapp_deliveries', [
            'henkaten_id' => Henkaten::sole()->id, 'kind' => 'incident', 'status' => 'queued', 'phone' => $phone,
        ]);
        $this->assertDatabaseCount('jobs', 1);
        Http::assertNothingSent();
    }

    public function test_approval_is_saved_without_contacting_the_broken_gateway(): void
    {
        $incident = Henkaten::create([
            'line_id' => $this->line->id, '4M' => 'machine', 'status' => 'henkaten',
            'date' => now(), 'is_done' => '0', 'abnormality' => 'Sensor error',
        ]);
        Approval::create(['henkaten_id' => $incident->id, 'status' => 'Leader']);
        $this->actingAs($this->user)->post(route('dashboard.troubleshootApproval'), [
            'henkaten_id' => $incident->id, 'origin' => $this->line->origin_id,
        ])->assertRedirect()->assertSessionHas('success')->assertSessionMissing('error');

        Http::assertNothingSent();
        $this->assertDatabaseHas('henkatens', ['id' => $incident->id, 'is_done' => '1']);
        $this->assertDatabaseHas('approvals', ['henkaten_id' => $incident->id, 'ldr' => $this->user->name]);
        $this->assertDatabaseCount('jobs', 1);
    }

    public function test_notification_is_not_enqueued_when_transaction_rolls_back(): void
    {
        DB::beginTransaction();
        SendWhatsAppNotification::dispatch('Test', 'dc@g.us');
        $this->assertDatabaseCount('jobs', 0);
        DB::rollBack();
        $this->assertDatabaseCount('jobs', 0);
        Http::assertNothingSent();
    }

    public function test_first_approval_creates_the_missing_record_and_clears_the_leaders_action(): void
    {
        $incident = Henkaten::create([
            'line_id' => $this->line->id, '4M' => 'machine', 'status' => 'stop',
            'date' => now(), 'is_done' => '0', 'abnormality' => 'Kasus lama',
        ]);
        Troubleshoot::create([
            'henkaten_id' => $incident->id, 'troubleshoot' => 'Penanganan tercatat',
            'result_check' => 'ok', 'inspection_report' => 'no need',
            'before_treatment' => 'ng', 'after_treatment' => 'ok',
        ]);
        $actions = route('history', ['originId' => $this->line->origin_id, 'status' => 'mine']);
        $this->actingAs($this->user)->get($actions)->assertOk()->assertViewHas('myActionTotal', 1);
        $this->assertDatabaseCount('approvals', 0);

        $route = route('dashboard.troubleshootApproval');
        $payload = ['henkaten_id' => $incident->id];
        $this->post($route, $payload)->assertSessionHas('success')->assertSessionMissing('error');
        $this->assertDatabaseHas('approvals', ['henkaten_id' => $incident->id, 'status' => 'Leader', 'ldr' => $this->user->name]);
        $this->assertSame('1', $incident->fresh()->is_done);
        $this->get($actions)->assertOk()->assertViewHas('myActionTotal', 0);

        $this->post($route, $payload)->assertSessionHas('error', 'Persetujuan tahap ini sudah tercatat.');
        $this->assertDatabaseCount('approvals', 1);
        $this->assertDatabaseCount('whatsapp_deliveries', 1);
        $this->assertDatabaseCount('jobs', 1);
        Http::assertNothingSent();
    }

    public function test_approval_cannot_skip_a_missing_leader_signature(): void
    {
        $incident = Henkaten::create([
            'line_id' => $this->line->id, '4M' => 'machine', 'status' => 'stop', 'date' => now(), 'is_done' => '0',
        ]);
        $this->user->update(['role' => 'SPV']);
        $this->actingAs($this->user)->post(route('dashboard.troubleshootApproval'), ['henkaten_id' => $incident->id])
            ->assertSessionHas('error', 'Persetujuan tahap sebelumnya belum tercatat.')
            ->assertSessionMissing('success');
        $this->assertDatabaseCount('approvals', 0);
        $this->assertSame('0', $incident->fresh()->is_done);
        $this->assertDatabaseCount('jobs', 0);
    }

    public function test_approval_is_rolled_back_when_saving_case_status_fails(): void
    {
        $incident = Henkaten::create([
            'line_id' => $this->line->id, '4M' => 'machine', 'status' => 'stop', 'date' => now(), 'is_done' => '0',
        ]);
        Henkaten::updating(fn (Henkaten $record) => $record->isDirty('is_done') ? false : null);

        $this->actingAs($this->user)->post(route('dashboard.troubleshootApproval'), ['henkaten_id' => $incident->id])
            ->assertSessionHas('error')->assertSessionMissing('success');

        $this->assertDatabaseCount('approvals', 0);
        $this->assertSame('0', $incident->fresh()->is_done);
        $this->assertDatabaseCount('jobs', 0);
        $this->assertDatabaseCount('whatsapp_deliveries', 0);
    }

    public function test_body_approval_uses_its_line_group_even_with_a_stale_form_origin(): void
    {
        $dc = $this->line->origin_id;
        $body = Origin::create(['name' => 'BODY']);
        $this->line->update(['origin_id' => $body->id]);
        SystemSetting::create(['origin_id' => $body->id, 'key' => SystemSetting::WHATSAPP_GROUP_ID, 'value' => '120363000000000002@g.us']);
        $incident = Henkaten::create(['line_id' => $this->line->id, '4M' => 'machine', 'status' => 'henkaten',
            'date' => now(), 'is_done' => '0', 'abnormality' => 'Sensor error']);
        Approval::create(['henkaten_id' => $incident->id, 'status' => 'Leader']);
        $payload = ['henkaten_id' => $incident->id, 'origin' => $dc];
        $this->actingAs($this->user)->post(route('dashboard.troubleshootApproval'), $payload)->assertForbidden();
        $this->assertDatabaseCount('whatsapp_deliveries', 0);
        $this->assertSame('0', $incident->fresh()->is_done);

        $this->user->update(['origin_id' => json_encode([$dc, $body->id])]);
        $this->post(route('dashboard.troubleshootApproval'), $payload)
            ->assertRedirect()->assertSessionHas('success')->assertSessionMissing('error');
        $delivery = WhatsAppDelivery::sole();
        $this->assertSame('120363000000000002@g.us', $delivery->phone);
        $this->assertStringContainsString('/henkaten/'.$incident->id, $delivery->message);
        Http::assertNothingSent();
    }

    public function test_man_approval_queues_every_operator_replacement_in_one_message(): void
    {
        $incident = Henkaten::create([
            'line_id' => $this->line->id, '4M' => 'man', 'status' => 'henkaten',
            'date' => now(), 'is_done' => '0', 'abnormality' => 'Pergantian MP',
        ]);
        Approval::create(['henkaten_id' => $incident->id, 'status' => 'Leader']);
        $employees = collect(['Rama', 'Fajar', 'Agus', 'Jeri'])->map(fn ($name, $index) => Employee::create([
            'name' => $name, 'npk' => '00300'.$index, 'role' => 'Operator', 'status' => 'active',
            'photo' => 'test.png', 'origin_id' => $this->line->origin_id,
        ]));
        foreach ([[0, 1], [2, 3]] as [$before, $after]) {
            Troubleshoot::create([
                'henkaten_id' => $incident->id, 'troubleshoot' => 'Ganti MP dan briefing pekerjaan',
                'employee_before_id' => $employees[$before]->id, 'employee_after_id' => $employees[$after]->id,
                'result_check' => 'ok', 'inspection_report' => 'no need',
                'before_treatment' => 'ng', 'after_treatment' => 'ok', 'done_by' => $employees[0]->id,
            ]);
        }

        $this->actingAs($this->user)->post(route('dashboard.troubleshootApproval'), [
            'henkaten_id' => $incident->id, 'origin' => $this->line->origin_id,
        ])->assertRedirect()->assertSessionHas('success')->assertSessionMissing('error');

        $delivery = WhatsAppDelivery::sole();
        $this->assertSame('approval', $delivery->kind);
        $this->assertSame(2, substr_count($delivery->message, 'MP DIGANTI'));
        foreach ($employees as $employee) {
            $this->assertStringContainsString($employee->name.' (NPK '.$employee->npk.')', $delivery->message);
        }
        $this->assertStringContainsString("MP DIGANTI         : Rama (NPK 003000)\nMP PENGGANTI       : Fajar (NPK 003001)", $delivery->message);
        $this->assertDatabaseCount('jobs', 1);
        Http::assertNothingSent();
    }

    public function test_worker_sends_successfully_after_commit(): void
    {
        Http::swap(new \Illuminate\Http\Client\Factory());
        Http::preventStrayRequests();
        Http::fake(['*' => Http::response(['success' => true])]);
        DB::beginTransaction();
        SendWhatsAppNotification::dispatch('Test', 'dc@g.us');
        $this->assertDatabaseCount('jobs', 0);
        DB::commit();
        $this->assertDatabaseCount('jobs', 1);
        Http::assertNothingSent();
        $this->artisan('queue:work', ['connection' => 'database', '--once' => true, '--sleep' => 0])->assertSuccessful();
        Http::assertSentCount(1);
        $this->assertDatabaseCount('jobs', 0);
        $this->assertDatabaseCount('failed_jobs', 0);
    }
}
