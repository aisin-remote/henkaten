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

class HistoryMyActionsTest extends TestCase
{
    use RefreshDatabase;

    /** @dataProvider roles */
    public function test_my_actions_follow_role_and_approval_sequence(string $role, array $expected): void
    {
        $origin = Origin::create(['name' => 'DC']);
        $line = $this->line($origin);
        $this->incident($line, 'Needs troubleshoot');
        $needsLeader = $this->incident($line, 'Needs LDR', ['ldr' => '0'], true);
        $this->incident($line, 'No approval row', null, true);
        $needsSupervisor = $this->incident($line, 'Needs SPV', ['ldr' => 'Leader', 'spv' => ''], true);
        $needsManager = $this->incident($line, 'Needs MGR', ['ldr' => 'Leader', 'spv' => 'Supervisor'], true);
        $complete = $this->incident($line, 'Complete', ['ldr' => 'Leader', 'spv' => 'Supervisor', 'mgr' => 'Manager'], true);
        $this->incident($line, 'Legacy complete without troubleshoot')->update(['is_done' => '1']);
        $other = Origin::create(['name' => 'MA']);
        $this->incident($this->line($other), 'Other origin');
        $user = $this->user($origin, $role);

        $response = $this->actingAs($user)->get(route('history', ['originId' => $origin->id, 'status' => 'mine']));
        $response->assertOk()->assertViewHas('myActionTotal', count($expected));
        $actual = $response->viewData('henkatenHistory')->pluck('abnormality')->all();
        $this->assertEqualsCanonicalizing($expected, $actual);
        $response->assertSeeText('Perlu tindakan saya');
        if ($role !== 'JP') $response->assertSeeText('Menunggu Approval '.$role);

        $approvalRows = ['LDR' => $needsLeader, 'SPV' => $needsSupervisor, 'MGR' => $needsManager];
        $approvalLabels = ['LDR' => 'Leader', 'SPV' => 'Supervisor', 'MGR' => 'Manager'];
        $history = $this->get(route('history', $origin->id))->assertOk();
        foreach ($approvalRows as $step => $incident) {
            $header = 'history-approval">Approval <span>'.$approvalLabels[$step].'</span></th>';
            $action = 'data-bs-target="#'.$incident->id.'Approve"';
            if ($step === $role) {
                $history->assertSee($header, false)->assertSee($action, false);
            } else {
                $history->assertDontSee($header, false)->assertDontSee($action, false);
            }
        }
        $history->assertDontSee('data-bs-target="#'.$complete->id.'Approve"', false);
    }

    public static function roles(): array
    {
        return [
            ['JP', ['Needs troubleshoot']],
            ['LDR', ['Needs troubleshoot', 'Needs LDR', 'No approval row']],
            ['SPV', ['Needs SPV']],
            ['MGR', ['Needs MGR']],
        ];
    }

    public function test_my_actions_cannot_be_opened_for_another_origin(): void
    {
        $own = Origin::create(['name' => 'DC']);
        $other = Origin::create(['name' => 'MA']);
        $ownIncident = $this->incident($this->line($own), 'Own task');
        $this->incident($this->line($other), 'Unauthorized task');
        $response = $this->actingAs($this->user($own, 'JP'))
            ->get(route('history', ['originId' => $other->id, 'status' => 'mine']));
        $response->assertOk()->assertViewHas('originId', $own->id);
        $this->assertSame([$ownIncident->id], $response->viewData('henkatenHistory')->pluck('id')->all());
    }

    public function test_history_uses_one_lazy_preview_for_images_and_pdf_documents(): void
    {
        $origin = Origin::create(['name' => 'DC']);
        $incident = $this->incident($this->line($origin), 'With PDF', [], true);
        $incident->update(['photo' => 'report.pdf']);
        $incident->troubleshoot()->update(['photo' => 'after.jpg']);
        $html = $this->actingAs($this->user($origin, 'LDR'))->get(route('history', $origin->id))->assertOk()->getContent();
        $this->assertStringContainsString('data-attachment="report.pdf"', $html);
        $this->assertStringContainsString('data-attachment="after.jpg"', $html);
        $this->assertSame(1, substr_count($html, 'id="attachmentPreview"'));
        $this->assertStringNotContainsString('<img src="'.asset('uploads/ts_henkaten/after.jpg'), $html);
    }

    private function line(Origin $origin): Line
    {
        return Line::create(['origin_id' => $origin->id, 'name' => 'Line', 'photo' => 'AS1.png', 'total_emp' => 1,
            'status_man' => 'running', 'status_machine' => 'running', 'status_method' => 'running', 'status_material' => 'running']);
    }

    private function user(Origin $origin, string $role): User
    {
        return User::create(['name' => 'Test', 'npk' => substr(uniqid(), -6), 'role' => $role,
            'origin_id' => $origin->id, 'password' => bcrypt('test')]);
    }

    private function incident(Line $line, string $name, ?array $approvals = [], bool $handled = false): Henkaten
    {
        $incident = Henkaten::create(['line_id' => $line->id, '4M' => 'machine', 'status' => 'henkaten',
            'date' => now(), 'is_done' => isset($approvals['ldr']) ? '1' : '0', 'abnormality' => $name]);
        if ($approvals !== null) Approval::create(array_merge(['henkaten_id' => $incident->id, 'status' => 'Leader'], $approvals));
        if ($handled) Troubleshoot::create(['henkaten_id' => $incident->id, 'troubleshoot' => 'Perbaikan',
            'result_check' => 'ok', 'inspection_report' => 'no need', 'before_treatment' => 'ng', 'after_treatment' => 'ok']);
        return $incident;
    }
}
