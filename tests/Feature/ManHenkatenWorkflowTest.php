<?php

namespace Tests\Feature;

use App\Models\Employee;
use App\Models\EmployeeActive;
use App\Models\EmployeeSkill;
use App\Models\Henkaten;
use App\Models\HenkatenManagement;
use App\Models\Line;
use App\Models\MinimumSkill;
use App\Models\Origin;
use App\Models\Position;
use App\Models\Shift;
use App\Models\Skill;
use App\Models\User;
use App\Models\WhatsAppDelivery;
use App\Services\LineStatusService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class ManHenkatenWorkflowTest extends TestCase
{
    use RefreshDatabase;

    private Origin $origin;
    private Line $target;
    private Line $source;
    private Employee $original;
    private Employee $backup;
    private HenkatenManagement $table;
    private User $user;
    private Shift $shift;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2026-12-17 08:00:00', 'Asia/Jakarta'));
        Http::preventStrayRequests();
        config(['services.whatsapp.groups' => []]);
        $this->origin = Origin::create(['name' => 'MA ASSY']);
        $this->target = $this->line('MA001');
        $this->source = $this->line('MA004');
        $this->shift = Shift::create(['name' => 'Shift 1', 'time_start' => '06:00:00', 'time_end' => '14:15:00']);
        $this->original = $this->employee('Bima', '001111', $this->target);
        $this->backup = $this->employee('Nadia', '001112', $this->source);
        $this->table = HenkatenManagement::create(['origin_id' => $this->origin->id, '4M' => 'man', 'table_no' => '1', 'henkaten_item' => 'Backup']);
        $this->user = User::create(['name' => 'JP', 'npk' => '000001', 'role' => 'JP', 'password' => bcrypt('test'), 'origin_id' => $this->origin->id]);
        $this->actingAs($this->user);
    }

    private function line(string $name): Line
    {
        return Line::create(['name' => $name, 'origin_id' => $this->origin->id, 'photo' => 'AS1.png', 'total_emp' => 1,
            'status_man' => 'running', 'status_machine' => 'running', 'status_method' => 'running', 'status_material' => 'running']);
    }

    private function employee(string $name, string $npk, Line $line): Employee
    {
        $employee = Employee::create(['name' => $name, 'npk' => $npk, 'role' => 'Operator', 'status' => 'active', 'photo' => 'x.png', 'origin_id' => $this->origin->id]);
        $position = Position::create(['line_id' => $line->id, 'pos' => '1']);
        EmployeeActive::create(['employee_id' => $employee->id, 'line_id' => $line->id, 'pos_id' => $position->id,
            'shift_id' => $this->shift->id, 'active_from' => '2026-12-14', 'expired_at' => '2026-12-20']);
        return $employee;
    }

    private function submit(array $changes = [])
    {
        return $this->post(route('dashboard.storeHenkaten'), array_replace([
            'origin' => $this->origin->id, 'line' => $this->target->id, 'type' => 'man', 'status' => 'henkaten',
            'period_type' => 'unplanned', 'starts_at' => '2026-12-17T08:00', 'expected_end_at' => '2026-12-17T08:10',
            'category' => ['Productivity Issue'], 'henkatenManagement' => [$this->table->id], 'abnormality' => 'Izin ke toilet',
            'troubleshoot' => 'Briefing pengganti', 'part' => 'Handle', 'beforeTreatment' => 'ng', 'afterTreatment' => 'ok',
            'resultCheck' => 'ok', 'inspection' => 'no need', 'picQuality' => 'QA', 'picSafety' => 'Safety', 'doneBy' => $this->original->id,
            'before' => [$this->original->id], 'after' => [$this->backup->id],
            'source_content' => [$this->source->id => 'Operator dialihkan untuk backup MA001'],
        ], $changes));
    }

    public function test_combined_submission_tracks_both_lines_and_finishes_operations_independently_of_approval(): void
    {
        Queue::fake();
        config(['services.whatsapp.groups.'.$this->origin->id => '120363000000000001@g.us']);
        $this->submit()->assertSessionHasNoErrors()->assertSessionMissing('error');
        $incident = Henkaten::where('line_id', $this->target->id)->sole();
        $source = Henkaten::where('line_id', $this->source->id)->sole();
        $this->assertSame($incident->id, $source->manPeriod->parent_id);
        $this->assertSame('Briefing pengganti', $incident->troubleshoot->troubleshoot);
        $this->assertSame($this->backup->id, $incident->troubleshoot->employee_after_id);
        $this->assertSame("MP Nadia dialihkan untuk backup MA001 ({$incident->case_number}).", $source->troubleshoot->troubleshoot);
        $this->assertSame($incident->troubleshoot->done_by, $source->troubleshoot->done_by);
        $this->assertSame($incident->troubleshoot->result_check, $source->troubleshoot->result_check);
        $this->assertNull($source->troubleshoot->employee_after_id);
        $this->assertSame('Menunggu approval', Henkaten::reportStatusLabel(false, $source->troubleshoot()->exists()));
        $this->assertTrue(Henkaten::whereKey($source->id)->needsActionFor('LDR')->exists());
        $this->assertFalse(Henkaten::whereKey($source->id)->needsActionFor('JP')->exists());
        $delivery = WhatsAppDelivery::where('henkaten_id', $source->id)->where('kind', 'incident')->sole();
        $this->assertStringContainsString($source->troubleshoot->troubleshoot, $delivery->message);
        $this->assertStringContainsString('RESULT CHECK', $delivery->message);
        Http::assertNothingSent();
        $this->assertNotSame($incident->case_number, $source->case_number);
        $this->assertSame('henkaten', $this->target->fresh()->status_man);
        $this->assertSame('henkaten', $this->source->fresh()->status_man);
        $this->get(route('dashboard.line', [$this->target->id, $this->origin->id]))->assertOk()
            ->assertSee('Akhiri backup')->assertSee('Perpanjang')->assertSee('Selesai otomatis');
        $this->get(route('dashboard.line', [$this->source->id, $this->origin->id]))->assertOk()->assertSee('Backup · MA001');
        $this->user->update(['role' => 'LDR']);
        $this->actingAs($this->user)->post(route('dashboard.troubleshootApproval'), ['henkaten_id' => $incident->id])->assertSessionMissing('error');
        $this->assertSame('1', $incident->fresh()->is_done);
        $this->assertSame('henkaten', $this->target->fresh()->status_man);

        $this->travel(9)->minutes();
        app(LineStatusService::class)->syncShift();
        $this->assertSame('henkaten', $this->target->fresh()->status_man);
        $this->travel(2)->minutes();
        app(LineStatusService::class)->syncShift();
        $this->assertSame('running', $this->target->fresh()->status_man);
        $this->assertSame('running', $this->source->fresh()->status_man);
        $this->assertSame('08:10', $incident->fresh()->manPeriod->ended_at->format('H:i'));
        $this->assertSame('08:10', $source->fresh()->manPeriod->ended_at->format('H:i'));
        $this->assertSame('0', $source->fresh()->is_done);
        $this->get(route('dashboard.line', [$this->source->id, $this->origin->id]))->assertOk()->assertDontSee('Backup · MA001');
        $this->post(route('dashboard.man.extend', $incident->id), ['expected_end_at' => '2026-12-17T09:00'])->assertSessionHas('error');
    }

    public function test_man_requires_operator_planning_on_target_line_even_without_replacement(): void
    {
        $this->get(route('dashboard.line', [$this->target->id, $this->origin->id]))
            ->assertOk()->assertSee('id="manModalSubmit"', false);
        EmployeeActive::where('line_id', $this->target->id)->delete();
        $this->get(route('dashboard.line', [$this->target->id, $this->origin->id]))
            ->assertOk()->assertSeeText('Isi planning MP terlebih dahulu')
            ->assertSeeText('Belum ada operator terjadwal di MA001')
            ->assertSee(route('employeePlanning.index', $this->origin->id))
            ->assertDontSee('id="manModalSubmit"', false)
            ->assertDontSee('id="man-start"', false)
            ->assertSee('id="machineModalSubmit"', false);
        $this->submit(['before' => [], 'after' => []])
            ->assertSessionHas('error', 'Belum ada planning operator di line dan shift ini. Buat planning MP terlebih dahulu.');
        $this->assertDatabaseCount('henkatens', 0);
        $this->assertSame('running', $this->target->fresh()->status_man);
    }

    public function test_man_checks_shift_and_date_at_period_start_even_if_planned_now(): void
    {
        Shift::create(['name' => 'Shift 2', 'time_start' => '14:15:00', 'time_end' => '22:15:00']);
        foreach (['2026-12-17T15', '2026-12-21T08'] as $hour) {
            $this->submit(['period_type' => 'planned', 'before' => [], 'after' => [],
                'starts_at' => $hour.':00', 'expected_end_at' => $hour.':30'])
                ->assertSessionHas('error', 'Belum ada planning operator di line dan shift ini. Buat planning MP terlebih dahulu.');
        }
        $this->assertDatabaseCount('henkatens', 0);
    }

    public function test_validation_prevents_partial_cases_and_replacement_is_optional(): void
    {
        $this->submit(['source_content' => []])->assertSessionHas('error');
        $this->assertDatabaseCount('henkatens', 0);
        $this->submit(['troubleshoot' => ''])->assertSessionHasErrors('troubleshoot');
        $this->submit(['after' => [], 'expected_end_at' => '2026-12-17T07:59'])->assertSessionHasErrors('expected_end_at');
        $this->assertDatabaseCount('henkatens', 0);
        $this->submit(['after' => [], 'source_content' => [], 'expected_end_at' => '2026-12-18T08:00'])
            ->assertSessionHasNoErrors()->assertSessionMissing('error');
        $incident = Henkaten::sole();
        $this->assertNotNull($incident->troubleshoot);
        $this->assertNull($incident->troubleshoot->employee_after_id);
        $this->assertSame('2026-12-18', $incident->end_date);
        $this->user->update(['role' => 'LDR']);
        $this->actingAs($this->user)->post(route('dashboard.troubleshootApproval'), ['henkaten_id' => $incident->id])->assertSessionMissing('error');
        $this->assertSame('running', $this->target->fresh()->status_man);
        $this->assertNotNull($incident->fresh()->manPeriod->ended_at);
    }

    public function test_planned_period_activates_on_schedule_and_source_can_be_approved_directly(): void
    {
        $this->submit(['period_type' => 'planned', 'starts_at' => '2026-12-17T09:00', 'expected_end_at' => '2026-12-17T10:00'])
            ->assertSessionHasNoErrors()->assertSessionMissing('error');
        $main = Henkaten::where('line_id', $this->target->id)->sole();
        $source = Henkaten::where('line_id', $this->source->id)->sole();
        $this->assertSame('running', $this->target->fresh()->status_man);
        $this->assertSame('running', $this->source->fresh()->status_man);
        $this->travel(60)->minutes();
        app(LineStatusService::class)->syncShift();
        $this->assertSame('henkaten', $this->target->fresh()->status_man);
        $this->assertSame('henkaten', $this->source->fresh()->status_man);
        $this->post(route('dashboard.man.end', $source->id))->assertStatus(422);
        $this->user->update(['role' => 'LDR']);
        $this->actingAs($this->user)->post(route('dashboard.troubleshootApproval'), ['henkaten_id' => $source->id])
            ->assertSessionHasNoErrors()->assertSessionMissing('error');
        $this->assertSame('1', $source->fresh()->is_done);
        $this->assertSame('0', $main->fresh()->is_done);
        $this->assertSame('henkaten', $this->source->fresh()->status_man);
        $this->post(route('dashboard.man.end', $main->id))->assertSessionHas('success');
        $this->assertSame('running', $this->source->fresh()->status_man);
        $this->assertSame('0', $main->fresh()->is_done);
    }

    public function test_extension_updates_both_lines_and_early_end_preserves_other_open_cases(): void
    {
        $this->submit()->assertSessionHasNoErrors()->assertSessionMissing('error');
        $main = Henkaten::where('line_id', $this->target->id)->sole();
        $source = Henkaten::where('line_id', $this->source->id)->sole();
        $this->post(route('dashboard.man.extend', $source->id), ['expected_end_at' => '2026-12-17T09:00'])->assertStatus(422);
        $this->post(route('dashboard.man.extend', $main->id), ['expected_end_at' => '2026-12-17T08:05'])->assertSessionHas('error');
        $this->post(route('dashboard.man.extend', $main->id), ['expected_end_at' => '2026-12-17T09:00'])->assertSessionHas('success');
        $this->assertSame('09:00', $main->fresh()->manPeriod->expected_end_at->format('H:i'));
        $this->assertSame('09:00', $source->fresh()->manPeriod->expected_end_at->format('H:i'));
        $this->travel(15)->minutes();
        app(LineStatusService::class)->syncShift();
        $this->assertSame('henkaten', $this->target->fresh()->status_man);
        $this->assertSame('henkaten', $this->source->fresh()->status_man);
        $this->submit(['after' => [], 'source_content' => [], 'status' => 'stop', 'expected_end_at' => '2026-12-17T10:00'])
            ->assertSessionMissing('error')->assertSessionHasNoErrors();
        $this->post(route('dashboard.man.end', $main->id))->assertSessionHas('success');
        $this->assertSame('08:15', $main->fresh()->manPeriod->ended_at->format('H:i'));
        $this->assertSame('08:15', $source->fresh()->manPeriod->ended_at->format('H:i'));
        $this->assertSame('stop', $this->target->fresh()->status_man);
        $this->assertSame('running', $this->source->fresh()->status_man);
    }

    public function test_non_overlapping_backup_can_be_scheduled_but_extension_cannot_cross_it(): void
    {
        $this->submit()->assertSessionHasNoErrors()->assertSessionMissing('error');
        $first = Henkaten::where('line_id', $this->target->id)->sole();
        $this->submit(['period_type' => 'planned', 'starts_at' => '2026-12-17T08:20', 'expected_end_at' => '2026-12-17T08:30'])
            ->assertSessionHasNoErrors()->assertSessionMissing('error');
        $this->post(route('dashboard.man.extend', $first->id), ['expected_end_at' => '2026-12-17T08:25'])
            ->assertSessionHas('error');
        $this->assertSame('08:10', $first->fresh()->manPeriod->expected_end_at->format('H:i'));
        $this->travel(10)->minutes();
        app(LineStatusService::class)->syncShift();
        $this->assertSame('running', $this->target->fresh()->status_man);
        $this->travel(10)->minutes();
        app(LineStatusService::class)->syncShift();
        $this->assertSame('henkaten', $this->target->fresh()->status_man);
        $this->assertSame('henkaten', $this->source->fresh()->status_man);
    }

    public function test_man_recommends_all_required_skills_without_removing_other_candidates(): void
    {
        $assembly = Skill::create(['origin_id' => $this->origin->id, 'name' => 'Assembly', 'level' => 2]);
        $advanced = Skill::create(['origin_id' => $this->origin->id, 'name' => 'Assembly', 'level' => 3]);
        $inspection = Skill::create(['origin_id' => $this->origin->id, 'name' => 'Inspection', 'level' => 2]);
        foreach ([$assembly, $inspection] as $skill) {
            MinimumSkill::create(['line_id' => $this->target->id, 'pos' => '1', 'skill_id' => $skill->id]);
        }
        foreach ([$advanced, $inspection] as $skill) {
            EmployeeSkill::create(['employee_id' => $this->backup->id, 'skill_id' => $skill->id]);
        }
        $other = Employee::create(['name' => 'Raka', 'npk' => '001113', 'role' => 'Operator', 'status' => 'active', 'origin_id' => $this->origin->id, 'photo' => 'x.png']);
        EmployeeSkill::create(['employee_id' => $other->id, 'skill_id' => $advanced->id]);
        $pages = [
            $this->get(route('dashboard.line', [$this->target->id, $this->origin->id]))->assertOk(),
            $this->get(route('line.man.assignments', [$this->target->id, 'starts_at' => '2026-12-17T09:00']))->assertOk(),
        ];
        foreach ($pages as $page) {
            $html = $page->getContent();
            preg_match('/<optgroup label="Memenuhi minimum skill">(.*?)<\/optgroup>/s', $html, $group);
            $this->assertStringContainsString('value="'.$this->backup->id.'"', $group[1] ?? '');
            $this->assertStringNotContainsString('value="'.$other->id.'"', $group[1] ?? '');
            $page->assertSee('value="'.$other->id.'"', false)->assertSeeText('1 kandidat memenuhi seluruh minimum skill.');
        }
        $this->submit(['after' => [$other->id], 'source_content' => []])->assertSessionMissing('error')->assertSessionHasNoErrors();
        $this->assertSame($other->id, Henkaten::sole()->troubleshoot->employee_after_id);
    }
}
