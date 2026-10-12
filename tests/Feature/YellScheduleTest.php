<?php

namespace Tests\Feature;

use App\Models\Origin;
use App\Models\User;
use App\Models\Yell;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class YellScheduleTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    public function test_yel_yel_berulang_pada_tanggal_yang_sama_di_bulan_lain(): void
    {
        $yell = $this->yell('2025-05-12');

        $this->assertSame(
            $yell->id,
            Yell::forCalendarDate('2026-10-12')->firstOrFail()->id
        );
        $this->assertFalse(Yell::forCalendarDate('2026-10-13')->exists());
    }

    public function test_dashboard_menampilkan_yel_yel_sesuai_angka_tanggal(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-10-12 08:00:00'));
        $origin = Origin::create(['name' => 'DC']);
        $user = User::create([
            'name' => 'Manager',
            'npk' => '123456',
            'role' => 'MGR',
            'password' => bcrypt('rahasia'),
            'origin_id' => $origin->id,
        ]);
        $this->yell('2025-05-12');

        $html = $this->actingAs($user)
            ->get('/dashboard/' . $origin->id)
            ->assertOk()
            ->assertSeeText('Yel pertama')
            ->assertSeeText('Yel kedua')
            ->assertSeeText('Yel ketiga')
            ->assertSee('data-yell-preview', false)
            ->getContent();

        preg_match('/<button[^>]*data-yell-preview[^>]*>(.*?)<\/button>/s', $html, $preview);
        $this->assertStringContainsString('Yel pertama', $preview[1]);
        $this->assertStringNotContainsString('Yel kedua', $preview[1]);
        $this->assertStringNotContainsString('Yel ketiga', $preview[1]);
        $this->assertStringNotContainsString('<b>1</b>', $preview[1]);
    }

    public function test_master_menolak_dua_jadwal_pada_angka_tanggal_yang_sama(): void
    {
        $user = $this->user('654321');
        $this->yell('2025-05-12');

        $this->actingAs($user)
            ->from('/yell')
            ->post('/yellStore', [
                'day' => 12,
                'item_no_1' => 'Lain satu',
                'item_no_2' => 'Lain dua',
                'item_no_3' => 'Lain tiga',
            ])
            ->assertRedirect('/yell')
            ->assertSessionHasErrors('day');
    }

    public function test_jadwal_yang_sama_tetap_bisa_diedit(): void
    {
        $user = $this->user('111222');
        $yell = $this->yell('2025-05-12');

        $this->actingAs($user)
            ->putJson('/yell/' . $yell->id, [
                'day' => 12,
                'item_no_1' => 'Yel diperbarui',
                'item_no_2' => 'Yel kedua',
                'item_no_3' => 'Yel ketiga',
            ])
            ->assertOk()
            ->assertJsonPath('status', 'success');

        $this->assertDatabaseHas('yells', [
            'id' => $yell->id,
            'date' => '2000-01-12',
            'item_no_1' => 'Yel diperbarui',
        ]);
    }

    private function yell(string $date): Yell
    {
        return Yell::create([
            'name' => 'Yel pertama',
            'item_no_1' => 'Yel pertama',
            'item_no_2' => 'Yel kedua',
            'item_no_3' => 'Yel ketiga',
            'date' => $date,
        ]);
    }

    private function user(string $npk): User
    {
        $origin = Origin::firstOrCreate(['name' => 'DC']);

        return User::create([
            'name' => 'Manager',
            'npk' => $npk,
            'role' => 'MGR',
            'password' => bcrypt('rahasia'),
            'origin_id' => $origin->id,
        ]);
    }
}
