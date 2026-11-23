<?php

namespace Tests\Feature;

use App\Models\Origin;
use App\Models\SystemSetting;
use App\Models\User;
use App\Services\WhatsAppGroups;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class WhatsAppGroupsTest extends TestCase
{
    use RefreshDatabase;

    private function admin(Origin $origin): User
    {
        return User::create(['npk' => User::SYSTEM_ADMIN_NPK, 'name' => 'Admin', 'role' => 'MGR',
            'password' => bcrypt('test'), 'origin_id' => $origin->id]);
    }

    public function test_admin_can_configure_any_origin_and_existing_server_groups_remain_available(): void
    {
        $dc = Origin::create(['name' => 'DC']);
        $ma = Origin::create(['name' => 'MA']);
        config(['services.whatsapp.groups' => [$dc->id => '120363000000000001@g.us']]);
        $this->assertSame('120363000000000001@g.us', WhatsAppGroups::forOrigin($dc->id));
        $this->actingAs($this->admin($dc))->get(route('origins.index'))->assertOk()
            ->assertSee('data-wa-group="120363000000000001@g.us"', false);

        $this->put(route('origins.whatsapp', $ma), ['whatsapp_group_id' => ' 120363000000000002 '])
            ->assertRedirect(route('origins.index'))->assertSessionHasNoErrors();
        $this->assertDatabaseHas('system_settings', ['origin_id' => $ma->id,
            'key' => SystemSetting::WHATSAPP_GROUP_ID, 'value' => '120363000000000002@g.us']);
        $this->assertSame([$dc->id => '120363000000000001@g.us', $ma->id => '120363000000000002@g.us'], WhatsAppGroups::all());
    }

    public function test_empty_group_disables_the_server_default_without_affecting_other_settings(): void
    {
        $origin = Origin::create(['name' => 'DC']);
        config(['services.whatsapp.groups' => [$origin->id => '120363000000000001@g.us']]);
        SystemSetting::create(['origin_id' => $origin->id, 'key' => SystemSetting::SHOW_UNSCANNED_EMPLOYEES_ON_MAP, 'value' => '1']);
        $this->actingAs($this->admin($origin))->put(route('origins.whatsapp', $origin), ['whatsapp_group_id' => ''])
            ->assertRedirect(route('origins.index'))->assertSessionHasNoErrors();
        $this->assertNull(WhatsAppGroups::forOrigin($origin->id));
        $this->assertTrue(SystemSetting::boolean($origin->id, SystemSetting::SHOW_UNSCANNED_EMPLOYEES_ON_MAP));
    }

    public function test_inactive_origin_keeps_its_group_but_does_not_receive_notifications(): void
    {
        $origin = Origin::create(['name' => 'DC', 'is_active' => false]);
        $this->actingAs($this->admin($origin))->put(route('origins.whatsapp', $origin), ['whatsapp_group_id' => '1203630000-1234567890@g.us'])
            ->assertRedirect(route('origins.index'))->assertSessionHasNoErrors();
        $this->assertSame([], WhatsAppGroups::all());
        $this->assertSame('1203630000-1234567890@g.us', WhatsAppGroups::all(includeInactive: true)[$origin->id]);
        $this->get(route('origins.index'))->assertOk()->assertSee('data-wa-group="1203630000-1234567890@g.us"', false);
        $origin->update(['is_active' => true]);
        $this->assertSame('1203630000-1234567890@g.us', WhatsAppGroups::forOrigin($origin->id));
    }

    public function test_ordinary_and_trial_accounts_cannot_change_production_groups(): void
    {
        $origin = Origin::create(['name' => 'DC']);
        $user = User::create(['npk' => '123456', 'name' => 'Manager', 'role' => 'MGR', 'password' => bcrypt('test'), 'origin_id' => $origin->id]);
        $this->actingAs($user)->put(route('origins.whatsapp', $origin), ['whatsapp_group_id' => '120363000000000002'])->assertForbidden();
        $user->update(['npk' => User::SYSTEM_ADMIN_NPK, 'is_trial' => true]);
        $this->actingAs($user)->putJson(route('origins.whatsapp', $origin), ['whatsapp_group_id' => '120363000000000002'])->assertForbidden();
        $this->assertDatabaseCount('system_settings', 0);
    }

    public function test_invalid_group_is_rejected_and_its_modal_can_be_reopened(): void
    {
        $origin = Origin::create(['name' => 'DC']);
        $this->actingAs($this->admin($origin));
        foreach (['https://example.test', '120363@c.us', ['invalid'], str_repeat('1', 101)] as $group) {
            $this->from(route('origins.index'))->put(route('origins.whatsapp', $origin), ['whatsapp_group_id' => $group])
                ->assertRedirect(route('origins.index'))->assertSessionHasErrorsIn('originWhatsApp', 'whatsapp_group_id');
            $this->get(route('origins.index'))->assertOk();
        }
        $this->assertDatabaseCount('system_settings', 0);
    }
}
