<?php

namespace Tests\Feature;

use App\Models\Approval;
use App\Models\Henkaten;
use App\Models\Line;
use App\Models\Origin;
use App\Models\SystemSetting;
use App\Models\Troubleshoot;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class WhatsAppReminderTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::parse('2026-10-20 07:30:00', 'Asia/Jakarta'));
        config([
            'services.whatsapp.url' => 'https://wa.example.test/send',
            'services.whatsapp.api_key' => 'test-only',
        ]);
        Http::preventStrayRequests();
        Http::fake(['https://wa.example.test/send' => Http::response(['success' => true])]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_all_configured_origins_get_a_summary_once_per_day_with_only_overdue_reminders(): void
    {
        $line = $this->line('DC');
        $other = $this->line('ASSY');
        $quiet = $this->line('ELECTRIC');
        $empty = $this->line('PAINT');
        config(['services.whatsapp.groups' => [
            $line->origin_id => 'dc@g.us',
            $other->origin_id => 'body@g.us',
            $quiet->origin_id => 'elc@g.us',
            $empty->origin_id => 'paint@g.us',
        ]]);

        $this->incident($line, 'Oldest DC', '2026-10-15 07:30:00');
        $this->incident($line, 'Newer DC', '2026-10-18 07:30:00');
        $this->incident($line, 'Exactly 24 hours', '2026-10-19 07:30:00');
        $this->incident($line, 'Under 24 hours', '2026-10-19 08:00:00');
        $this->incident($line, 'Done flag', '2026-10-15 07:30:00')->update(['is_done' => '1']);
        $complete = $this->incident($line, 'Already approved', '2026-10-15 07:30:00');
        Approval::create(['henkaten_id' => $complete->id, 'status' => 'Leader', 'ldr' => 'Leader']);

        $this->incident($other, 'BODY only', '2026-10-15 07:30:00');
        $this->incident($quiet, 'Solved yesterday', '2026-10-19 08:00:00')->update(['is_done' => '1']);
        $this->incident($quiet, 'Recent ELC', '2026-10-20 07:00:00');

        $this->sendReminders();
        Http::assertSentCount(4);
        Http::assertSent(function ($request) {
            if ($request['phone'] !== 'dc@g.us') {
                return false;
            }
            $message = $request['message'];
            $this->assertLessThan(strpos($message, 'Newer DC'), strpos($message, 'Oldest DC'));
            foreach (['Exactly 24 hours', 'Under 24 hours', 'Done flag', 'Already approved', 'BODY only'] as $absent) {
                $this->assertStringNotContainsString($absent, $message);
            }
            $this->assertStringContainsString('MENUNGGU TROUBLESHOOT : 2', $message);
            $this->assertStringContainsString('TANGGAL REKAP  : 19-10-2026', $message);
            $this->assertStringContainsString("PENGINGAT KASUS TERTUNDA\nKasus yang sudah menunggu lebih dari 24 jam per 20-10-2026 pukul 07:30 WIB.", $message);

            return true;
        });
        Http::assertSent(fn ($request) => $request['phone'] === 'body@g.us'
            && str_contains($request['message'], 'BODY only')
            && !str_contains($request['message'], 'Oldest DC'));
        Http::assertSent(fn ($request) => $request['phone'] === 'elc@g.us'
            && str_contains($request['message'], "TOTAL HENKATEN : 1\nSOLVED         : 1\nUNSOLVED       : 0")
            && !str_contains($request['message'], 'PENGINGAT KASUS TERTUNDA'));
        Http::assertSent(fn ($request) => $request['phone'] === 'paint@g.us'
            && str_contains($request['message'], 'TOTAL HENKATEN : 0')
            && !str_contains($request['message'], 'PENGINGAT KASUS TERTUNDA'));

        $this->sendReminders();
        Http::assertSentCount(4);
        Carbon::setTestNow(Carbon::parse('2026-10-21 07:30:00', 'Asia/Jakarta'));
        $this->sendReminders();
        Http::assertSentCount(8);
    }

    public function test_approval_age_starts_at_its_stage_and_reminders_stop_when_completed(): void
    {
        $line = $this->line('DC');
        config(['services.whatsapp.groups' => [$line->origin_id => 'dc@g.us']]);
        $recent = $this->incident($line, 'Just handled old issue', '2025-01-01 08:00:00');
        $this->troubleshoot($recent, '2026-10-20 06:00:00');

        $waiting = $this->incident($line, 'Waiting LDR', '2025-01-01 08:00:00');
        $this->troubleshoot($waiting, '2026-10-18 07:30:00');
        $approval = Approval::create(['henkaten_id' => $waiting->id, 'status' => 'Leader']);

        $nextStage = $this->incident($line, 'Recently moved to SPV', '2025-01-01 08:00:00');
        $this->troubleshoot($nextStage, '2026-10-16 07:30:00');
        Approval::create([
            'henkaten_id' => $nextStage->id, 'status' => 'Supervisor', 'ldr' => 'Leader',
            'updated_at' => '2026-10-20 06:00:00',
        ]);
        $this->sendReminders();
        Http::assertSentCount(1);
        Http::assertSent(function ($request) {
            $this->assertStringContainsString('Status     : Waiting Approval LDR', $request['message']);
            $this->assertStringContainsString('Waiting    : 2 hari 0 jam 0 menit', $request['message']);
            $this->assertStringNotContainsString('Just handled old issue', $request['message']);
            $this->assertStringNotContainsString('Recently moved to SPV', $request['message']);

            return true;
        });

        $approval->update(['ldr' => 'Leader']);
        $recent->update(['is_done' => '1']);
        $nextStage->update(['is_done' => '1']);
        Carbon::setTestNow(Carbon::parse('2026-10-21 07:30:00', 'Asia/Jakarta'));
        $this->sendReminders();
        Http::assertSentCount(2);
        Http::assertSent(fn ($request) => str_contains($request['message'], 'TANGGAL REKAP  : 20-10-2026')
            && !str_contains($request['message'], 'PENGINGAT KASUS TERTUNDA'));
    }

    public function test_scheduler_uses_jakarta_time_at_0730(): void
    {
        config(['services.whatsapp.daily_at' => '07:30']);
        $events = app(\Illuminate\Console\Scheduling\Schedule::class)->events();
        $event = collect($events)->first(fn ($event) => str_contains($event->command ?? '', 'send:whatsapp'));
        $this->assertNotNull($event);
        $this->assertSame('30 7 * * *', $event->expression);
        $this->assertSame('Asia/Jakarta', $event->timezone);
    }

    public function test_missing_configuration_does_not_consume_the_daily_reminder(): void
    {
        $line = $this->line('DC');
        config([
            'services.whatsapp.groups' => [$line->origin_id => 'dc@g.us'],
            'services.whatsapp.api_key' => '',
        ]);
        $this->incident($line, 'Overdue', '2026-10-18 07:30:00');
        $this->sendReminders();
        Http::assertNothingSent();

        config(['services.whatsapp.api_key' => 'test-only']);
        $this->sendReminders();
        Http::assertSentCount(1);
    }

    public function test_daily_summary_uses_database_group_without_a_server_group_mapping(): void
    {
        $line = $this->line('DC');
        config(['services.whatsapp.groups' => []]);
        SystemSetting::create(['origin_id' => $line->origin_id, 'key' => SystemSetting::WHATSAPP_GROUP_ID,
            'value' => '120363000000000002@g.us']);
        $incident = $this->incident($line, 'Overdue', '2026-10-18 07:30:00');
        $this->sendReminders();
        Http::assertSent(fn ($request) => $request['phone'] === '120363000000000002@g.us'
            && str_contains($request['message'], '/henkaten/'.$incident->id));
        Http::assertSentCount(1);
    }

    private function sendReminders(): void
    {
        $this->artisan('send:whatsapp')->assertSuccessful();
        $this->artisan('queue:work', [
            'connection' => 'database', '--stop-when-empty' => true, '--sleep' => 0,
        ])->assertSuccessful();
    }

    private function line(string $name): Line
    {
        $origin = Origin::create(['name' => $name]);

        return Line::create([
            'name' => $name.'001', 'origin_id' => $origin->id, 'photo' => 'AS1.png', 'total_emp' => 2,
            'status_man' => 'running', 'status_method' => 'running',
            'status_machine' => 'henkaten', 'status_material' => 'running',
        ]);
    }

    private function incident(Line $line, string $description, string $created): Henkaten
    {
        return Henkaten::create([
            'line_id' => $line->id, '4M' => 'machine', 'status' => 'henkaten',
            'category' => 'Productivity Issue', 'abnormality' => $description,
            'date' => $created, 'created_at' => $created, 'is_done' => '0',
        ]);
    }

    private function troubleshoot(Henkaten $incident, string $created): void
    {
        Troubleshoot::create([
            'henkaten_id' => $incident->id, 'troubleshoot' => 'Perbaikan',
            'result_check' => 'ok', 'inspection_report' => 'no need',
            'before_treatment' => 'ng', 'after_treatment' => 'ok',
            'created_at' => $created,
        ]);
    }
}
