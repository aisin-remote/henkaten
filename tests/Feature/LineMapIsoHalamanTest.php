<?php

namespace Tests\Feature;

use App\Models\Line;
use App\Models\Origin;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Pemasangan peta ISO di halaman Line.
 *
 * LineMapIsoTest menguji partial-nya sendiri. Yang diuji di sini sambungannya:
 * saklar Denah/Iso dan stylesheet-nya. Dua hal ini gagal diam-diam —
 * figure-nya tetap tergambar, cuma tanpa warna dan tanpa cara pindah
 * tampilan — jadi tidak akan ketahuan dari tes partial.
 *
 * 14 dari 51 line fotonya memang tidak ada di disk. Line seperti itu HARUS
 * jatuh ke tampilan denah datar, bukan menampilkan kotak ISO kosong.
 */
class LineMapIsoHalamanTest extends TestCase
{
    use RefreshDatabase;

    private Origin $origin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->origin = Origin::create(['name' => 'DC']);
    }

    private function halaman(string $photo): string
    {
        $line = Line::create([
            'name' => 'DCAA01',
            'origin_id' => $this->origin->id,
            'status_man' => 'running',
            'status_method' => 'running',
            'status_machine' => 'running',
            'status_material' => 'running',
            'photo' => $photo,
            'total_emp' => 6,
        ]);

        $user = User::create([
            'name' => 'Petugas',
            'npk' => substr(uniqid(), -6),
            'role' => 'JP',
            'password' => bcrypt('rahasia'),
            'origin_id' => $this->origin->id,
        ]);

        return $this->actingAs($user)
            ->get('/line/'.$line->id.'/'.$this->origin->id)
            ->assertOk()
            ->getContent();
    }

    public function test_line_dengan_model_iso_membuka_tampilan_iso_dan_menyembunyikan_denah_datar(): void
    {
        $html = $this->halaman('AS1.png');

        // tombol Iso aktif dan bisa ditekan
        $this->assertMatchesRegularExpression('/<button[^>]*class="is-on"[^>]*data-map-view="iso"/', $html);
        $this->assertDoesNotMatchRegularExpression('/data-map-view="iso"[^>]*disabled/', $html);

        // figure-nya benar-benar tergambar, bukan pesan "belum tersedia"
        $this->assertStringContainsString('class="iso line-map-iso"', $html);
        $this->assertStringContainsString('class="iso-equipment', $html);
        $this->assertStringNotContainsString('Denah ISO belum tersedia', $html);

        // denah datar disembunyikan dari awal supaya tidak berkedip
        $this->assertMatchesRegularExpression('/<div class="line-map"\s+hidden\s*>/', $html);
    }

    public function test_line_tanpa_model_iso_tetap_memakai_denah_datar(): void
    {
        $html = $this->halaman('tidak-ada-di-disk.png');

        // Iso dimatikan, Denah yang aktif
        $this->assertMatchesRegularExpression('/data-map-view="iso"[^>]*disabled/', $html);
        $this->assertMatchesRegularExpression('/<button[^>]*class="is-on"[^>]*data-map-view="2d"/', $html);

        $this->assertStringContainsString('Denah ISO belum tersedia', $html);
        $this->assertStringNotContainsString('class="iso-equipment"', $html);

        // denah datar TIDAK disembunyikan — kalau tidak, kartunya kosong sama sekali
        $this->assertMatchesRegularExpression('/<div class="line-map"\s*>/', $html);
        $this->assertDoesNotMatchRegularExpression('/<div class="line-map"\s+hidden/', $html);
    }

    public function test_halaman_memuat_stylesheet_anatomy(): void
    {
        /*
         * Tanpa berkas ini figure-nya tetap tergambar tapi semua variabel
         * --anatomy-* kosong: jadi siluet hitam tanpa warna status.
         */
        $html = $this->halaman('AS1.png');

        $this->assertMatchesRegularExpression('#<link rel="stylesheet" href="[^"]*css/anatomy-iso\.css(\?v=\d+)?"#', $html);
        $this->assertFileExists(public_path('css/anatomy-iso.css'));
    }

    public function test_saklar_peta_memindahkan_kedua_tampilan(): void
    {
        /*
         * Handler-nya didelegasikan ke document: modal di halaman ini dipasang
         * belakangan dari <template>, dan binding langsung pernah mati diam-diam
         * karena skrip lain melempar lebih dulu.
         */
        $html = $this->halaman('AS1.png');

        $this->assertStringContainsString("\$(document).on('click', '.map-switch [data-map-view]'", $html);
        $this->assertStringContainsString("\$('.line-map-iso').prop('hidden', !iso)", $html);
        $this->assertStringContainsString("\$('.line-map').prop('hidden', iso)", $html);
    }

    public function test_parameter_arah_memilih_arah_pandang_peta(): void
    {
        // tombol putar mengambil halaman ini dengan ?arah=N lalu mengganti petanya
        $line = Line::create([
            'name' => 'DCAA02', 'origin_id' => $this->origin->id, 'status_man' => 'running',
            'status_method' => 'running', 'status_machine' => 'running', 'status_material' => 'running',
            'photo' => 'AS1.png', 'total_emp' => 6,
        ]);
        $user = User::create(['name' => 'P', 'npk' => substr(uniqid(), -6), 'role' => 'JP',
            'password' => bcrypt('x'), 'origin_id' => $this->origin->id]);

        $html = $this->actingAs($user)->get('/line/'.$line->id.'/'.$this->origin->id.'?arah=3')->assertOk()->getContent();
        $this->assertStringContainsString('class="iso line-map-iso" data-arah="3"', $html);

        $html = $this->actingAs($user)->get('/line/'.$line->id.'/'.$this->origin->id.'?arah=99')->assertOk()->getContent();
        $this->assertStringContainsString('data-arah="3"', $html, 'di luar rentang dijepit ke 0..3');
    }
}
