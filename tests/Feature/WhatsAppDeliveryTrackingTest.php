<?php

namespace Tests\Feature;

use App\Models\Approval;
use App\Models\Henkaten;
use App\Models\Line;
use App\Models\Origin;
use App\Models\User;
use App\Models\WhatsAppDelivery;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class WhatsAppDeliveryTrackingTest extends TestCase
{
    use RefreshDatabase;

    private Origin $origin;
    private Henkaten $incident;
    private User $inspector;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::parse('2026-10-26 08:00:00'));
        $this->origin = Origin::create(['name' => 'DC']);
        $this->incident = $this->incident($this->origin);
        $this->inspector = $this->user('111100', $this->origin);
        config(['queue.default' => 'sync', 'services.whatsapp.url' => 'https://wa.test/send', 'services.whatsapp.api_key' => 'private-test-api-key']);
        Http::preventStrayRequests();
        Http::fake(['*' => Http::response(['success' => true])]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_only_npk_111100_sees_the_monitor_and_can_read_or_retry(): void
    {
        $delivery = $this->delivery(['status' => 'failed']);
        $otherUser = $this->user('111101', $this->origin);
        $url = route('dashboard.line', ['lineId' => $this->incident->line_id, 'originId' => $this->origin->id]);
        $this->actingAs($otherUser)->get($url)->assertOk()->assertDontSee('data-wa-monitor', false)->assertDontSee('whatsapp-delivery-status.js');
        $this->get(route('whatsapp-deliveries.index', $this->incident->id))->assertForbidden();
        $this->post(route('whatsapp-deliveries.retry', $delivery->id))->assertForbidden();
        $this->assertDatabaseCount('jobs', 0);
        $this->actingAs($this->inspector)->get($url)->assertOk()->assertSee('data-wa-monitor', false)->assertSee('whatsapp-delivery-status.js');
        $this->getJson(route('whatsapp-deliveries.index', $this->incident->id))->assertOk()
            ->assertJsonPath('deliveries.0.label', 'Gagal')
            ->assertJsonMissingPath('deliveries.0.message')->assertJsonMissingPath('deliveries.0.phone');
    }

    public function test_npk_111100_still_cannot_read_or_retry_another_origin(): void
    {
        $other = $this->incident(Origin::create(['name' => 'MA']));
        $delivery = $this->delivery(['henkaten_id' => $other->id, 'status' => 'failed']);
        $this->actingAs($this->inspector)->getJson(route('whatsapp-deliveries.index', $other->id))->assertForbidden();
        $this->postJson(route('whatsapp-deliveries.retry', $delivery->id))->assertForbidden();
        $this->assertDatabaseCount('jobs', 0);
    }

    public function test_worker_records_gateway_acceptance_without_claiming_delivery_to_whatsapp(): void
    {
        $delivery = WhatsAppDelivery::enqueue($this->incident, 'incident', 'Original message', 'dc@g.us');
        Http::assertNothingSent();
        $this->assertSame('queued', $delivery->status);
        $this->work();
        $this->assertSame('accepted', $delivery->fresh()->status);
        $this->assertSame(1, $delivery->fresh()->attempts);
        $this->assertNotNull($delivery->fresh()->accepted_at);
        $this->actingAs($this->inspector)->getJson(route('whatsapp-deliveries.index', $this->incident->id))
            ->assertJsonPath('deliveries.0.label', 'Diterima gateway')->assertJsonPath('deliveries.0.retry_url', null);
        $this->postJson(route('whatsapp-deliveries.retry', $delivery->id))->assertStatus(409);
        $this->assertDatabaseCount('jobs', 0);
    }

    public function test_failed_delivery_can_be_retried_once_without_creating_a_new_henkaten(): void
    {
        Http::swap(new \Illuminate\Http\Client\Factory());
        Http::preventStrayRequests();
        Http::fake(['*' => Http::response(['message' => 'Perangkat tidak ditemukan! private-test-api-key https://wa.test/send', 'success' => false], 500)]);
        $delivery = WhatsAppDelivery::enqueue($this->incident, 'incident', 'Original message', 'dc@g.us');
        $this->work();
        $this->assertSame('retrying', $delivery->fresh()->status);
        foreach ([60, 300] as $delay) {
            Carbon::setTestNow(now()->addSeconds($delay));
            $this->work();
        }
        $this->assertSame('failed', $delivery->fresh()->status);
        $this->assertSame(3, $delivery->fresh()->attempts);
        $this->assertNotNull($delivery->fresh()->failed_at);
        $this->assertStringNotContainsString('private-test-api-key', $delivery->fresh()->last_error);
        $this->assertStringNotContainsString('https://wa.test/send', $delivery->fresh()->last_error);
        $this->actingAs($this->inspector)->postJson(route('whatsapp-deliveries.retry', $delivery->id), [
            'phone' => 'different@g.us', 'message' => 'Changed payload',
        ])->assertStatus(202);
        $this->postJson(route('whatsapp-deliveries.retry', $delivery->id))->assertStatus(409);
        $this->assertDatabaseCount('jobs', 1);
        $this->assertDatabaseCount('henkatens', 1);

        Http::swap(new \Illuminate\Http\Client\Factory());
        Http::preventStrayRequests();
        Http::fake(['*' => Http::response(['success' => true])]);
        $this->work();
        Http::assertSent(fn ($request) => $request['message'] === 'Original message' && $request['phone'] === 'dc@g.us');
        $this->assertSame('accepted', $delivery->fresh()->status);
        $this->assertSame(4, $delivery->fresh()->attempts);
        $this->assertDatabaseCount('henkatens', 1);
    }

    public function test_unknown_response_is_not_labelled_accepted_or_retried_automatically(): void
    {
        Http::swap(new \Illuminate\Http\Client\Factory());
        Http::preventStrayRequests();
        Http::fake(['*' => Http::response('OK', 200)]);
        $delivery = WhatsAppDelivery::enqueue($this->incident, 'incident', 'Original message', 'dc@g.us');
        $this->work();
        $this->assertSame('unconfirmed', $delivery->fresh()->status);
        $this->assertNull($delivery->fresh()->accepted_at);
        $this->actingAs($this->inspector)->postJson(route('whatsapp-deliveries.retry', $delivery->id))->assertStatus(409);
        $this->assertDatabaseCount('jobs', 0);
    }

    public function test_rolled_back_incident_does_not_leave_a_delivery_or_queued_message(): void
    {
        DB::beginTransaction();
        WhatsAppDelivery::enqueue($this->incident, 'incident', 'Original message', 'dc@g.us');
        $this->assertDatabaseCount('jobs', 0);
        DB::rollBack();
        $this->assertDatabaseCount('whatsapp_deliveries', 0);
        $this->assertDatabaseCount('jobs', 0);
        Http::assertNothingSent();
    }

    public function test_a_job_already_accepted_by_gateway_is_not_sent_again(): void
    {
        $delivery = $this->delivery(['status' => 'accepted', 'attempts' => 1, 'accepted_at' => now()]);
        (new \App\Jobs\SendWhatsAppNotification('Original message', 'dc@g.us', $delivery->id))->handle();
        Http::assertNothingSent();
        $this->assertSame(1, $delivery->fresh()->attempts);
    }

    public function test_a_json_error_even_with_http_200_is_recorded_as_a_failed_attempt(): void
    {
        Http::swap(new \Illuminate\Http\Client\Factory());
        Http::preventStrayRequests();
        Http::fake(['*' => Http::response(['status' => 500, 'message' => 'Perangkat tidak ditemukan!'], 200)]);
        $delivery = WhatsAppDelivery::enqueue($this->incident, 'incident', 'Original message', 'dc@g.us');
        $this->work();
        $this->assertSame('retrying', $delivery->fresh()->status);
        $this->assertNull($delivery->fresh()->accepted_at);
    }

    private function work(): void
    {
        $this->artisan('queue:work', ['connection' => 'database', '--once' => true, '--sleep' => 0])->assertSuccessful();
    }

    private function delivery(array $attributes = []): WhatsAppDelivery
    {
        return WhatsAppDelivery::create(array_merge(['henkaten_id' => $this->incident->id, 'kind' => 'incident',
            'message' => 'Original message', 'phone' => 'dc@g.us', 'status' => 'queued'], $attributes));
    }

    private function incident(Origin $origin): Henkaten
    {
        $line = Line::create(['origin_id' => $origin->id, 'name' => 'Line', 'photo' => 'AS1.png', 'total_emp' => 1,
            'status_man' => 'running', 'status_machine' => 'henkaten', 'status_method' => 'running', 'status_material' => 'running']);
        $incident = Henkaten::create(['line_id' => $line->id, '4M' => 'machine', 'status' => 'henkaten', 'date' => now(), 'is_done' => '0', 'abnormality' => 'Sensor error']);
        Approval::create(['henkaten_id' => $incident->id, 'status' => 'Leader']);
        return $incident;
    }

    private function user(string $npk, Origin $origin): User
    {
        return User::create(['name' => 'Test', 'npk' => $npk, 'role' => 'MGR', 'origin_id' => $origin->id, 'password' => bcrypt('test')]);
    }
}
