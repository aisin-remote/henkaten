<?php

namespace Tests\Feature;

use App\Models\Line;
use App\Models\MinimumSkill;
use App\Models\Origin;
use App\Models\Position;
use App\Models\Skill;
use App\Models\User;
use DOMDocument;
use DOMXPath;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MinimumSkillDisplayTest extends TestCase
{
    use RefreshDatabase;

    public function test_each_requirement_displays_its_actual_skill_name_and_level(): void
    {
        $dc = Origin::create(['name' => 'DC']);
        $ma = Origin::create(['name' => 'MA ASSY']);
        foreach (range(0, 4) as $level) {
            $line = $this->line($ma, 'MA00'.($level + 1));
            Position::create(['line_id' => $line->id, 'pos' => '1']);
            $skill = Skill::create(['name' => 'ASSEMBLY & CHECK', 'level' => (string) $level, 'origin_id' => $ma->id]);
            MinimumSkill::create(['line_id' => $line->id, 'pos' => '1', 'skill_id' => $skill->id]);
        }
        $other = Skill::create(['name' => 'FOREIGN SKILL', 'level' => '4', 'origin_id' => $dc->id]);
        MinimumSkill::create(['line_id' => $this->line($dc, 'DCAA01')->id, 'pos' => '1', 'skill_id' => $other->id]);
        $this->actingAs($this->user([$dc->id, $ma->id]));

        $response = $this->get(route('skill.minimum.index', $ma->id))->assertOk()->assertDontSeeText('FOREIGN SKILL');
        $xpath = $this->document($response->getContent());
        $rows = $xpath->query('//section[@data-minimum-line]//li[@data-minimum-skill]');
        $this->assertSame(5, $rows->length);
        foreach (range(0, 4) as $level) {
            $row = '//section[@data-minimum-line="MA00'.($level + 1).'"]/details[@open]/ul/li[@data-minimum-pos="1"]/details[@open]/ul/li';
            $this->assertSame('ASSEMBLY & CHECK', trim($xpath->evaluate('string('.$row.'/strong)')));
            $this->assertSame('Level '.$level, trim($xpath->evaluate('string('.$row.'/span)')));
        }
        $this->assertSame(1, $xpath->query('//select[@name="skill[]"]/option[@value="ASSEMBLY & CHECK"]')->length);
        $this->assertSame('1', trim($xpath->evaluate('string(//div[@class="kpi"][div[@class="k"]="Skill dipakai"]/div[contains(@class,"v")])')));
        $this->assertTrue($response->viewData('minimumSkills')->every(fn ($minimum) => $minimum->relationLoaded('skill')));
    }

    public function test_line_shows_all_master_positions_once_and_groups_multiple_requirements_per_position(): void
    {
        $origin = Origin::create(['name' => 'DC']);
        $line = $this->line($origin, 'DC2');
        $lineWithoutRequirements = $this->line($origin, 'DC10');
        foreach (['10', '2', '1'] as $position) {
            Position::create(['line_id' => $line->id, 'pos' => $position]);
        }
        Position::create(['line_id' => $lineWithoutRequirements->id, 'pos' => '1']);
        $assembly = Skill::create(['name' => 'ASSEMBLY', 'level' => '2', 'origin_id' => $origin->id]);
        $inspection = Skill::create(['name' => 'INSPECTION', 'level' => '3', 'origin_id' => $origin->id]);
        $requirement = MinimumSkill::create(['line_id' => $line->id, 'pos' => '2', 'skill_id' => $assembly->id]);
        MinimumSkill::create(['line_id' => $line->id, 'pos' => '2', 'skill_id' => $inspection->id]);
        MinimumSkill::create(['line_id' => $line->id, 'pos' => 'lastman', 'skill_id' => $inspection->id]);

        $response = $this->actingAs($this->user([$origin->id]))->get(route('skill.minimum.index', $origin->id))->assertOk();
        $xpath = $this->document($response->getContent());
        $lineSelector = '//div[@id="minimumSkillGroups"]/section[@data-minimum-line="DC2"]/details[@open]';
        $this->assertSame('3 pos', $xpath->evaluate('normalize-space('.$lineSelector.'/summary/h2/span[2])'));
        $positions = $xpath->query($lineSelector.'/ul/li[@data-minimum-pos]/@data-minimum-pos');
        $this->assertSame(['1', '2', '10', 'lastman'], array_map(fn ($pos) => $pos->nodeValue, iterator_to_array($positions)));
        $this->assertSame(2, $xpath->query($lineSelector.'/ul/li[@data-minimum-pos="2"]/details/ul/li')->length);
        $this->assertSame('Belum ada syarat skill.', $xpath->evaluate('normalize-space('.$lineSelector.'/ul/li[@data-minimum-pos="1"]/details/p)'));
        $this->assertSame('Di luar Master Line', $xpath->evaluate('normalize-space('.$lineSelector.'/ul/li[@data-minimum-pos="lastman"]//small)'));
        $this->assertSame(1, $xpath->query('//section[@data-minimum-line="DC10"]/details/ul/li[@data-minimum-pos="1"]')->length);
        $response->assertSee(route('minimumSkill.edit', $requirement->id))->assertSee(route('minimumSkill.destroy', $requirement->id));
    }

    public function test_empty_minimum_skill_list_still_renders_the_add_form(): void
    {
        $origin = Origin::create(['name' => 'DC']);
        $this->actingAs($this->user([$origin->id]));
        $this->get(route('skill.minimum.index', $origin->id))->assertOk()
            ->assertSeeText('Belum ada syarat skill minimum.')->assertSeeText('Tambah syarat');
    }

    public function test_trial_displays_the_same_skill_with_different_required_levels(): void
    {
        $trial = $this->user([]);
        $trial->update(['is_trial' => true]);
        $this->actingAs($trial);
        $state = json_decode(file_get_contents(base_path('tests/Fixtures/trial-state.json')), true);
        $state['skills'][] = array_replace($state['skills'][0], ['id' => 'skill-higher', 'level' => 3]);
        $state['minimumSkills'][] = array_replace($state['minimumSkills'][0], [
            'id' => 'minimum-2', 'posId' => 'pos-1-2', 'skillId' => 'skill-higher',
        ]);

        $response = $this->postJson(route('trial.render'), ['page' => 'minimumSkills', 'state' => $state])->assertOk();
        $xpath = $this->document($response->json('html'));
        foreach ([1 => '2', 2 => '3'] as $pos => $level) {
            $row = '//section[@data-minimum-line="LINE A01"]/details/ul/li[@data-minimum-pos="'.$pos.'"]/details/ul/li';
            $this->assertSame('Pemeriksaan visual', trim($xpath->evaluate('string('.$row.'/strong)')));
            $this->assertSame('Level '.$level, trim($xpath->evaluate('string('.$row.'/span)')));
        }
        $this->assertDatabaseCount('minimum_skills', 0);
    }

    private function line(Origin $origin, string $name): Line
    {
        return Line::create(['name' => $name, 'origin_id' => $origin->id, 'photo' => 'AS1.png',
            'status_man' => 'running', 'status_machine' => 'running', 'status_method' => 'running', 'status_material' => 'running']);
    }

    private function user(array $origins): User
    {
        return User::create(['name' => 'Manager', 'npk' => '123456', 'role' => 'MGR',
            'password' => bcrypt('test'), 'origin_id' => json_encode($origins)]);
    }

    private function document(string $html): DOMXPath
    {
        $document = new DOMDocument;
        $previous = libxml_use_internal_errors(true);
        try {
            $document->loadHTML('<?xml encoding="UTF-8">'.$html);
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }

        return new DOMXPath($document);
    }
}
