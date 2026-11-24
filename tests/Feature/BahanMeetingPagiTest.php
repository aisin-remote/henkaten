<?php

namespace Tests\Feature;

use App\Models\Approval;
use App\Models\Henkaten;
use App\Models\Line;
use App\Models\Origin;
use App\Models\Shift;
use App\Models\Troubleshoot;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Kartu bahan meeting pagi di dashboard.
 *
 * Rapat pagi membahas "ada apa semalam / kemarin", jadi jendelanya mulai
 * kemarin pukul 00:00: tiga shift kemarin ditambah shift malam yang baru
 * berakhir pagi ini.
 */
class BahanMeetingPagiTest extends TestCase
{
    use RefreshDatabase;

    private Origin $origin;

    private Line $line;

    private Shift $shift1;

    private Shift $shift3;

    protected function setUp(): void
    {
        parent::setUp();

        // jam tetap: Shift 3 (22:16-06:00) sedang berjalan menuju pagi
        Carbon::setTestNow(Carbon::parse('2026-10-12 07:00:00'));

        $this->origin = Origin::create(['name' => 'DC']);
        $this->line = Line::create([
            'name' => 'DCAA01',
            'origin_id' => $this->origin->id,
            'status_man' => 'running',
            'status_method' => 'running',
            'status_machine' => 'running',
            'status_material' => 'running',
            'photo' => 'AS1.png',
            'total_emp' => 6,
        ]);

        $this->shift1 = Shift::create(['name' => 'Shift 1', 'time_start' => '06:00:00', 'time_end' => '14:15:00']);
        Shift::create(['name' => 'Shift 2', 'time_start' => '14:16:00', 'time_end' => '22:15:00']);
        $this->shift3 = Shift::create(['name' => 'Shift 3', 'time_start' => '22:16:00', 'time_end' => '06:00:00']);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    private function lapor(string $kapan, Shift $shift, array $ubah = []): Henkaten
    {
        $henkaten = Henkaten::create(array_merge([
            'line_id' => $this->line->id,
            'shift_id' => $shift->id,
            '4M' => 'machine',
            'status' => 'henkaten',
            'abnormality' => 'Die flashing ' . $kapan,
            'date' => Carbon::parse($kapan),
            'is_done' => '0',
        ], $ubah));

        return $henkaten;
    }

    private function user(): User
    {
        return User::create([
            'name' => 'Petugas',
            'npk' => substr(uniqid(), -6),
            'role' => 'SPV',
            'password' => bcrypt('rahasia'),
            'origin_id' => $this->origin->id,
        ]);
    }

    public function test_shift_malam_yang_melewati_tengah_malam_tetap_satu_kelompok(): void
    {
        /*
         * Ini alasan pengelompokannya memakai Shift::occurrenceKey() dan bukan
         * tanggal kejadian: Shift 3 mulai 22:16 kemarin dan berakhir 06:00 hari
         * ini. Kalau dikunci ke tanggal, satu shift yang sama terbelah dua.
         */
        $this->lapor('2026-10-11 23:30:00', $this->shift3);
        $this->lapor('2026-10-12 02:00:00', $this->shift3);

        $hasil = Henkaten::bahanMeeting($this->origin->id);

        $this->assertCount(1, $hasil, 'dua kejadian satu shift harus satu kelompok');
        $this->assertCount(2, $hasil->first());
        $this->assertStringStartsWith('2026-10-11:', $hasil->keys()->first());
    }

    public function test_shift_yang_berbeda_dipisah(): void
    {
        $this->lapor('2026-10-11 08:00:00', $this->shift1);
        $this->lapor('2026-10-11 23:30:00', $this->shift3);

        $hasil = Henkaten::bahanMeeting($this->origin->id);

        $this->assertCount(2, $hasil);
        // yang terbaru di atas: shift malam dulu, baru shift pagi kemarin
        $this->assertSame('Shift 3', $hasil->first()->first()->shift->name);
    }

    public function test_kejadian_sebelum_kemarin_tidak_ikut(): void
    {
        $this->lapor('2026-10-10 08:00:00', $this->shift1);
        $ikut = $this->lapor('2026-10-11 08:00:00', $this->shift1);

        $hasil = Henkaten::bahanMeeting($this->origin->id)->flatten();

        $this->assertCount(1, $hasil);
        $this->assertSame($ikut->id, $hasil->first()->id);
    }

    public function test_line_plant_lain_tidak_ikut(): void
    {
        $lain = Origin::create(['name' => 'MA']);
        $lineLain = Line::create([
            'name' => 'MA001',
            'origin_id' => $lain->id,
            'status_man' => 'running',
            'status_method' => 'running',
            'status_machine' => 'running',
            'status_material' => 'running',
            'photo' => 'AS1.png',
            'total_emp' => 6,
        ]);
        Henkaten::create([
            'line_id' => $lineLain->id,
            'shift_id' => $this->shift1->id,
            '4M' => 'machine',
            'status' => 'henkaten',
            'date' => Carbon::parse('2026-10-11 08:00:00'),
            'is_done' => '0',
        ]);
        $this->lapor('2026-10-11 08:00:00', $this->shift1);

        $this->assertCount(1, Henkaten::bahanMeeting($this->origin->id)->flatten());
    }

    public function test_status_tiap_baris_memakai_aturan_approval_bertingkat(): void
    {
        // belum ditangani
        $this->lapor('2026-10-11 08:00:00', $this->shift1);

        // ditangani tapi approval belum lengkap untuk levelnya
        $menunggu = $this->lapor('2026-10-11 09:00:00', $this->shift1);
        Troubleshoot::create(['henkaten_id' => $menunggu->id, 'troubleshoot' => 'x', 'result_check' => 'ok', 'inspection_report' => 'no need', 'before_treatment' => 'ng', 'after_treatment' => 'ok']);
        Approval::create(['henkaten_id' => $menunggu->id, 'status' => 'Supervisor', 'ldr' => 'Leader']);

        // selesai: level Leader cukup ldr saja
        $selesai = $this->lapor('2026-10-11 10:00:00', $this->shift1);
        Troubleshoot::create(['henkaten_id' => $selesai->id, 'troubleshoot' => 'x', 'result_check' => 'ok', 'inspection_report' => 'no need', 'before_treatment' => 'ng', 'after_treatment' => 'ok']);
        Approval::create(['henkaten_id' => $selesai->id, 'status' => 'Leader', 'ldr' => 'Leader']);

        $hasil = Henkaten::bahanMeeting($this->origin->id)->flatten()->keyBy('id');

        $this->assertFalse((bool) $hasil[$this->line->henkaten()->oldest('date')->first()->id]->sudah_ditangani);
        $this->assertTrue((bool) $hasil[$menunggu->id]->sudah_ditangani);
        $this->assertFalse((bool) $hasil[$menunggu->id]->approval_lengkap);
        $this->assertTrue((bool) $hasil[$selesai->id]->sudah_ditangani);
        $this->assertTrue((bool) $hasil[$selesai->id]->approval_lengkap);
    }

    public function test_kartu_tampil_di_dashboard(): void
    {
        $this->lapor('2026-10-11 23:30:00', $this->shift3);

        $html = $this->actingAs($this->user())
            ->get('/dashboard/' . $this->origin->id)
            ->assertOk()
            ->getContent();

        $this->assertStringContainsString('Bahan meeting pagi', $html);
        $this->assertStringContainsString('Shift 3', $html);
        $this->assertStringContainsString('Die flashing 2026-10-11 23:30:00', $html);
        $this->assertStringContainsString('Belum ditangani', $html);
    }

    public function test_lihat_membuka_modal_detail_bukan_pindah_halaman(): void
    {
        /*
         * Saat rapat, bahan dibacakan satu per satu. Pindah ke halaman line lalu
         * kembali untuk tiap baris memutus alurnya — jadi detailnya dibuka
         * sebagai modal, memakai partial yang sama dengan halaman Line.
         */
        $henkaten = $this->lapor('2026-10-11 23:30:00', $this->shift3);
        Troubleshoot::create([
            'henkaten_id' => $henkaten->id,
            'troubleshoot' => 'Ganti bit screw, setel torsi ulang',
            'result_check' => 'ok',
            'inspection_report' => 'need',
            'before_treatment' => 'ng',
            'after_treatment' => 'ok',
        ]);

        $html = $this->actingAs($this->user())
            ->get('/dashboard/' . $this->origin->id)
            ->assertOk()
            ->getContent();

        // tombol, bukan tautan ke halaman line
        $this->assertStringContainsString(
            '<button type="button" class="btn btn-light btn-sm detail" data-history-id="' . $henkaten->id . '">Lihat</button>',
            $html
        );

        // modalnya ditunda seperti di halaman Line
        $this->assertStringContainsString('data-modal-id="' . $henkaten->id . 'Detail"', $html);

        // isinya: abnormality DAN penanganannya
        $this->assertStringContainsString('DIE FLASHING 2026-10-11 23:30:00', $html);
        $this->assertStringContainsString('GANTI BIT SCREW, SETEL TORSI ULANG', $html);
    }

    public function test_kartu_meeting_tidak_menimbulkan_kueri_per_baris(): void
    {
        // tiap baris merender modal detail yang membaca troubleshoot &
        // henkatenManagement; tanpa eager load itu jadi N+1
        foreach (range(1, 5) as $i) {
            $h = $this->lapor('2026-10-11 ' . (15 + $i) . ':00:00', $this->shift3);
            Troubleshoot::create([
                'henkaten_id' => $h->id, 'troubleshoot' => 'x', 'result_check' => 'ok',
                'inspection_report' => 'no need', 'before_treatment' => 'ng', 'after_treatment' => 'ok',
            ]);
        }

        \DB::enableQueryLog();
        \DB::flushQueryLog();
        Henkaten::bahanMeeting($this->origin->id)->flatten()->each(
            fn ($h) => [$h->troubleshoot?->troubleshoot, $h->henkatenManagement?->henkaten_item, $h->case_number, $h->machine_label]
        );
        $kueri = count(\DB::getQueryLog());
        \DB::disableQueryLog();

        // 1 utama + 1 line + 1 shift + 1 troubleshoot + 1 henkatenManagement + 1 reference
        $this->assertLessThanOrEqual(6, $kueri, 'relasi harus dimuat sekaligus');
    }

    public function test_tanpa_abnormality_kartunya_bilang_tidak_ada_bahan(): void
    {
        $html = $this->actingAs($this->user())
            ->get('/dashboard/' . $this->origin->id)
            ->assertOk()
            ->getContent();

        $this->assertStringContainsString('Tidak ada abnormality sejak kemarin', $html);
    }
}
