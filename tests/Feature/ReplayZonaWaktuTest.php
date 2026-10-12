<?php

namespace Tests\Feature;

use App\Models\Line;
use App\Models\Origin;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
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

    public function test_tiga_bentuk_waktu_memberi_jawaban_sama(): void
    {
        $utc = $this->keadaan('2026-10-12T08:10:00.000Z');
        $lokal = $this->keadaan('2026-10-12T15:10:00+07:00');
        $kosong = $this->keadaan(null);

        $this->assertSame($utc['status'], $lokal['status']);
        $this->assertSame($utc['status'], $kosong['status']);
    }

    public function test_waktu_sebelum_pencatatan_tetap_kosong(): void
    {
        // 14:00 WIB = 07:00 UTC, sebelum titik awal jam 15:10
        $data = $this->keadaan('2026-10-12T07:00:00.000Z');

        $this->assertFalse($data['ada_riwayat']);
        $this->assertSame([null, null, null, null], array_values($data['status']));
    }
}
