<?php

namespace Tests\Feature;

use App\Models\Origin;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PortalOriginTest extends TestCase
{
    use RefreshDatabase;

    public function test_single_origin_logo_refreshes_current_page_and_portal_redirects_to_dashboard(): void
    {
        $origin = Origin::create(['name' => 'DC']);
        $user = $this->userWithOrigins([$origin->id]);
        $this->actingAs($user);

        $this->get('/portal')->assertRedirect(route('dashboard.index', ['originId' => $origin->id]));

        $dashboardUrl = route('dashboard.index', ['originId' => $origin->id]);
        $this->get($dashboardUrl)->assertOk()->assertSee('href="'.$dashboardUrl.'"', false);
    }

    public function test_multi_origin_user_can_still_open_the_portal(): void
    {
        $dc = Origin::create(['name' => 'DC']);
        $electric = Origin::create(['name' => 'ELECTRIC']);
        $this->actingAs($this->userWithOrigins([$dc->id, $electric->id]));

        $this->get('/portal')
            ->assertOk()
            ->assertViewHas('origins', fn ($origins) => $origins->count() === 2);
    }

    private function userWithOrigins(array $originIds): User
    {
        return User::create([
            'name' => 'Petugas',
            'npk' => substr(uniqid(), -6),
            'role' => 'SPV',
            'password' => bcrypt('rahasia'),
            'origin_id' => json_encode($originIds),
        ]);
    }
}
