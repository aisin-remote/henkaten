<?php

namespace Tests\Feature;

use App\Models\Line;
use App\Models\Origin;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Rentang tanggal pada penyimpanan henkaten.
 *
 * Kolomnya kolom teks biasa yang diisi daterangepicker, jadi isinya bisa saja
 * kosong atau diketik tangan. Sebelum dijaga, keduanya membuat Carbon melempar
 * InvalidFormatException dan pemakai mendapat halaman error — bukan pesan yang
 * bisa ditindaklanjuti.
 */
class StoreHenkatenTanggalTest extends TestCase
{
    use RefreshDatabase;

    private function user(): array
    {
        $origin = Origin::create(['name' => 'DC']);
        $line = Line::create([
            'name' => 'DCAA01',
            'origin_id' => $origin->id,
            'status_man' => 'running',
            'status_method' => 'running',
            'status_machine' => 'running',
            'status_material' => 'running',
            'photo' => 'AS1.png',
            'total_emp' => 6,
        ]);

        $user = User::create([
            'name' => 'Petugas',
            'npk' => substr(uniqid(), -6),
            'role' => 'SPV',
            'password' => bcrypt('rahasia'),
            'origin_id' => $origin->id,
        ]);

        return [$user, $origin, $line];
    }

    private function kirim(array $ubah = [])
    {
        [$user, $origin, $line] = $this->user();

        return $this->actingAs($user)->post('/dashboard/storeHenkaten', array_merge([
            'line' => $line->id,
            'origin' => $origin->id,
            'status' => 'henkaten',
            'planned' => '',
            'unplanned' => '',
        ], $ubah));
    }

    public function test_tanggal_kosong_memberi_pesan_bukan_halaman_error(): void
    {
        $this->kirim()
            ->assertRedirect()
            ->assertSessionHas('error', 'Belum memilih rentang tanggal!');
    }

    public function test_hanya_satu_tanggal_juga_ditolak(): void
    {
        $this->kirim(['planned' => '10/09/2026'])
            ->assertRedirect()
            ->assertSessionHas('error', 'Belum memilih rentang tanggal!');
    }

    public function test_tanggal_diketik_tangan_dengan_format_lain_ditolak_dengan_pesan(): void
    {
        $this->kirim(['planned' => '9 Oktober 2026 - 10 Oktober 2026'])
            ->assertRedirect()
            ->assertSessionHas('error', 'Format tanggal tidak dikenali. Pilih ulang lewat kalender.');
    }

    public function test_kolom_unplanned_dipakai_saat_planned_kosong(): void
    {
        // kolom yang tidak diisi terkirim sebagai string kosong, bukan null;
        // kalau controller memakai ?? dan bukan ?:, unplanned tidak pernah terbaca
        $this->kirim(['planned' => '', 'unplanned' => ''])
            ->assertSessionHas('error', 'Belum memilih rentang tanggal!');

        $this->kirim(['planned' => '', 'unplanned' => 'bukan tanggal - juga bukan'])
            ->assertSessionHas('error', 'Format tanggal tidak dikenali. Pilih ulang lewat kalender.');
    }
}
