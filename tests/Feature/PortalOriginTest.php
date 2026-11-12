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
        $manager = $this->userWithOrigins([$dc->id, $electric->id]);
        $manager->update(['role' => 'MGR']);
        $this->actingAs($manager);

        $this->get('/portal')
            ->assertOk()
            ->assertViewHas('origins', fn ($origins) => $origins->count() === 2)
            ->assertDontSeeText('Tambah origin');

        $this->post(route('origins.store'), ['name' => 'ASSEMBLY BARU'])->assertForbidden();
        $this->assertDatabaseMissing('origins', ['name' => 'ASSEMBLY BARU']);
    }

    public function test_admin_can_add_an_origin_and_keep_all_existing_access(): void
    {
        $originIds = collect(['DC', 'MA ASSY', 'ELECTRIC', 'BODY', 'INJECTION', 'PPIC'])
            ->map(fn ($name) => Origin::create(['name' => $name])->id)->all();
        $admin = $this->userWithOrigins($originIds, User::SYSTEM_ADMIN_NPK);
        $this->actingAs($admin)->get(route('portal'))->assertOk()->assertSeeText('Tambah origin');

        $this->from(route('portal'))->post(route('origins.store'), ['name' => '  Assembly Baru  '])
            ->assertRedirect(route('portal'))->assertSessionHasNoErrors();

        $created = Origin::where('name', 'ASSEMBLY BARU')->sole();
        $this->assertSame([...$originIds, $created->id], $admin->refresh()->daftarOrigin());
        $this->get(route('portal'))->assertOk()->assertSeeText('ASSEMBLY BARU')
            ->assertSee(route('dashboard.index', ['originId' => $created->id]));
        $this->get(route('dashboard.index', ['originId' => $created->id]))->assertOk()
            ->assertViewHas('origin', fn ($origin) => $origin->is($created));

        $ordinaryUser = $this->userWithOrigins(array_slice($originIds, 0, 2));
        $this->actingAs($ordinaryUser)->get(route('portal'))->assertOk()->assertDontSeeText('ASSEMBLY BARU');
    }

    public function test_admin_with_one_origin_can_open_portal_and_duplicate_names_are_rejected(): void
    {
        $origin = Origin::create(['name' => 'DC']);
        $admin = $this->userWithOrigins([$origin->id], User::SYSTEM_ADMIN_NPK);
        $this->actingAs($admin)->get(route('portal'))->assertOk()->assertSeeText('Tambah origin');
        $this->get(route('dashboard.index', ['originId' => $origin->id]))
            ->assertOk()->assertSee('href="'.route('portal').'"', false);

        $this->from(route('portal'))->post(route('origins.store'), ['name' => ' dc '])
            ->assertRedirect(route('portal'))->assertSessionHasErrorsIn('originCreation', 'name');
        $this->get(route('portal'))->assertOk()->assertSeeText('Nama origin sudah terdaftar.');
        $this->assertDatabaseCount('origins', 1);
        $this->assertSame([$origin->id], $admin->refresh()->daftarOrigin());
    }

    public function test_reserved_admin_npk_cannot_be_claimed_through_public_registration(): void
    {
        $origin = Origin::create(['name' => 'DC']);
        $this->from(route('register.index'))->post(route('register.store'), [
            'name' => 'Pendaftar', 'npk' => User::SYSTEM_ADMIN_NPK, 'role' => 'MGR',
            'origin_id' => [$origin->id], 'password' => 'password123', 'password_confirmation' => 'password123',
        ])->assertSessionHasErrors('npk');

        $this->assertDatabaseMissing('users', ['npk' => User::SYSTEM_ADMIN_NPK]);
    }

    private function userWithOrigins(array $originIds, ?string $npk = null): User
    {
        return User::create([
            'name' => 'Petugas',
            'npk' => $npk ?? substr(uniqid(), -6),
            'role' => 'SPV',
            'password' => bcrypt('rahasia'),
            'origin_id' => json_encode($originIds),
        ]);
    }
}
