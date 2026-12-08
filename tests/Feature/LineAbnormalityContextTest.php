<?php

namespace Tests\Feature;

use App\Models\Approval;
use App\Models\Employee;
use App\Models\Henkaten;
use App\Models\Line;
use App\Models\Origin;
use App\Models\Shift;
use App\Models\Troubleshoot;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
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
