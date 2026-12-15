<?php

namespace Tests\Feature;

use App\Models\Employee;
use App\Models\Line;
use App\Models\Origin;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Sebelum ada EnsureOriginAccess, user origin mana pun bisa membuka halaman
 * line milik origin lain DAN mematikan status mesinnya lewat GET biasa:
 * dashboardLine() memakai Line hasil route binding tanpa pernah bertanya line
 * itu milik siapa, dan middleware yang ada cuma mengecek origin sedang
 * nonaktif atau tidak -- bukan apakah origin itu milik user.
 *
 * Halaman per-origin tidak ikut dikunci jadi 403: yang diuji di sini adalah
 * datanya tidak bocor, bukan status HTTP-nya. Itu mengikuti perilaku yang
 * sudah ada (lihat DokumenPerOriginTest, ReportAnalitikTest).
 */
class AksesLintasOriginTest extends TestCase
{
    use RefreshDatabase;

    private array $status = [
        'status_man' => 'running', 'status_machine' => 'running',
        'status_method' => 'running', 'status_material' => 'running',
    ];

    /** @return array{0: User, 1: Line, 2: Line} user origin A, line A, line B */
    private function duaOrigin(): array
    {
        $punyaSaya = Origin::create(['name' => 'DC']);
        $punyaOrangLain = Origin::create(['name' => 'ELECTRIC']);

        $lineSaya = Line::create(['name' => 'DCAA01', 'origin_id' => $punyaSaya->id,
            'photo' => 'DC-line.png', 'total_emp' => 6] + $this->status);
        $lineOrangLain = Line::create(['name' => 'RAHASIA-01', 'origin_id' => $punyaOrangLain->id,
            'photo' => 'AS1.png', 'total_emp' => 6] + $this->status);

        $user = User::create(['name' => 'Manager DC', 'npk' => '990101', 'role' => 'MGR',
            'password' => bcrypt('rahasia'), 'origin_id' => $punyaSaya->id]);

        return [$user, $lineSaya, $lineOrangLain];
    }

    public function test_line_milik_origin_lain_tidak_bisa_dibuka(): void
    {
        [$user, , $lineOrangLain] = $this->duaOrigin();

        $this->actingAs($user)->get('/line/'.$lineOrangLain->id)->assertNotFound();
    }

    public function test_status_line_milik_origin_lain_tidak_bisa_diubah(): void
    {
        [$user, , $lineOrangLain] = $this->duaOrigin();

        $this->actingAs($user)
            ->get('/dashboard/updateStatus/'.$lineOrangLain->id.'?onOffSwitch=off')
            ->assertNotFound();

        $this->assertSame('running', $lineOrangLain->fresh()->status_machine);
    }

    public function test_origin_lain_di_url_tidak_membocorkan_line_nya(): void
    {
        $punyaOrangLain = Origin::create(['name' => 'ELECTRIC']);
        $punyaSaya = Origin::create(['name' => 'DC']);
        Line::create(['name' => 'RAHASIA-01', 'origin_id' => $punyaOrangLain->id,
            'photo' => 'AS1.png', 'total_emp' => 6] + $this->status);
        // dua origin: cabang inilah yang memakai $originId dari URL apa adanya
        $user = User::create(['name' => 'Manager', 'npk' => '990102', 'role' => 'MGR',
            'password' => bcrypt('rahasia'),
            'origin_id' => json_encode([$punyaSaya->id, Origin::create(['name' => 'MA'])->id])]);

        foreach (['/dashboard/', '/lineDashboard/'] as $halaman) {
            $this->actingAs($user)->get($halaman.$punyaOrangLain->id)
                ->assertDontSee('RAHASIA-01');
        }
    }

    public function test_akses_ke_origin_sendiri_tetap_jalan(): void
    {
        [$user, $lineSaya] = $this->duaOrigin();

        $this->actingAs($user)->get('/line/'.$lineSaya->id)->assertOk();
        $this->actingAs($user)->get('/dashboard/'.$lineSaya->origin_id)->assertOk();
        $this->actingAs($user)
            ->get('/dashboard/updateStatus/'.$lineSaya->id.'?onOffSwitch=off')
            ->assertOk();
    }

    /**
     * Sapuan atas SEMUA halaman yang menerima {originId}. Empat di antaranya
     * (employee, planning, active, attendance) dulu menampilkan karyawan dan
     * line plant lain begitu id-nya ditempel di URL. Daftar ini sengaja utuh:
     * halaman per-origin berikutnya ikut terjaga tanpa menulis tes baru.
     */
    public function test_tidak_ada_halaman_per_origin_yang_membocorkan_origin_lain(): void
    {
        $orangLain = Origin::create(['name' => 'ELECTRIC']);
        $saya = Origin::create(['name' => 'DC']);
        $kedua = Origin::create(['name' => 'MA']);

        Line::create(['name' => 'BOCOR-XYZ', 'origin_id' => $orangLain->id,
            'photo' => 'AS1.png', 'total_emp' => 6] + $this->status);
        Employee::create(['name' => 'OPR-BOCOR', 'npk' => '880001', 'origin_id' => $orangLain->id,
            'role' => 'Operator', 'status' => 'active', 'photo' => '']);

        // dua origin: cabang yang dulu memakai $originId dari URL apa adanya
        $user = User::create(['name' => 'Manager', 'npk' => '990301', 'role' => 'MGR',
            'password' => bcrypt('rahasia'), 'origin_id' => json_encode([$saya->id, $kedua->id])]);

        $halaman = ['/dashboard/', '/lineDashboard/', '/dashboard/report/', '/dashboard/live/',
            '/employee/', '/employee/planning/', '/employee/active/', '/machines/',
            '/attendance/', '/attendance/history/', '/history/', '/safetyThemeHistory/',
            '/settings/', '/henkatenManagement/', '/opl/', '/standard/', '/skillMatrix/',
            '/operational-context/'];

        foreach ($halaman as $jalur) {
            $this->actingAs($user)->get($jalur.$orangLain->id)
                ->assertDontSee('BOCOR-XYZ')
                ->assertDontSee('OPR-BOCOR');
        }
    }
}
