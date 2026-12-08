<?php

namespace Tests\Feature;

use App\Models\Line;
use App\Models\MinimumSkill;
use App\Models\Origin;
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
            $skill = Skill::create(['name' => 'ASSEMBLY & CHECK', 'level' => (string) $level, 'origin_id' => $ma->id]);
            MinimumSkill::create(['line_id' => $line->id, 'pos' => '1', 'skill_id' => $skill->id]);
        }
        $other = Skill::create(['name' => 'FOREIGN SKILL', 'level' => '4', 'origin_id' => $dc->id]);
        MinimumSkill::create(['line_id' => $this->line($dc, 'DCAA01')->id, 'pos' => '1', 'skill_id' => $other->id]);
        $this->actingAs($this->user([$dc->id, $ma->id]));

        $response = $this->get(route('skill.minimum.index', $ma->id))->assertOk()->assertDontSeeText('FOREIGN SKILL');
        $xpath = $this->document($response->getContent());
        $rows = $xpath->query('//table[@id="tabelMinSkill"]/tbody/tr');
        $this->assertSame(5, $rows->length);
        foreach (range(0, 4) as $level) {
            $row = '//table[@id="tabelMinSkill"]/tbody/tr[td[1][normalize-space()="MA00'.($level + 1).'"]]';
            $this->assertSame('ASSEMBLY & CHECK', trim($xpath->evaluate('string('.$row.'/td[3])')));
            $this->assertSame((string) $level, trim($xpath->evaluate('string('.$row.'/td[4]/div/small)')));
            $this->assertSame('width:'.($level * 25).'%', $xpath->query($row.'/td[4]//div[@class="bar"]/span')->item(0)->getAttribute('style'));
        }
        $this->assertSame(1, $xpath->query('//select[@name="skill[]"]/option[@value="ASSEMBLY & CHECK"]')->length);
        $this->assertSame('1', trim($xpath->evaluate('string(//div[@class="kpi"][div[@class="k"]="Skill dipakai"]/div[contains(@class,"v")])')));
        $this->assertTrue($response->viewData('minimumSkills')->every(fn ($minimum) => $minimum->relationLoaded('skill')));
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
            $row = '//table[@id="tabelMinSkill"]/tbody/tr[td[2][normalize-space()="'.$pos.'"]]';
            $this->assertSame('Pemeriksaan visual', trim($xpath->evaluate('string('.$row.'/td[3])')));
            $this->assertSame($level, trim($xpath->evaluate('string('.$row.'/td[4]/div/small)')));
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
