<?php

namespace Tests\Unit;

use App\Models\Line;
use PHPUnit\Framework\TestCase;

/**
 * Tombol pindah line di halaman detail.
 *
 * Tanpa database: yang diuji cuma pengurutan dan perilaku di ujung daftar —
 * di situ letak salah hitungnya, bukan di kuerinya.
 */
class LineTetanggaTest extends TestCase
{
    /** @param string[] $nama */
    private function daftar(array $nama): array
    {
        return array_map(fn ($n) => (new Line)->forceFill(['id' => 'id-' . $n, 'name' => $n]), $nama);
    }

    public function test_tetangga_di_tengah_daftar(): void
    {
        [$sebelum, $sesudah] = Line::tetangga($this->daftar(['DCAA01', 'DCAA02', 'DCAA03']), 'id-DCAA02');

        $this->assertSame('DCAA01', $sebelum->name);
        $this->assertSame('DCAA03', $sesudah->name);
    }

    public function test_line_pertama_tidak_punya_sebelumnya(): void
    {
        [$sebelum, $sesudah] = Line::tetangga($this->daftar(['DCAA01', 'DCAA02']), 'id-DCAA01');

        $this->assertNull($sebelum);
        $this->assertSame('DCAA02', $sesudah->name);
    }

    public function test_line_terakhir_tidak_memutar_ke_awal(): void
    {
        [$sebelum, $sesudah] = Line::tetangga($this->daftar(['DCAA01', 'DCAA02']), 'id-DCAA02');

        $this->assertSame('DCAA01', $sebelum->name);
        $this->assertNull($sesudah);
    }

    public function test_urutan_natural_bukan_alfabet(): void
    {
        // alfabet biasa menaruh DCAA10 sebelum DCAA2
        [$sebelum, $sesudah] = Line::tetangga($this->daftar(['DCAA2', 'DCAA10', 'DCAA1']), 'id-DCAA2');

        $this->assertSame('DCAA1', $sebelum->name);
        $this->assertSame('DCAA10', $sesudah->name);
    }

    public function test_line_yang_tidak_ada_di_daftar_tidak_meledak(): void
    {
        $this->assertSame([null, null], Line::tetangga($this->daftar(['DCAA01']), 'id-entah'));
    }

    public function test_satu_satunya_line_tidak_punya_tetangga(): void
    {
        $this->assertSame([null, null], Line::tetangga($this->daftar(['DCAA01']), 'id-DCAA01'));
    }
}
