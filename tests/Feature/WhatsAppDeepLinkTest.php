<?php

namespace Tests\Feature;

use App\Models\Approval;
use App\Models\Henkaten;
use App\Models\Line;
use App\Models\Origin;
use App\Models\Troubleshoot;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class WhatsAppDeepLinkTest extends TestCase
{
    use RefreshDatabase;

    private function incident(Origin $origin, string $description = 'Kasus dari WA'): Henkaten
    {
        $line = Line::create(['name' => 'LINE '.substr($origin->id, -4), 'origin_id' => $origin->id,
            'photo' => 'AS1.png', 'total_emp' => 1, 'status_man' => 'running', 'status_machine' => 'running',
            'status_method' => 'running', 'status_material' => 'running']);

        return Henkaten::create(['line_id' => $line->id, '4M' => 'machine', 'status' => 'henkaten',
            'abnormality' => $description, 'date' => now()->subYear(), 'is_done' => '0']);
    }

    private function user(array $origins, string $role = 'LDR'): User
    {
        return User::create(['name' => 'Petugas', 'npk' => '123456', 'role' => $role,
            'password' => bcrypt('test-pass'), 'origin_id' => json_encode($origins)]);
    }

    public function test_guest_returns_to_the_exact_old_case_after_logging_in(): void
    {
        $origin = Origin::create(['name' => 'DC']);
        $incident = $this->incident($origin);
        $user = $this->user([$origin->id]);
        $url = route('henkaten.show', $incident);
        $historyUrl = route('history', ['originId' => $origin->id, 'incident' => $incident->id]);

        $this->get($url)->assertRedirect(route('login.index'))->assertSessionHas('url.intended', $url);
        $this->post(route('login.authenticate'), ['npk' => $user->npk, 'password' => 'test-pass'])->assertRedirect($url);
        $this->get($url)->assertRedirect($historyUrl)->assertCookie('origin', $origin->id);
        $this->get($historyUrl)->assertOk()->assertSeeText('Kasus dari WA')
            ->assertViewHas('linkedIncident', fn ($row) => $row->is($incident))
            ->assertViewHas('henkatenHistory', fn ($rows) => $rows->total() === 1)
            ->assertSee('data-modal-id="'.$incident->id.'Detail"', false)
            ->assertSee('data-bs-target="#historyTroubleshoot-'.$incident->id.'"', false);
    }

    public function test_link_rejects_other_origins_missing_cases_and_inactive_origins(): void
    {
        $dc = Origin::create(['name' => 'DC']);
        $ma = Origin::create(['name' => 'MA']);
        $incident = $this->incident($ma);
        $user = $this->user([$dc->id]);
        $this->actingAs($user)->get(route('henkaten.show', $incident))->assertForbidden();
        $this->get(route('history', ['originId' => $dc->id, 'incident' => $incident->id]))->assertNotFound();
        $this->get('/henkaten/00000000-0000-0000-0000-000000000000')->assertNotFound();
        $user->update(['origin_id' => json_encode([$dc->id, $ma->id])]);
        $ma->update(['is_active' => false]);
        $this->actingAs($user)->get(route('henkaten.show', $incident))->assertForbidden();
    }

    public function test_multi_origin_approval_uses_the_case_origin_and_completed_case_has_no_new_action(): void
    {
        $dc = Origin::create(['name' => 'DC']);
        $ma = Origin::create(['name' => 'MA']);
        $incident = $this->incident($dc);
        Troubleshoot::create(['henkaten_id' => $incident->id, 'troubleshoot' => 'Sudah diperbaiki',
            'result_check' => 'ok', 'inspection_report' => 'no need', 'before_treatment' => 'ng', 'after_treatment' => 'ok']);
        $approval = Approval::create(['henkaten_id' => $incident->id, 'status' => 'Leader']);
        $this->actingAs($this->user([$dc->id, $ma->id]))->withCookie('origin', $ma->id)
            ->get(route('henkaten.show', $incident))->assertCookie('origin', $dc->id);
        $url = route('history', ['originId' => $dc->id, 'incident' => $incident->id]);
        $this->get($url)->assertOk()
            ->assertSee('class="origin-approval" value="'.$dc->id.'"', false)
            ->assertSee('data-bs-target="#'.$incident->id.'Approve">Approve</button>', false);
        $approval->update(['ldr' => 'Leader']);
        $this->get($url)->assertOk()->assertDontSee('data-bs-target="#'.$incident->id.'Approve">Approve</button>', false);
    }
}
