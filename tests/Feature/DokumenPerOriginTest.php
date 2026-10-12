<?php

namespace Tests\Feature;

use App\Models\Opl;
use App\Models\Origin;
use App\Models\SkillMatrix;
use App\Models\Standard;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

/**
 * OPL, Standard, dan Skill Matrix dipisah per plant.
 *
 * Sebelumnya ketiganya memanggil ::all() tanpa filter apa pun, jadi berkas DC
 * terlihat oleh BODY, PPIC, dan semua plant lain.
 *
 * origin_id null berarti "berlaku semua plant" — keadaan dokumen yang sudah ada
 * sebelum pemisahan ini. Dokumen seperti itu harus tetap terlihat semua orang.
 */
class DokumenPerOriginTest extends TestCase
{
    use RefreshDatabase;

    private Origin $dc;

    private Origin $lain;

    protected function setUp(): void
    {
        parent::setUp();

        // enum origins di migrasi awal cuma DC/MA/ASSY/ELECTRIC; produksi punya
        // lebih (BODY, INJECTION, PPIC) tapi sqlite menolak lewat CHECK
        $this->dc = Origin::create(['name' => 'DC']);
        $this->lain = Origin::create(['name' => 'ELECTRIC']);
    }

    private function user(Origin $origin, array $semua = null): User
    {
        return User::create([
            'name' => 'Petugas',
            'npk' => substr(uniqid(), -6),
            'role' => 'SPV',
            'password' => bcrypt('rahasia'),
            'origin_id' => $semua ? json_encode($semua) : $origin->id,
        ]);
    }

    /** @return array<string, string> halaman => kunci data di view */
    private function halaman(): array
    {
        return ['/opl' => 'opls', '/standard' => 'standards', '/skillMatrix' => 'skills'];
    }

    private function isiSemuaTabel(): void
    {
        foreach ([Opl::class, Standard::class, SkillMatrix::class] as $model) {
            $model::create(['origin_id' => $this->dc->id, 'file' => 'punya-dc.pdf']);
            $model::create(['origin_id' => $this->lain->id, 'file' => 'punya-lain.pdf']);
            $model::create(['origin_id' => null, 'file' => 'warisan-lama.pdf']);
        }
    }

    public function test_tiap_plant_hanya_melihat_dokumennya_sendiri(): void
    {
        $this->isiSemuaTabel();
        $this->actingAs($this->user($this->dc));

        foreach ($this->halaman() as $url => $kunci) {
            $berkas = $this->get($url)->assertOk()->viewData($kunci)->pluck('file')->all();

            sort($berkas);
            $this->assertSame(['punya-dc.pdf', 'warisan-lama.pdf'], $berkas, $url);
        }
    }

    public function test_dokumen_tanpa_origin_terlihat_semua_plant(): void
    {
        // dokumen lama tidak punya pemilik; kalau disembunyikan, 5 berkas yang
        // selama ini dipakai hilang dari layar semua orang sekaligus
        $this->isiSemuaTabel();
        $this->actingAs($this->user($this->lain));

        foreach ($this->halaman() as $url => $kunci) {
            $berkas = $this->get($url)->assertOk()->viewData($kunci)->pluck('file')->all();

            sort($berkas);
            $this->assertSame(['punya-lain.pdf', 'warisan-lama.pdf'], $berkas, $url);
        }
    }

    public function test_originid_di_url_tidak_bisa_dipakai_mengintip_plant_lain(): void
    {
        /*
         * Tanpa pemeriksaan ini, siapa pun tinggal mengetik id plant lain di
         * URL. User::originAktif() mencocokkannya dulu ke daftar hak pengguna.
         */
        $this->isiSemuaTabel();
        $this->actingAs($this->user($this->dc));

        foreach ($this->halaman() as $url => $kunci) {
            $berkas = $this->get($url . '/' . $this->lain->id)->assertOk()
                ->viewData($kunci)->pluck('file')->all();

            $this->assertNotContains('punya-lain.pdf', $berkas, $url);
        }
    }

    public function test_user_multi_plant_bisa_pindah_lewat_url(): void
    {
        $this->isiSemuaTabel();
        $this->actingAs($this->user($this->dc, [$this->dc->id, $this->lain->id]));

        foreach ($this->halaman() as $url => $kunci) {
            $berkas = $this->get($url . '/' . $this->lain->id)->assertOk()
                ->viewData($kunci)->pluck('file')->all();

            $this->assertContains('punya-lain.pdf', $berkas, $url);
            $this->assertNotContains('punya-dc.pdf', $berkas, $url);
        }
    }

    public function test_unggahan_baru_menempel_ke_plant_pengunggah(): void
    {
        $this->actingAs($this->user($this->lain));

        $this->post('/opl/submit-form', [
            'origin' => $this->lain->id,
            'repeater-group' => [['name' => UploadedFile::fake()->create('cek crimping.pdf', 10, 'application/pdf')]],
        ])->assertRedirect();

        $opl = Opl::sole();
        $this->assertSame($this->lain->id, $opl->origin_id);
        // satu folder per plant: dua plant mengunggah nama berkas yang sama
        // akan saling menimpa kalau ditaruh di satu folder
        $this->assertSame($this->lain->id . '/cek crimping.pdf', $opl->file);
        $this->assertFileExists(public_path('uploads/opl/' . $this->lain->id . '/cek crimping.pdf'));
    }

    public function test_dua_plant_mengunggah_nama_sama_tidak_saling_menimpa(): void
    {
        foreach ([$this->dc, $this->lain] as $origin) {
            $this->actingAs($this->user($origin))->post('/standard/submit-form', [
                'origin' => $origin->id,
                'repeater-group' => [['name' => UploadedFile::fake()->create('standard kerja.pdf', 10, 'application/pdf')]],
            ])->assertRedirect();
        }

        $this->assertSame(2, Standard::count());
        $this->assertCount(2, array_unique(Standard::pluck('file')->all()));

        foreach ([$this->dc, $this->lain] as $origin) {
            $this->assertFileExists(public_path('uploads/standard/' . $origin->id . '/standard kerja.pdf'));
        }
    }

    protected function tearDown(): void
    {
        foreach (['opl', 'standard'] as $folder) {
            foreach ([$this->dc->id ?? null, $this->lain->id ?? null] as $id) {
                if ($id && is_dir($dir = public_path("uploads/{$folder}/{$id}"))) {
                    array_map('unlink', glob($dir . '/*'));
                    rmdir($dir);
                }
            }
        }

        parent::tearDown();
    }
}
