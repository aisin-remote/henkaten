<?php

namespace Tests\Feature;

use App\Models\Line;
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
            ->assertDontSeeText('Master Origin')
            ->assertDontSeeText('Tambah origin');

        $this->post(route('origins.store'), ['name' => 'ASSEMBLY BARU'])->assertForbidden();
        $this->get(route('origins.index'))->assertForbidden();
        $this->patch(route('origins.status', $dc), ['is_active' => '0'])->assertForbidden();
        $this->assertTrue($dc->refresh()->is_active);
        $this->assertDatabaseMissing('origins', ['name' => 'ASSEMBLY BARU']);
    }

    public function test_admin_can_add_an_origin_and_keep_all_existing_access(): void
    {
        $originIds = collect(['DC', 'MA ASSY', 'ELECTRIC', 'BODY', 'INJECTION', 'PPIC'])
            ->map(fn ($name) => Origin::create(['name' => $name])->id)->all();
        $admin = $this->userWithOrigins($originIds, User::SYSTEM_ADMIN_NPK);
        $this->actingAs($admin)->get(route('portal'))->assertOk()
            ->assertSee('href="'.route('origins.index').'"', false)
            ->assertDontSeeText('Tambah origin');
        $this->get(route('origins.index'))->assertOk()->assertSeeText('Master Origin')->assertSeeText('Tambah origin');

        $this->from(route('origins.index'))->post(route('origins.store'), ['name' => '  Assembly Baru  '])
            ->assertRedirect(route('origins.index'))->assertSessionHasNoErrors();

        $created = Origin::where('name', 'ASSEMBLY BARU')->sole();
        $this->assertSame([...$originIds, $created->id], $admin->refresh()->daftarOrigin());
        $this->get(route('portal'))->assertOk()->assertSeeText('ASSEMBLY BARU')
            ->assertSee(route('dashboard.index', ['originId' => $created->id]));
        $this->get(route('dashboard.index', ['originId' => $created->id]))->assertOk()
            ->assertViewHas('origin', fn ($origin) => $origin->is($created));

        $ordinaryUser = $this->userWithOrigins(array_slice($originIds, 0, 2));
        $this->actingAs($ordinaryUser)->get(route('portal'))->assertOk()->assertDontSeeText('ASSEMBLY BARU');
    }

    public function test_admin_with_one_origin_can_open_master_and_duplicate_names_are_rejected(): void
    {
        $origin = Origin::create(['name' => 'DC']);
        $admin = $this->userWithOrigins([$origin->id], User::SYSTEM_ADMIN_NPK);
        $this->post(route('login.authenticate'), ['npk' => $admin->npk, 'password' => 'rahasia'])
            ->assertRedirect(route('portal'));
        $this->get(route('portal'))->assertOk()
            ->assertSee('href="'.route('origins.index').'"', false)
            ->assertSee(route('dashboard.index', ['originId' => $origin->id]));
        $this->withCookie('origin', $origin->id)->get(route('origins.index'))->assertOk()
            ->assertSeeText('Pilih origin')->assertDontSee('class="topbar-origin', false)
            ->assertDontSee('id="notificationToggle"', false);
        $this->get(route('dashboard.index', ['originId' => $origin->id]))
            ->assertOk()->assertSee('href="/origins"', false);

        $this->from(route('origins.index'))->post(route('origins.store'), ['name' => ' dc '])
            ->assertRedirect(route('origins.index'))->assertSessionHasErrorsIn('originCreation', 'name');
        $this->get(route('origins.index'))->assertOk()->assertSeeText('Nama origin sudah terdaftar.');
        $this->assertDatabaseCount('origins', 1);
        $this->assertSame([$origin->id], $admin->refresh()->daftarOrigin());
    }

    public function test_deactivation_hides_origin_and_keeps_its_lines_and_account_access_for_reactivation(): void
    {
        $dc = Origin::create(['name' => 'DC']);
        $electric = Origin::create(['name' => 'ELECTRIC']);
        $target = Origin::create(['name' => 'PLANT UJI']);
        $line = Line::create([
            'name' => 'LINE UJI', 'origin_id' => $target->id, 'photo' => 'AS1.png', 'total_emp' => 1,
            'status_man' => 'running', 'status_machine' => 'running', 'status_method' => 'running', 'status_material' => 'running',
        ]);
        $assigned = [$dc->id, $electric->id, $target->id];
        $admin = $this->userWithOrigins($assigned, User::SYSTEM_ADMIN_NPK);
        $operator = $this->userWithOrigins([$target->id]);
        $this->actingAs($admin)->withCookie('origin', $target->id)
            ->patch(route('origins.status', $target), ['is_active' => '0'])
            ->assertRedirect(route('origins.index'))->assertCookieExpired('origin');

        $this->assertFalse($target->refresh()->is_active);
        $this->assertSame($assigned, $admin->refresh()->daftarOrigin());
        $this->assertSame([$target->id], $operator->refresh()->daftarOrigin());
        $this->assertDatabaseHas('lines', ['id' => $line->id, 'origin_id' => $target->id]);
        $this->get(route('origins.index'))->assertOk()->assertSeeText('PLANT UJI')->assertSeeText('Aktifkan kembali');
        $this->get(route('portal'))->assertOk()->assertDontSeeText('PLANT UJI');
        $this->get(route('lines.index', ['originId' => $dc->id]))->assertOk()->assertDontSeeText('PLANT UJI');
        $this->get(route('dashboard.index', ['originId' => $target->id]))->assertForbidden();
        $this->get(route('dashboard.line', ['lineId' => $line->id]))->assertForbidden();

        $this->actingAs($operator)->get(route('portal'))->assertOk()->assertSeeText('Tidak ada plant yang bisa kamu akses.');
        $this->actingAs($admin)->patch(route('origins.status', $target), ['is_active' => '1'])
            ->assertRedirect(route('origins.index'));

        $this->assertTrue($target->refresh()->is_active);
        $this->get(route('portal'))->assertOk()->assertSeeText('PLANT UJI');
        $this->actingAs($operator)->get(route('portal'))
            ->assertRedirect(route('dashboard.index', ['originId' => $target->id]));
    }

    public function test_admin_can_reach_master_when_all_assigned_origins_are_inactive(): void
    {
        $origin = Origin::create(['name' => 'DC', 'is_active' => false]);
        $admin = $this->userWithOrigins([$origin->id], User::SYSTEM_ADMIN_NPK);

        $this->actingAs($admin)->get(route('dashboard.index'))->assertRedirect(route('origins.index'));
        $this->get(route('origins.index'))->assertOk()->assertSeeText('Aktifkan kembali');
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

    public function test_inactive_origin_cannot_be_selected_for_new_registrations(): void
    {
        $inactive = Origin::create(['name' => 'PLANT UJI', 'is_active' => false]);
        $active = Origin::create(['name' => 'DC']);
        $this->get(route('register.index'))->assertOk()->assertDontSeeText('PLANT UJI');
        $registration = [
            'name' => 'Pendaftar', 'npk' => '998877', 'role' => 'JP',
            'origin_id' => [$inactive->id], 'password' => 'password123', 'password_confirmation' => 'password123',
        ];
        $this->from(route('register.index'))->post(route('register.store'), $registration)
            ->assertSessionHasErrors('origin_id');
        $this->assertDatabaseMissing('users', ['npk' => '998877']);

        $registration['origin_id'] = [$active->id];
        $this->post(route('register.store'), $registration)->assertRedirect('/login');
        $this->assertDatabaseHas('users', ['npk' => '998877', 'origin_id' => json_encode([$active->id])]);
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
