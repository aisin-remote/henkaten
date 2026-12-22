<?php

namespace Tests\Feature;

use App\Models\Approval;
use App\Models\Employee;
use App\Models\EmployeeActive;
use App\Models\Henkaten;
use App\Models\Line;
use App\Models\Origin;
use App\Models\Shift;
use App\Models\SystemSetting;
use App\Models\Troubleshoot;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class LineAbnormalityContextTest extends TestCase
{
    use RefreshDatabase;

    private Line $line;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::parse('2026-11-02 08:00:00'));
        foreach ([['Shift 1', '06:00:00', '14:15:00'], ['Shift 2', '14:16:00', '22:15:00'], ['Shift 3', '22:16:00', '06:00:00']] as [$name, $start, $end]) {
            Shift::create(['name' => $name, 'time_start' => $start, 'time_end' => $end]);
        }
        $origin = Origin::create(['name' => 'DC']);
        $this->line = Line::create(['name' => 'AS600', 'origin_id' => $origin->id, 'photo' => 'AS1.png',
            'total_emp' => 4, 'status_man' => 'running', 'status_machine' => 'henkaten',
            'status_method' => 'running', 'status_material' => 'running']);
        $this->line->update(['status_shift_key' => Shift::currentProductionAt(now())->occurrenceKey(now())]);
        $this->actingAs(User::create(['name' => 'Manager', 'npk' => '123456', 'role' => 'MGR',
            'password' => bcrypt('test'), 'origin_id' => $origin->id]));
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_old_issue_completed_this_morning_explains_retained_status_without_counting_as_pending(): void
    {
        $done = $this->incident('Mesin selesai pagi ini', '2026-11-01 17:00:00', true);
        $this->getLine()->assertOk()->assertSeeText('Mesin selesai pagi ini')->assertSeeText('Selesai')
            ->assertSeeText('Abnormality line')->assertViewHas('pendingHistoryCount', 0)
            ->assertViewHas('histories', fn ($rows) => $rows->pluck('henkaten_id')->all() === [$done->id]);

        $this->get(route('dashboard.live', $this->line->origin_id))->assertOk()
            ->assertViewHas('active4mProblems', fn ($rows) => $rows->pluck('id')->all() === [$done->id])
            ->assertSeeText('Status dipertahankan sampai akhir shift.');

        Carbon::setTestNow(Carbon::parse('2026-11-02 14:16:00'));
        $this->artisan('line-status:sync-shift')->assertSuccessful();
        $this->assertSame('running', $this->line->fresh()->status_machine);
        $this->getLine()->assertOk()->assertViewHas('histories', fn ($rows) => $rows->isEmpty())
            ->assertViewHas('pendingHistoryCount', 0);
    }

    public function test_previous_shift_closed_issues_do_not_hide_open_issues_even_when_approval_is_missing(): void
    {
        $this->incident('Selesai shift sebelumnya', '2026-11-01 17:00:00', true, '2026-11-02 05:00:00');
        $open = $this->incident('Masalah lama belum ditangani', '2026-10-30 08:00:00');
        $otherLine = $this->line->replicate();
        $otherLine->name = 'AS601';
        $otherLine->save();
        $this->incident('Milik line lain', '2026-11-02 07:00:00')->update(['line_id' => $otherLine->id]);
        $this->incident('Kejadian masa depan', '2026-11-02 18:00:00');

        $this->getLine()->assertOk()->assertSeeText('Masalah lama belum ditangani')
            ->assertDontSeeText('Selesai shift sebelumnya')->assertDontSeeText('Milik line lain')
            ->assertDontSeeText('Kejadian masa depan')->assertViewHas('pendingHistoryCount', 1)
            ->assertViewHas('histories', fn ($rows) => $rows->pluck('henkaten_id')->all() === [$open->id]);
    }

    public function test_night_shift_keeps_its_completed_issue_after_midnight_and_expires_at_six(): void
    {
        $done = $this->incident('Perbaikan shift malam', '2026-11-01 23:00:00', true, '2026-11-01 23:30:00');
        Carbon::setTestNow(Carbon::parse('2026-11-02 05:59:59'));
        $this->getLine()->assertOk()->assertViewHas('histories', fn ($rows) => $rows->pluck('henkaten_id')->all() === [$done->id]);
        Carbon::setTestNow(Carbon::parse('2026-11-02 06:00:00'));
        $this->getLine()->assertOk()->assertViewHas('histories', fn ($rows) => $rows->isEmpty());
    }

    public function test_line_maps_and_roster_keep_the_approved_operator_until_the_night_shift_ends(): void
    {
        $night = Shift::where('name', 'Shift 3')->firstOrFail();
        $morning = Shift::where('name', 'Shift 1')->firstOrFail();
        $operators = collect(['Operator awal', 'Operator pengganti', 'Operator belum disetujui', 'Pengganti shift lampau'])
            ->map(fn ($name, $index) => Employee::create([
                'name' => $name, 'npk' => '00900'.$index, 'role' => 'Operator', 'status' => 'active',
                'photo' => '', 'origin_id' => $this->line->origin_id,
            ]));
        $position = $this->line->position()->create(['pos' => '1', 'left' => 110, 'top' => 80, 'size' => 5]);
        SystemSetting::create(['origin_id' => $this->line->origin_id,
            'key' => SystemSetting::SHOW_UNSCANNED_EMPLOYEES_ON_MAP, 'value' => '1']);
        foreach ([[$night, '2026-11-01'], [$morning, '2026-11-02']] as [$shift, $date]) {
            EmployeeActive::create([
                'line_id' => $this->line->id, 'shift_id' => $shift->id, 'employee_id' => $operators[0]->id,
                'pos' => '1', 'pos_id' => $position->id, 'active_from' => $date, 'expired_at' => $date,
            ]);
        }

        foreach ([
            ['2026-11-01 23:50:00', 1, '1', '2026-11-01 23:51:00'],
            ['2026-11-01 23:52:00', 2, '0', '2026-11-01 23:53:00'],
            ['2026-11-01 05:15:00', 3, '1', '2026-11-01 05:20:00'],
        ] as [$date, $replacement, $done, $updated]) {
            $incident = Henkaten::create([
                'line_id' => $this->line->id, 'shift_id' => $night->id, '4M' => 'man',
                'date' => $date, 'status' => 'henkaten', 'is_done' => $done, 'updated_at' => $updated,
            ]);
            Troubleshoot::create([
                'henkaten_id' => $incident->id, 'employee_before_id' => $operators[0]->id,
                'employee_after_id' => $operators[$replacement]->id, 'troubleshoot' => 'Pergantian operator',
                'result_check' => 'ok', 'inspection_report' => 'no need',
                'before_treatment' => 'ng', 'after_treatment' => 'ok', 'created_at' => $updated,
            ]);
        }

        foreach (['2026-11-01 23:55:00', '2026-11-02 00:00:00', '2026-11-02 05:59:59'] as $now) {
            Carbon::setTestNow(Carbon::parse($now));
            $this->getLine()->assertOk()
                ->assertSee('title="Operator pengganti"', false)
                ->assertSee('data-nama="Operator pengganti" data-npk="009001"', false)
                ->assertSee('data-station="replacement"', false)
                ->assertSee('<b>Operator pengganti</b>', false)
                ->assertDontSee('<b>Operator belum disetujui</b>', false);
        }

        Carbon::setTestNow(Carbon::parse('2026-11-02 06:00:00'));
        $this->getLine()->assertOk()
            ->assertSee('title="Operator awal"', false)
            ->assertSee('data-nama="Operator awal" data-npk="009000"', false)
            ->assertSee('data-station="unscanned"', false)
            ->assertDontSee('data-station="replacement"', false)
            ->assertSee('<b>Operator awal</b>', false)
            ->assertDontSee('<b>Operator pengganti</b>', false);
    }

    public function test_man_detail_shows_each_operator_pair_and_handles_missing_replacements(): void
    {
        $incident = $this->incident('Pergantian beberapa operator', '2026-11-02 07:00:00');
        $incident->update(['4M' => 'man']);
        $handling = ['henkaten_id' => $incident->id, 'troubleshoot' => 'Briefing operator',
            'result_check' => 'ok', 'inspection_report' => 'no need', 'before_treatment' => 'ng', 'after_treatment' => 'ok'];
        $historyUrl = route('history', ['originId' => $this->line->origin_id, 'incident' => $incident->id]);
        $base = Troubleshoot::create($handling);
        $this->get($historyUrl)->assertOk()->assertSeeText('Belum ada pergantian operator yang dicatat.');

        $operators = collect(['Rama', 'Fajar', 'Agus', 'Jeri'])->map(fn ($name, $index) => Employee::create([
            'name' => $name, 'npk' => '00300'.$index, 'role' => 'Operator', 'status' => 'active',
            'photo' => 'test.png', 'origin_id' => $this->line->origin_id,
        ]));
        $base->update(['employee_before_id' => $operators[0]->id, 'employee_after_id' => $operators[1]->id]);
        Troubleshoot::create($handling + ['employee_before_id' => $operators[2]->id, 'employee_after_id' => $operators[3]->id]);

        foreach ([$this->getLine(), $this->get($historyUrl), $this->get(route('dashboard.index', $this->line->origin_id))] as $response) {
            $response->assertOk()->assertSeeText('Pergantian operator')
                ->assertSeeText('Rama (NPK 003000) → Fajar (NPK 003001)')
                ->assertSeeText('Agus (NPK 003002) → Jeri (NPK 003003)');
        }
    }

    private function getLine()
    {
        return $this->get(route('dashboard.line', ['lineId' => $this->line->id, 'originId' => $this->line->origin_id]));
    }

    public function test_pending_leader_approval_restores_a_stop_even_after_a_shift_reset(): void
    {
        Queue::fake();
        Carbon::setTestNow('2026-12-22 06:00:00');
        $this->line->update(['name' => 'DCAA04', 'status_machine' => 'running',
            'status_shift_key' => Shift::currentProductionAt(now())->occurrenceKey(now())]);
        Carbon::setTestNow('2026-12-22 08:34:00');
        $case = $this->incident('Pembacaan die lube', '2026-12-15 12:49:53', true, '2026-12-15 13:00:00');
        $case->update(['status' => 'stop', 'updated_at' => '2026-12-15 13:01:00']);
        $case->approval()->update(['status' => 'Leader', 'ldr' => '', 'spv' => null, 'mgr' => null]);
        auth()->user()->update(['role' => 'LDR']);

        $this->assertTrue(Henkaten::pendingThisMonth(now())->whereKey($case->id)->exists());
        $this->getLine()->assertOk()->assertViewHas('pendingHistoryCount', 1)
            ->assertViewHas('line', fn ($line) => $line->status_machine === 'stop')
            ->assertSeeText('Pembacaan die lube')->assertSeeText('Menunggu approval Leader')
            ->assertSee('class="btn-aksi is-menunggu approve"', false);
        $url = route('line.replay.timeline', $this->line);
        $this->getJson($url)->assertOk()->assertJsonCount(1, 'segments')
            ->assertJsonPath('segments.0.status', 'stop')
            ->assertJsonPath('segments.0.from', now()->setTime(6, 0)->timestamp)
            ->assertJsonPath('segments.0.to', now()->timestamp)
            ->assertJsonPath('segments.0.ids', [$case->id]);
        $this->artisan('line-status:sync-shift')->assertSuccessful();
        $this->assertSame('stop', $this->line->fresh()->status_machine);
        Carbon::setTestNow('2026-12-22 08:35:00');
        $this->artisan('line-status:sync-shift')->expectsOutput('Synchronized line statuses; 0 line(s) changed.');
        $this->getJson($url)->assertOk()->assertJsonCount(1, 'segments')
            ->assertJsonPath('segments.0.ids', [$case->id]);

        $this->post(route('dashboard.troubleshootApproval'), ['henkaten_id' => $case->id])->assertSessionMissing('error');
        $this->assertFalse(Henkaten::pendingThisMonth(now())->whereKey($case->id)->exists());
        $this->getLine()->assertOk()->assertViewHas('pendingHistoryCount', 0)
            ->assertViewHas('histories', fn ($rows) => $rows->count() === 1);
        Carbon::setTestNow('2026-12-22 08:36:00');
        $this->getJson($url)->assertOk()->assertJsonCount(2, 'segments')
            ->assertJsonPath('segments.0.status', 'stop')
            ->assertJsonPath('segments.1.from', now()->setTime(8, 35)->timestamp)
            ->assertJsonPath('segments.1.status', 'henkaten');
        Carbon::setTestNow('2026-12-22 14:16:00');
        $this->artisan('line-status:sync-shift')->assertSuccessful();
        $this->assertSame('running', $this->line->fresh()->status_machine);
        $this->getLine()->assertOk()->assertViewHas('histories', fn ($rows) => $rows->isEmpty());
    }

    public function test_timeline_fills_only_the_affected_minutes_when_status_events_are_missing(): void
    {
        Carbon::setTestNow('2026-11-03 06:00:00');
        $this->line->update(['status_machine' => 'running']);
        Carbon::setTestNow('2026-11-03 08:34:00');
        $henkaten = $this->incident('Cek sensor', '2026-11-03 07:15:00');
        $stop = $this->incident('Sensor rusak', '2026-11-03 07:30:00', true, '2026-11-03 08:10:00');
        $stop->update(['status' => 'stop', 'updated_at' => '2026-11-03 08:11:00']);

        $segments = $this->getJson(route('line.replay.timeline', $this->line))->assertOk()->json('segments');
        $this->assertSame(['running', 'henkaten', 'stop', 'henkaten'], array_column($segments, 'status'));
        $this->assertSame([75, 15, 41, 23], array_map(fn ($s) => ($s['to'] - $s['from']) / 60, $segments));
        $this->assertSame([[], [$henkaten->id], [$stop->id], [$henkaten->id]], array_column($segments, 'ids'));
    }

    public function test_later_approval_remains_in_detail_without_restarting_a_stop(): void
    {
        $case = $this->incident('Menunggu supervisor', '2026-11-01 12:00:00', true, '2026-11-01 13:00:00');
        $case->update(['status' => 'stop', 'updated_at' => '2026-11-01 13:01:00']);
        $case->approval()->update(['status' => 'Supervisor', 'spv' => '0', 'mgr' => null]);
        $this->line->update(['status_machine' => 'running']);
        $this->artisan('line-status:sync-shift')->assertSuccessful();
        $this->getLine()->assertOk()->assertViewHas('pendingHistoryCount', 1)
            ->assertViewHas('line', fn ($line) => $line->status_machine === 'running')
            ->assertSeeText('Menunggu approval SPV');
    }

    public function test_missing_approval_row_does_not_hide_a_handled_henkaten_at_shift_change(): void
    {
        $case = $this->incident('Periksa sensor', '2026-11-01 12:00:00', true, '2026-11-01 13:00:00');
        $case->approval()->delete();
        $this->line->update(['status_machine' => 'running']);
        Carbon::setTestNow('2026-11-02 14:16:00');
        $this->artisan('line-status:sync-shift')->assertSuccessful();
        $this->assertSame('henkaten', $this->line->fresh()->status_machine);
        $this->getLine()->assertOk()->assertViewHas('pendingHistoryCount', 1)
            ->assertSeeText('Periksa sensor')->assertSeeText('Menunggu approval Leader');
    }

    private function incident(string $description, string $date, bool $done = false, ?string $completedAt = null): Henkaten
    {
        $incident = Henkaten::create(['line_id' => $this->line->id, '4M' => 'machine', 'status' => 'henkaten',
            'abnormality' => $description, 'date' => $date, 'created_at' => $date,
            'updated_at' => $done ? ($completedAt ?? now()) : $date, 'is_done' => $done ? '1' : '0']);
        if ($done) {
            Troubleshoot::create(['henkaten_id' => $incident->id, 'troubleshoot' => 'Perbaikan mesin',
                'result_check' => 'ok', 'inspection_report' => 'no need', 'before_treatment' => 'ng', 'after_treatment' => 'ok']);
            Approval::create(['henkaten_id' => $incident->id, 'status' => 'Manager',
                'ldr' => 'Leader', 'spv' => 'Supervisor', 'mgr' => 'Manager']);
        }

        return $incident;
    }
}
