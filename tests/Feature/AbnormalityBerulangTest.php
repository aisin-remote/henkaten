<?php

namespace Tests\Feature;

use App\Models\Henkaten;
use App\Models\Line;
use App\Models\Origin;
use App\Models\Troubleshoot;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Deteksi abnormality yang berulang di satu line.
 *
 * Gunanya henkaten adalah mencegah hal yang sama terulang, tapi sebelum ini
 * tidak ada satu pun tempat yang bilang "ini yang ke sekian". Di produksi ada
 * 202 kombinasi line+abnormality yang berulang, yang terbanyak 8 kali.
 */
class AbnormalityBerulangTest extends TestCase
{
    use RefreshDatabase;

    private Line $line;

    private Line $lineLain;

    protected function setUp(): void
    {
        parent::setUp();

        $origin = Origin::create(['name' => 'DC']);
        $this->line = $this->buatLine($origin, 'DCAA01');
        $this->lineLain = $this->buatLine($origin, 'DCAA02');
    }

    private function buatLine(Origin $origin, string $nama): Line
    {
        return Line::create([
            'name' => $nama,
            'origin_id' => $origin->id,
            'status_man' => 'running',
            'status_method' => 'running',
            'status_machine' => 'running',
            'status_material' => 'running',
            'photo' => 'AS1.png',
            'total_emp' => 6,
        ]);
    }

    private function lapor(Line $line, string $abnormality, string $jenis = 'machine', $tanggal = null): Henkaten
    {
        return Henkaten::create([
            'line_id' => $line->id,
            '4M' => $jenis,
            'status' => 'henkaten',
            'abnormality' => $abnormality,
            'date' => $tanggal ?: now(),
            'is_done' => '0',
        ]);
    }

    private function tangani(Henkaten $henkaten, string $isi): void
    {
        Troubleshoot::create([
            'henkaten_id' => $henkaten->id,
            'troubleshoot' => $isi,
            'result_check' => 'ok',
            'inspection_report' => 'no need',
            'before_treatment' => 'ng',
            'after_treatment' => 'ok',
        ]);
    }

    public function test_yang_baru_sekali_terjadi_tidak_dianggap_berulang(): void
    {
        $this->lapor($this->line, 'Die flashing');

        $this->assertTrue(Henkaten::berulangDiLine($this->line->id)->isEmpty());
    }

    public function test_dua_kejadian_sama_terhitung_berulang(): void
    {
        $this->lapor($this->line, 'Die flashing');
        $this->lapor($this->line, 'Die flashing');

        $hasil = Henkaten::berulangDiLine($this->line->id)['machine'];

        $this->assertCount(1, $hasil);
        $this->assertSame('Die flashing', $hasil[0]['teks']);
        $this->assertSame(2, $hasil[0]['jumlah']);
    }

    public function test_beda_kapital_dan_spasi_tetap_dihitung_satu(): void
    {
        // MySQL menyamakannya lewat collation, sqlite tidak — makanya
        // normalisasinya ditulis eksplisit di query-nya
        $this->lapor($this->line, 'Leak general NG');
        $this->lapor($this->line, '  leak GENERAL ng  ');

        $hasil = Henkaten::berulangDiLine($this->line->id)['machine'];

        $this->assertCount(1, $hasil);
        $this->assertSame(2, $hasil[0]['jumlah']);
    }

    public function test_abnormality_sama_di_4m_berbeda_tidak_digabung(): void
    {
        $this->lapor($this->line, 'Ganti part', 'machine');
        $this->lapor($this->line, 'Ganti part', 'machine');
        $this->lapor($this->line, 'Ganti part', 'material');

        $hasil = Henkaten::berulangDiLine($this->line->id);

        $this->assertSame(['machine'], $hasil->keys()->all());
        $this->assertSame(2, $hasil['machine'][0]['jumlah']);
    }

    public function test_line_lain_tidak_ikut_terhitung(): void
    {
        $this->lapor($this->line, 'Produk crack');
        $this->lapor($this->lineLain, 'Produk crack');

        $this->assertTrue(Henkaten::berulangDiLine($this->line->id)->isEmpty());
    }

    public function test_solusi_diambil_dari_penanganan_terakhir_yang_ada(): void
    {
        /*
         * Kejadian TERBARU sering belum di-troubleshoot — itu justru alasan
         * orang membuka panel ini. Kalau solusinya diambil dari kejadian
         * terbaru begitu saja, yang muncul kosong padahal penanganannya ada.
         */
        $lama = $this->lapor($this->line, 'Bit screw patah', 'machine', now()->subDays(30));
        $this->tangani($lama, 'Ganti bit screw, setel torsi ulang');

        $tengah = $this->lapor($this->line, 'Bit screw patah', 'machine', now()->subDays(10));
        $this->tangani($tengah, 'Ganti bit screw baru');

        $this->lapor($this->line, 'Bit screw patah', 'machine', now());

        $hasil = Henkaten::berulangDiLine($this->line->id)['machine'];

        $this->assertSame(3, $hasil[0]['jumlah']);
        $this->assertSame('Ganti bit screw baru', $hasil[0]['solusi']);
    }

    public function test_tanpa_penanganan_sama_sekali_solusinya_null(): void
    {
        $this->lapor($this->line, 'MP tidak masuk', 'man');
        $this->lapor($this->line, 'MP tidak masuk', 'man');

        $this->assertNull(Henkaten::berulangDiLine($this->line->id)['man'][0]['solusi']);
    }

    public function test_abnormality_kosong_diabaikan(): void
    {
        $this->lapor($this->line, '');
        $this->lapor($this->line, '');

        $this->assertTrue(Henkaten::berulangDiLine($this->line->id)->isEmpty());
    }

    public function test_panel_berulang_sampai_ke_modal_di_halaman_line(): void
    {
        // query yang benar tidak ada gunanya kalau hasilnya tidak terpasang
        // di modal tempat orang mengetik abnormality
        $lama = $this->lapor($this->line, 'Die flashing', 'machine', now()->subDays(5));
        $this->tangani($lama, 'Poles dies, cek dimensi');
        $this->lapor($this->line, 'Die flashing', 'machine');
        $this->lapor($this->line, 'Cuma sekali', 'machine');

        $user = User::create([
            'name' => 'Petugas',
            'npk' => substr(uniqid(), -6),
            'role' => 'SPV',
            'password' => bcrypt('rahasia'),
            'origin_id' => $this->line->origin_id,
        ]);

        $r = $this->actingAs($user)->get('/line/' . $this->line->id . '/' . $this->line->origin_id);

        $r->assertOk();
        $r->assertSee('Pernah terjadi di line ini', false);
        $r->assertSee('data-teks="Die flashing"', false);
        $r->assertSee('Poles dies, cek dimensi', false);
        $r->assertDontSee('data-teks="Cuma sekali"', false);
    }

    public function test_hanya_tiga_terbanyak_yang_ditampilkan(): void
    {
        // panel ini petunjuk sekilas saat mengetik, bukan laporan lengkap
        foreach (['Sering' => 5, 'Sedang' => 4, 'Jarang' => 3, 'Paling jarang' => 2] as $teks => $kali) {
            foreach (range(1, $kali) as $ignored) {
                $this->lapor($this->line, $teks);
            }
        }

        $hasil = Henkaten::berulangDiLine($this->line->id)['machine'];

        $this->assertCount(3, $hasil);
        $this->assertSame(['Sering', 'Sedang', 'Jarang'], $hasil->pluck('teks')->all());
    }

    public function test_pemotongan_dihitung_per_4m(): void
    {
        /*
         * Modal hanya menampilkan satu jenis. Kalau pemotongannya atas seluruh
         * hasil, jenis yang sedang dibuka bisa kehabisan jatah dan panelnya
         * kosong padahal datanya ada.
         */
        foreach (['A' => 5, 'B' => 4, 'C' => 3, 'D' => 2] as $teks => $kali) {
            foreach (range(1, $kali) as $ignored) {
                $this->lapor($this->line, 'Mesin ' . $teks, 'machine');
            }
        }
        $this->lapor($this->line, 'MP tidak masuk', 'man');
        $this->lapor($this->line, 'MP tidak masuk', 'man');

        $hasil = Henkaten::berulangDiLine($this->line->id);

        $this->assertCount(3, $hasil['machine']);
        $this->assertCount(1, $hasil['man'], 'jenis lain tidak boleh ikut terpotong habis');
    }

    public function test_urutan_tetap_saat_jumlahnya_seri(): void
    {
        // seri dipecah oleh yang paling baru, bukan oleh urutan database
        $this->lapor($this->line, 'Lama', 'machine', now()->subDays(30));
        $this->lapor($this->line, 'Lama', 'machine', now()->subDays(29));
        $this->lapor($this->line, 'Baru', 'machine', now()->subDay());
        $this->lapor($this->line, 'Baru', 'machine', now());

        $hasil = Henkaten::berulangDiLine($this->line->id)['machine'];

        $this->assertSame(['Baru', 'Lama'], $hasil->pluck('teks')->all());
    }

    public function test_diurutkan_dari_yang_paling_sering(): void
    {
        foreach (range(1, 3) as $ignored) {
            $this->lapor($this->line, 'Sering');
        }
        $this->lapor($this->line, 'Jarang');
        $this->lapor($this->line, 'Jarang');

        $hasil = Henkaten::berulangDiLine($this->line->id)['machine'];

        $this->assertSame(['Sering', 'Jarang'], $hasil->pluck('teks')->all());
    }
}
