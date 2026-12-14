<?php

namespace Tests\Feature;

use App\Models\Employee;
use App\Models\EmployeeActive;
use App\Models\Line;
use App\Models\LineStatusEvent;
use App\Models\Origin;
use App\Models\Shift;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Penggeser "Putar ulang" mengirim waktu dalam UTC.
 *
 * Skripnya memakai at.toISOString(), yang SELALU berakhiran Z. Carbon
 * mempertahankan zona itu, sementara changed_at tersimpan sebagai waktu lokal
 * (Asia/Jakarta). Tanpa konversi, perbandingannya meleset 7 jam dan seluruh
 * riwayat 7 jam terakhir terbaca "belum tercatat" — line yang jelas running
 * tampil kosong.
 *
 * Tes ini sengaja memanggil endpoint-nya dengan bentuk UTC yang sama persis,
 * bukan tanpa parameter: verifikasi tanpa parameter lolos justru karena
 * jatuh ke Carbon::now() yang sudah benar zonanya.
 */
class ReplayZonaWaktuTest extends TestCase
{
    use RefreshDatabase;

    private Line $line;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow(Carbon::parse('2026-10-12 15:10:00'));

        $origin = Origin::create(['name' => 'ASSY']);

        // observer menulis titik awal saat line dibuat, jam 15:10 waktu lokal
        $this->line = Line::create([
            'name' => 'AS004',
            'origin_id' => $origin->id,
            'status_man' => 'running',
            'status_method' => 'running',
            'status_machine' => 'running',
            'status_material' => 'running',
        ]);

        $this->user = User::create([
            'name' => 'Petugas',
            'npk' => substr(uniqid(), -6),
            'role' => 'SPV',
            'password' => bcrypt('rahasia'),
            'origin_id' => $origin->id,
        ]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    private function keadaan(?string $at): array
    {
        $url = '/line/' . $this->line->id . '/riwayat/state';

        return $this->actingAs($this->user)
            ->getJson($at === null ? $url : $url . '?at=' . urlencode($at))
            ->assertOk()
            ->json();
    }

    public function test_waktu_utc_dari_penggeser_terbaca_benar(): void
    {
        // persis yang dikirim browser: 15:10 WIB = 08:10 UTC
        $data = $this->keadaan('2026-10-12T08:10:00.000Z');

        $this->assertTrue($data['ada_riwayat'], 'riwayat 7 jam terakhir harus terlihat');
        // assertEquals: urutan kunci mengikuti LineStatusService::TYPES
        $this->assertEquals([
            'man' => 'running',
            'method' => 'running',
            'machine' => 'running',
            'material' => 'running',
        ], $data['status']);
    }

    public function test_bentuk_waktu_berbeda_memberi_jawaban_sama(): void
    {
        $utc = $this->keadaan('2026-10-12T08:10:00.000Z');
        $lokal = $this->keadaan('2026-10-12T15:10:00+07:00');
        $form = $this->keadaan('2026-10-12T15:10');
        $kosong = $this->keadaan(null);

        $this->assertSame($utc['status'], $lokal['status']);
        $this->assertSame($utc['at'], $form['at']);
        $this->assertSame($utc['status'], $kosong['status']);
    }

    public function test_waktu_sebelum_pencatatan_tetap_kosong(): void
    {
        // 14:00 WIB = 07:00 UTC, sebelum titik awal jam 15:10
        $data = $this->keadaan('2026-10-12T07:00:00.000Z');

        $this->assertFalse($data['ada_riwayat']);
        $this->assertSame([null, null, null, null], array_values($data['status']));
    }

    public function test_replay_reads_only_the_latest_event_per_type_for_the_selected_line(): void
    {
        Carbon::setTestNow('2026-10-12 22:00:00');
        $otherLine = $this->line->replicate();
        $otherLine->save();
        foreach ([
            [$this->line, 'stop', '2026-10-12 16:00:00'],
            [$this->line, 'henkaten', '2026-10-12 16:00:00'],
            [$otherLine, 'stop', '2026-10-12 16:15:00'],
            [$this->line, 'running', '2026-10-12 18:00:00'],
        ] as $i => [$line, $status, $time]) {
            LineStatusEvent::forceCreate(['id' => 'event-'.$i, 'line_id' => $line->id, 'type' => 'machine',
                'to_status' => $status, 'changed_at' => $time]);
        }

        DB::enableQueryLog();
        try {
            $data = $this->keadaan('2026-10-12T09:30:00Z');
            $queries = collect(DB::getQueryLog())->filter(fn ($query) => str_contains($query['query'], 'line_status_events'));
        } finally {
            DB::disableQueryLog();
            DB::flushQueryLog();
        }

        $this->assertSame('henkaten', $data['status']['machine']);
        $this->assertSame('running', $data['status']['man']);
        $query = $queries->sole();
        $this->assertSame(4, substr_count(strtolower($query['query']), 'limit 1)'));
        $this->assertSame(4, count(array_keys($query['bindings'], $this->line->id, true)));
        $this->assertNotContains($otherLine->id, $query['bindings']);
    }

    public function test_replay_uses_shift_hours_and_the_previous_night_planning_after_midnight(): void
    {
        Carbon::setTestNow('2026-10-13 12:00:00');
        $day = Shift::create(['name' => 'Shift 1', 'time_start' => '06:00:00', 'time_end' => '14:15:00']);
        $night = Shift::create(['name' => 'Shift 3', 'time_start' => '22:16:00', 'time_end' => '06:00:00']);
        $position = $this->line->position()->create(['pos' => '1', 'size' => 40]);
        foreach ([[$day, 'Morning', '2026-10-12', null], [$night, 'Previous night', '2026-10-12', '2026-10-12'],
            [$night, 'Next night', '2026-10-13', '2026-10-19']] as $i => [$shift, $name, $from, $until]) {
            $employee = Employee::create(['name' => $name, 'npk' => '12345'.$i, 'origin_id' => $this->user->origin_id,
                'role' => 'Operator', 'status' => 'active', 'photo' => '']);
            EmployeeActive::create(['employee_id' => $employee->id, 'line_id' => $this->line->id, 'shift_id' => $shift->id,
                'pos_id' => $position->id, 'pos' => '1', 'active_from' => $from, 'expired_at' => $until]);
        }

        $data = $this->keadaan('2026-10-12T17:10:00Z');
        $this->assertSame([['nama' => 'Previous night', 'npk' => '123451', 'pos' => '1']], $data['operator']);
        $data = $this->keadaan('2026-10-13T01:00:00Z');
        $this->assertSame([['nama' => 'Morning', 'npk' => '123450', 'pos' => '1']], $data['operator']);
    }

    public function test_replay_validates_the_timestamp_and_requires_access_to_the_origin(): void
    {
        $origin = Origin::create(['name' => 'Other origin']);
        $foreign = $this->line->replicate();
        $foreign->origin_id = $origin->id;
        $foreign->save();

        $this->actingAs($this->user)->getJson(route('line.replay.state', ['lineId' => $this->line->id, 'at' => 'invalid']))
            ->assertUnprocessable()->assertJsonValidationErrors('at');

        foreach (['line.replay.state', 'line.replay.range'] as $route) {
            $this->getJson(route($route, $foreign->id))->assertNotFound();
        }
    }

    public function test_range_uses_wib_shift_bounds_and_only_lists_actual_changes_on_the_selected_line(): void
    {
        Carbon::setTestNow('2026-10-13 02:00:00');
        foreach ([
            ['Shift 1', '06:00:00', '14:16:00'],
            ['Shift 2', '14:16:00', '22:16:00'],
            ['Shift 3', '22:16:00', '06:00:00'],
        ] as [$name, $start, $end]) {
            Shift::create(['name' => $name, 'time_start' => $start, 'time_end' => $end]);
        }
        $otherLine = $this->line->replicate();
        $otherLine->save();
        foreach ([
            [$this->line, 'henkaten', '2026-10-12 22:15:59'],
            [$this->line, 'stop', '2026-10-12 23:00:00'],
            [$otherLine, 'stop', '2026-10-13 00:00:00'],
            [$this->line, 'running', '2026-10-13 00:30:01'],
            [$this->line, 'stop', '2026-10-13 02:00:01'],
        ] as [$line, $status, $time]) {
            LineStatusEvent::create(['line_id' => $line->id, 'type' => 'machine',
                'from_status' => 'off', 'to_status' => $status, 'changed_at' => $time]);
        }
        $range = fn (array $scope) => $this->actingAs($this->user)
            ->getJson(route('line.replay.range', ['lineId' => $this->line->id] + $scope));

        $range(['period' => 'current'])->assertOk()
            ->assertJsonPath('shift', 'Shift 3')
            ->assertJsonPath('start', '2026-10-12T22:16:00+07:00')
            ->assertJsonPath('end', '2026-10-13T02:00:00+07:00')
            ->assertJsonPath('previous_available', true)
            ->assertJsonPath('events_truncated', false)
            ->assertJsonCount(2, 'events')
            ->assertJsonPath('events.0', ['at' => '2026-10-13T00:30:01+07:00', 'type' => 'machine', 'status' => 'running'])
            ->assertJsonPath('events.1.status', 'stop');

        $range(['period' => 'previous'])->assertOk()
            ->assertJsonPath('shift', 'Shift 2')
            ->assertJsonPath('start', '2026-10-12T14:16:00+07:00')
            ->assertJsonPath('end', '2026-10-12T22:15:59+07:00')
            ->assertJsonCount(1, 'events') // The initial status snapshots are not changes.
            ->assertJsonPath('events.0.status', 'henkaten');

        $range(['day' => '2026-10-12'])->assertOk()
            ->assertJsonPath('shift', null)
            ->assertJsonPath('start', '2026-10-12T00:00:00+07:00')
            ->assertJsonPath('end', '2026-10-12T23:59:59+07:00')
            ->assertJsonCount(2, 'events');
        $range(['day' => '2026-10-14'])->assertUnprocessable()->assertJsonValidationErrors('day');
    }

    public function test_range_falls_back_to_the_current_day_without_production_shifts(): void
    {
        $this->actingAs($this->user)->getJson(route('line.replay.range', $this->line->id))->assertOk()
            ->assertJsonPath('start', '2026-10-12T00:00:00+07:00')
            ->assertJsonPath('end', '2026-10-12T15:10:00+07:00')
            ->assertJsonPath('previous_available', false);
    }

    public function test_replay_separates_existing_alerts_and_first_observations_from_status_changes(): void
    {
        Carbon::setTestNow('2026-10-13 13:49:22');
        Shift::create(['name' => 'Shift 1', 'time_start' => '06:00:00', 'time_end' => '14:15:00']);
        LineStatusEvent::where('line_id', $this->line->id)->where('type', 'machine')->delete();
        foreach ([
            ['material', 'running', 'henkaten', '2026-10-13 04:10:00'],
            ['machine', null, 'stop', '2026-10-13 08:30:00'],
            ['method', 'running', 'henkaten', '2026-10-13 15:00:00'],
        ] as [$type, $from, $to, $at]) {
            LineStatusEvent::create(['line_id' => $this->line->id, 'type' => $type,
                'from_status' => $from, 'to_status' => $to, 'changed_at' => $at]);
        }

        $this->actingAs($this->user)->getJson(route('line.replay.range', $this->line->id))->assertOk()
            ->assertJsonCount(0, 'events')
            ->assertJsonCount(2, 'opening_alerts')
            ->assertJsonFragment(['type' => 'material', 'status' => 'henkaten', 'carried' => true, 'at' => '2026-10-13T04:10:00+07:00'])
            ->assertJsonFragment(['type' => 'machine', 'status' => 'stop', 'carried' => false, 'at' => '2026-10-13T08:30:00+07:00']);

        $current = $this->keadaan('2026-10-13T12:52:24+07:00');
        $this->assertSame('henkaten', $current['status']['material']);
        $this->assertSame('stop', $current['status']['machine']);
        $this->assertNull($this->keadaan('2026-10-13T08:29:59+07:00')['status']['machine']);
    }
}
