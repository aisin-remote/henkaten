<?php

namespace Tests\Feature;

use App\Models\Origin;
use App\Models\Skill;
use App\Models\User;
use App\Models\Yell;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MasterInteractionTest extends TestCase
{
    use RefreshDatabase;

    public function test_master_yel_memakai_drawer_edit_dan_konfirmasi_aplikasi(): void
    {
        $origin = Origin::create(['name' => 'DC']);
        Yell::create([
            'name' => 'Utamakan keselamatan',
            'item_no_1' => 'Utamakan keselamatan',
            'item_no_2' => 'Ikuti standar kerja',
            'item_no_3' => 'Laporkan kondisi abnormal',
            'date' => '2000-01-12',
        ]);

        $html = $this->actingAs($this->user($origin, '123456'))
            ->get('/yell')
            ->assertOk()
            ->assertSee('id="yellEditDrawer"', false)
            ->assertSee('id="appConfirmModal"', false)
            ->assertSee('data-confirm=', false)
            ->getContent();

        $this->assertStringNotContainsString('window.prompt', $html);
        $this->assertStringNotContainsString('window.alert', $html);
    }

    public function test_master_skill_memakai_drawer_dan_edit_hanya_berlaku_pada_origin_aktif(): void
    {
        $dc = Origin::create(['name' => 'DC']);
        $ma = Origin::create(['name' => 'MA']);
        foreach (range(1, 4) as $level) {
            Skill::create(['origin_id' => $dc->id, 'name' => 'ASSEMBLY', 'level' => $level]);
            Skill::create(['origin_id' => $ma->id, 'name' => 'ASSEMBLY', 'level' => $level]);
        }

        $user = $this->user($dc, '654321');
        $html = $this->actingAs($user)
            ->get('/skill/' . $dc->id)
            ->assertOk()
            ->assertSee('id="skillEditDrawer"', false)
            ->assertSee('data-confirm=', false)
            ->getContent();

        $this->assertStringNotContainsString('window.prompt', $html);

        $this->get('/skill/edit/ASSEMBLY/WELDING?origin=' . $dc->id)
            ->assertOk()
            ->assertJsonPath('status', 'success');

        $this->assertSame(4, Skill::where('origin_id', $dc->id)->where('name', 'WELDING')->count());
        $this->assertSame(4, Skill::where('origin_id', $ma->id)->where('name', 'ASSEMBLY')->count());
    }

    private function user(Origin $origin, string $npk): User
    {
        return User::create([
            'name' => 'Manager',
            'npk' => $npk,
            'role' => 'MGR',
            'password' => bcrypt('rahasia'),
            'origin_id' => $origin->id,
        ]);
    }
}
