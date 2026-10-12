<?php

namespace Tests\Feature;

use App\Models\Line;
use App\Models\LineStatusEvent;
use App\Models\Origin;
use App\Services\LineStatusHistory;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Riwayat status line: pencatatan lewat observer, dan pembacaan pada satu titik
 * waktu.
 *
 * Bagian murni (peringkasan event) diuji terpisah tanpa database di
 * LineStatusHistory::reduce(); di sini yang diuji justru yang TIDAK bisa diuji
 * tanpa database: apakah observer benar-benar terpasang pada semua jalur
 * penyimpanan.
 */
class LineStatusHistoryTest extends TestCase
{
    use RefreshDatabase;

    private function buatLine(array $status = []): Line
    {
        $origin = Origin::create(['name' => 'ASSY']);

        return Line::create(array_merge([
            'name' => 'ASAN01',
            'origin_id' => $origin->id,
            'status_man' => 'running',
            'status_method' => 'running',
            'status_machine' => 'running',
            'status_material' => 'running',
        ], $status));
    }

    public function test_line_baru_langsung_punya_titik_awal(): void
    {
        /*
         * Observer dulu hanya menulis saat status BERPINDAH. Akibatnya line yang
         * statusnya tidak pernah berubah tidak punya satu pun event, dan
         * penggeser waktu menampilkannya sebagai "belum ada riwayat" untuk semua
         * waktu termasuk sekarang — padahal statusnya terbaca jelas di tabel
         * lines. Di produksi itu kena 48 dari 51 line.
         */
        $line = $this->buatLine(['status_machine' => 'henkaten']);

        $this->assertDatabaseCount('line_status_events', 4);

        foreach (['man' => 'running', 'method' => 'running', 'machine' => 'henkaten', 'material' => 'running'] as $type => $status) {
            $this->assertDatabaseHas('line_status_events', [
                'line_id' => $line->id,
                'type' => $type,
                'from_status' => null,
                'to_status' => $status,
            ]);
        }
    }

    public function test_keadaan_sekarang_sama_dengan_isi_tabel_lines(): void
    {
        $line = $this->buatLine(['status_man' => 'stop']);

        $keadaan = (new LineStatusHistory)->stateAt(Carbon::now())[$line->id] ?? [];

        // assertEquals, bukan assertSame: urutan kuncinya mengikuti
        // LineStatusService::TYPES dan bukan bagian dari kontraknya
        $this->assertEquals([
            'man' => 'stop',
            'method' => 'running',
            'machine' => 'running',
            'material' => 'running',
        ], $keadaan);
    }

    public function test_titik_awal_tidak_menebak_keadaan_sebelum_dicatat(): void
    {
        // yang diketahui adalah keadaan SEKARANG; kapan itu mulai berlaku tidak
        // diketahui, jadi waktu sebelum titik awal tetap kosong
        $line = $this->buatLine();

        $sebelum = (new LineStatusHistory)->stateAt(Carbon::now()->subMinute());

        $this->assertArrayNotHasKey($line->id, $sebelum->all());
    }

    public function test_line_yang_mati_tidak_dibaca_sebagai_berjalan(): void
    {
        // empat-empatnya off; sebelum ini terbaca 'running' karena fallback
        $this->assertSame('off', LineStatusHistory::worst(['off', 'off', 'off', 'off']));
        $this->assertSame('running', LineStatusHistory::worst(['off', 'running', 'off', 'off']));
        $this->assertSame('stop', LineStatusHistory::worst(['off', 'stop']));
        $this->assertSame('henkaten', LineStatusHistory::worst(['off', 'henkaten']));
    }

    public function test_rentang_penggeser_hanya_melihat_line_ini(): void
    {
        /*
         * Penggeser di halaman line hanya bicara tentang line itu. Memakai
         * batas se-origin membuat sebagian besar penggeser jatuh di waktu yang
         * line ini belum punya datanya, dan semuanya tampil "belum tercatat" —
         * persis gejala yang dilaporkan untuk AS004.
         */
        $origin = Origin::create(['name' => 'ASSY']);
        $buat = fn (string $nama) => Line::create([
            'name' => $nama, 'origin_id' => $origin->id,
            'status_man' => 'running', 'status_method' => 'running',
            'status_machine' => 'running', 'status_material' => 'running',
        ]);

        Carbon::setTestNow(Carbon::parse('2026-10-12 08:00:00'));
        $lama = $buat('ASAN01');

        Carbon::setTestNow(Carbon::parse('2026-10-12 14:00:00'));
        $baru = $buat('ASAN02');

        Carbon::setTestNow();

        [$dari] = (new LineStatusHistory)->rangeLine($baru->id);
        $this->assertSame('2026-10-12 14:00:00', $dari->toDateTimeString(), 'ikut line sendiri');

        [$dariLama] = (new LineStatusHistory)->rangeLine($lama->id);
        $this->assertSame('2026-10-12 08:00:00', $dariLama->toDateTimeString());

        // batas se-origin memang lebih awal — itulah yang dulu dipakai
        [$dariOrigin] = (new LineStatusHistory)->range($origin->id);
        $this->assertSame('2026-10-12 08:00:00', $dariOrigin->toDateTimeString());
    }

    public function test_perubahan_status_tercatat_satu_baris(): void
    {
        $line = $this->buatLine();
        // Observer hanya memakai event `updated`, jadi pembuatan line di atas
        // belum menulis riwayat apa pun. Baris ini menjaga asumsi itu tetap
        // benar kalau kelak ada hook pada `created`.
        LineStatusEvent::query()->delete();

        $line->status_man = 'henkaten';
        $line->save();

        $this->assertDatabaseCount('line_status_events', 1);
        $this->assertDatabaseHas('line_status_events', [
            'line_id' => $line->id,
            'type' => 'man',
            'from_status' => 'running',
            'to_status' => 'henkaten',
        ]);
    }

    public function test_menyimpan_tanpa_perubahan_status_tidak_menulis_riwayat(): void
    {
        $line = $this->buatLine();
        LineStatusEvent::query()->delete();

        // kolom lain berubah, status tidak
        $line->status_shift_key = 'shift-1-2026-10-08';
        $line->save();

        $this->assertDatabaseCount('line_status_events', 0);
    }

    public function test_menyimpan_nilai_yang_sama_tidak_menulis_riwayat(): void
    {
        $line = $this->buatLine(['status_man' => 'henkaten']);
        LineStatusEvent::query()->delete();

        $line->status_man = 'henkaten';
        $line->save();

        $this->assertDatabaseCount('line_status_events', 0);
    }

    public function test_beberapa_tipe_berubah_sekaligus_jadi_beberapa_baris(): void
    {
        $line = $this->buatLine();
        LineStatusEvent::query()->delete();

        $line->status_man = 'henkaten';
        $line->status_machine = 'stop';
        $line->save();

        $this->assertDatabaseCount('line_status_events', 2);
    }

    public function test_riwayat_ikut_batal_saat_transaksi_dibatalkan(): void
    {
        $line = $this->buatLine();
        LineStatusEvent::query()->delete();

        try {
            \DB::transaction(function () use ($line) {
                $line->status_man = 'stop';
                $line->save();

                throw new \RuntimeException('batalkan');
            });
        } catch (\RuntimeException) {
            // disengaja
        }

        // Riwayat tidak boleh mencatat perubahan yang tidak jadi tersimpan.
        $this->assertDatabaseCount('line_status_events', 0);
    }

    public function test_keadaan_pada_waktu_tertentu(): void
    {
        $line = $this->buatLine();
        LineStatusEvent::query()->delete();

        $dasar = Carbon::parse('2026-10-08 07:00:00');

        foreach ([
            ['man', 'henkaten', $dasar->copy()->addMinutes(12)],
            ['machine', 'stop', $dasar->copy()->addMinutes(160)],
            ['machine', 'running', $dasar->copy()->addMinutes(185)],
            ['man', 'running', $dasar->copy()->addMinutes(240)],
        ] as [$type, $ke, $saat]) {
            LineStatusEvent::create([
                'line_id' => $line->id,
                'type' => $type,
                'from_status' => null,
                'to_status' => $ke,
                'changed_at' => $saat,
            ]);
        }

        $riwayat = app(LineStatusHistory::class);

        // 09:40 — mesin baru saja berhenti, operator baru masih dibimbing
        $pada0940 = $riwayat->stateAt($dasar->copy()->addMinutes(161));
        $this->assertSame('henkaten', $pada0940[$line->id]['man']);
        $this->assertSame('stop', $pada0940[$line->id]['machine']);

        // 11:30 — dua-duanya sudah beres
        $pada1130 = $riwayat->stateAt($dasar->copy()->addMinutes(270));
        $this->assertSame('running', $pada1130[$line->id]['man']);
        $this->assertSame('running', $pada1130[$line->id]['machine']);

        // 07:05 — belum ada apa pun yang tercatat untuk line ini
        $pada0705 = $riwayat->stateAt($dasar->copy()->addMinutes(5));
        $this->assertFalse($pada0705->has($line->id));
    }
}
