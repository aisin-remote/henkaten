<?php

namespace Tests\Feature;

use App\Exports\HenkatenExport;
use App\Models\Approval;
use App\Models\Henkaten;
use App\Models\HenkatenManagement;
use App\Models\Line;
use App\Models\Origin;
use App\Models\Shift;
use App\Models\User;
use App\Services\WhatsAppMessage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class HenkatenMultipleSelectionsTest extends TestCase
{
    use RefreshDatabase;

    private Origin $origin;

    private Line $line;

    private array $tables;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(now()->setDate(2026, 11, 23)->setTime(8, 0));
        Http::preventStrayRequests();
        config(['services.whatsapp.groups' => []]);
        $this->origin = Origin::create(['name' => 'DC']);
        $this->line = Line::create([
            'name' => 'DCAA01', 'origin_id' => $this->origin->id, 'photo' => 'AS1.png', 'total_emp' => 2,
            'status_man' => 'running', 'status_machine' => 'running', 'status_method' => 'running', 'status_material' => 'running',
        ]);
        $this->tables = [];
        foreach (['Cek sensor', 'Ganti tool'] as $i => $item) {
            $this->tables[] = HenkatenManagement::create([
                'origin_id' => $this->origin->id, '4M' => 'machine', 'table_no' => 'HK-0'.($i + 1), 'henkaten_item' => $item,
            ]);
        }
        Shift::create(['name' => 'Shift 1', 'time_start' => '06:00:00', 'time_end' => '14:15:00']);
        $this->actingAs(User::create([
            'name' => 'Leader', 'npk' => '123456', 'role' => 'LDR',
            'password' => bcrypt('test'), 'origin_id' => $this->origin->id,
        ]));
        Approval::creating(function (Approval $approval) {
            $approval->status ??= 'Leader';
        });
    }

    private function submit(array $changes = [])
    {
        return $this->post(route('dashboard.storeHenkaten'), array_replace([
            'origin' => $this->origin->id, 'line' => $this->line->id, 'type' => 'machine', 'status' => 'henkaten',
            'category' => ['Cost Issue', 'Quality Issue'],
            'henkatenManagement' => array_map(fn ($table) => $table->id, $this->tables),
            'abnormality' => 'Sensor error', 'unplanned' => '11/23/2026 - 11/23/2026',
        ], $changes));
    }

    public function test_multiple_choices_are_saved_as_one_incident_and_read_in_history_export_and_whatsapp(): void
    {
        $this->submit()->assertSessionHasNoErrors();
        $this->assertNull(session('error'), (string) session('error'));
        $this->assertNotNull(session('success'));
        $incident = Henkaten::sole();
        $this->assertSame(['Cost Issue', 'Quality Issue'], $incident->categories);
        $this->assertSame('Cost Issue, Quality Issue', $incident->category);
        $this->assertSame('HK-01, HK-02', $incident->table_numbers);
        $this->assertSame($this->tables[0]->id, $incident->henkaten_management_id);
        $this->assertSame(array_map(fn ($table) => $table->id, $this->tables), array_column($incident->henkaten_tables, 'id'));
        $this->assertDatabaseCount('approvals', 1);
        $this->assertSame('henkaten', $this->line->fresh()->status_machine);

        $this->get(route('history', ['originId' => $this->origin->id, 'q' => 'Quality Issue']))
            ->assertOk()->assertSeeText('Cost Issue, Quality Issue')->assertSee('HK-01, HK-02');
        $this->get(route('dashboard.line', ['lineId' => $this->line->id, 'originId' => $this->origin->id]))
            ->assertOk()->assertSee('Cek sensor · Table no. HK-01')->assertSee('Ganti tool · Table no. HK-02');
        $export = new HenkatenExport($this->origin->id);
        $row = $export->map($export->collection()->sole());
        $this->assertSame('Cost Issue, Quality Issue', $row[4]);
        $this->assertSame('HK-01, HK-02', $row[5]);
        $message = WhatsAppMessage::incident($incident, 'Leader');
        $this->assertStringContainsString('Category      : Cost Issue, Quality Issue', $message);
        $this->assertStringContainsString('TABLE NO      : HK-01, HK-02', $message);
        Http::assertNothingSent();
    }

    public function test_single_value_requests_and_legacy_records_remain_readable(): void
    {
        $this->submit(['category' => 'Other', 'henkatenManagement' => $this->tables[0]->id])
            ->assertSessionHasNoErrors()->assertSessionMissing('error');
        $this->assertSame(['Other'], Henkaten::sole()->categoryNames());

        $legacy = Henkaten::create([
            'line_id' => $this->line->id, '4M' => 'machine', 'status' => 'henkaten', 'category' => 'Safety Issue',
            'henkaten_management_id' => $this->tables[1]->id, 'date' => now(), 'is_done' => '0',
        ]);
        $this->assertSame(['Safety Issue'], $legacy->categoryNames());
        $this->assertSame('Safety Issue', $legacy->category);
        $this->assertSame('HK-02', $legacy->table_numbers);
    }

    public function test_quality_can_be_the_first_category_without_changing_the_legacy_enum(): void
    {
        $this->submit(['category' => ['Quality Issue', 'Cost Issue']])
            ->assertSessionHasNoErrors()->assertSessionMissing('error');
        $incident = Henkaten::sole();
        $this->assertNull($incident->getRawOriginal('category'));
        $this->assertSame('Quality Issue, Cost Issue', $incident->category);
    }

    public function test_form_exposes_both_multiple_selects(): void
    {
        $html = $this->get(route('dashboard.line', ['lineId' => $this->line->id, 'originId' => $this->origin->id]))
            ->assertOk()->getContent();
        foreach (['category', 'henkatenManagement'] as $name) {
            $this->assertMatchesRegularExpression('/<select\b[^>]*name="'.$name.'\[\]"[^>]*\bmultiple\b/s', $html);
        }
        $this->assertStringContainsString('HK-02 · Ganti tool', $html);
    }

    /** @dataProvider invalidSelections */
    public function test_invalid_selections_do_not_save_partial_incidents(string $case, string $error): void
    {
        $other = Origin::create(['name' => 'MA']);
        $foreign = HenkatenManagement::create(['origin_id' => $other->id, '4M' => 'machine', 'henkaten_item' => 'Restricted']);
        $changes = match ($case) {
            'no_category' => ['category' => []],
            'no_table' => ['henkatenManagement' => []],
            'duplicate_category' => ['category' => ['Cost Issue', 'Cost Issue']],
            'duplicate_table' => ['henkatenManagement' => [$this->tables[0]->id, $this->tables[0]->id]],
            'bad_category' => ['category' => ['Invalid category']],
            'foreign_table' => ['henkatenManagement' => [$this->tables[0]->id, $foreign->id]],
            'missing_table' => ['henkatenManagement' => [$this->tables[0]->id, 'unknown']],
        };
        $this->submit($changes)->assertSessionHasErrors($error);
        $this->assertDatabaseCount('henkatens', 0);
        $this->assertDatabaseCount('approvals', 0);
        $this->assertSame('running', $this->line->fresh()->status_machine);
    }

    public static function invalidSelections(): array
    {
        return [['no_category', 'category'], ['no_table', 'henkatenManagement'], ['duplicate_category', 'category.0'],
            ['duplicate_table', 'henkatenManagement.0'], ['bad_category', 'category.0'],
            ['foreign_table', 'henkatenManagement.1'], ['missing_table', 'henkatenManagement.1']];
    }
}
