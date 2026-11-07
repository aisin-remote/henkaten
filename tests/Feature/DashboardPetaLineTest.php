<?php

namespace Tests\Feature;

use App\Models\Line;
use App\Models\Origin;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DashboardPetaLineTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Tombol "peta area" hanya untuk line yang punya model ISO. Banyak line
     * memakai foto unggahan biasa (INJECTION, PPIC) yang tidak punya manifest
     * di resources/maps -- tombolnya tidak boleh muncul di situ, karena yang
     * terbuka cuma modal kosong.
     */
    public function test_tombol_peta_hanya_untuk_line_yang_punya_model_iso(): void
    {
        $origin = Origin::create(['name' => 'ASSY']);
        $status = ['status_man' => 'running', 'status_machine' => 'running',
            'status_method' => 'running', 'status_material' => 'running'];
        $berpeta = Line::create(['name' => 'AS001', 'origin_id' => $origin->id,
            'photo' => 'AS1.png', 'total_emp' => 6] + $status);
        $tanpaPeta = Line::create(['name' => 'JIG CHECK', 'origin_id' => $origin->id,
            'photo' => 'unggahan-tanpa-model.png', 'total_emp' => 4] + $status);
        $user = User::create(['name' => 'Manager', 'npk' => '123456', 'role' => 'MGR',
            'password' => bcrypt('rahasia'), 'origin_id' => $origin->id]);

        $response = $this->actingAs($user)->get('/dashboard/'.$origin->id);

        $response
            ->assertOk()
            ->assertSee('data-peta-line="'.$berpeta->id.'"', false)
            ->assertSee('data-peta-pilih="'.$berpeta->id.'"', false)
            ->assertDontSee('data-peta-line="'.$tanpaPeta->id.'"', false)
            ->assertDontSee('data-peta-pilih="'.$tanpaPeta->id.'"', false);
    }
}
