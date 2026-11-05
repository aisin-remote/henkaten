<?php

namespace Tests\Feature;

use App\Models\Line;
use App\Services\LineMapLayout;
use Tests\TestCase;

class LineMapIsoTest extends TestCase
{
    public function test_isometric_map_renders_dynamic_labels_and_escapes_user_data(): void
    {
        $html = $this->renderMap([
            'line' => new Line(['name' => 'AS600 <script>bad()</script> & BODY', 'photo' => 'AS600.png']),
            'petaGambar' => '/assets/images/AS1.png',
            'petaIso' => [['fx' => .5, 'fy' => .5, 'pos' => '1', 'nama' => '<img src=x onerror=alert(1)>',
                'npk' => '001234', 'hadir' => true, 'status' => 'henkaten']],
        ]);

        $this->assertStringContainsString('AS600 &lt;script&gt;bad()&lt;/script&gt; &amp; BODY', $html);
        $this->assertStringContainsString('&lt;img src=x onerror=alert(1)&gt;', $html);
        $this->assertStringNotContainsString('<script>bad()', $html);
        $this->assertStringNotContainsString('{{', $html);
        $this->assertStringContainsString('class="iso-denah"', $html);
        $this->assertSame(28, substr_count($html, 'class="iso-equipment"'));
        $this->assertStringContainsString('class="iso-equipment-labels"', $html);
        $this->assertStringContainsString('data-st="henkaten" data-hadir="1"', $html);
    }

    public function test_map_renders_without_a_photo_or_scheduled_operators(): void
    {
        $html = $this->renderMap();

        $this->assertStringContainsString('class="iso line-map-iso"', $html);
        $this->assertStringContainsString('DCAA01 · 0 operator', $html);
        $this->assertStringNotContainsString('class="iso-denah"', $html);
        $this->assertStringNotContainsString('class="iso-man"', $html);
    }

    public function test_different_source_plans_have_their_own_footprints_and_operator_mapping(): void
    {
        $dc = LineMapLayout::forPhoto('DC-line.png');
        $body = LineMapLayout::forPhoto('AS600.png');
        $this->assertNotSame($dc['objects'], $body['objects']);
        $this->assertSame(18, count($dc['objects']));
        foreach (['AS600.png', 'DC-line.png', 'ASAN-line.png'] as $photo) {
            $html = $this->renderMap(['line' => new Line(['name' => $photo, 'photo' => $photo]),
                'petaIso' => [['fx' => .5, 'fy' => .5, 'pos' => '1', 'nama' => 'Operator',
                    'npk' => '', 'hadir' => false, 'status' => 'running']]]);
            $this->assertStringContainsString('transform="translate(0 0)"', $html);
            $this->assertStringContainsString('data-hadir="0"', $html);
        }
    }

    public function test_missing_or_replaced_source_does_not_display_a_different_layout(): void
    {
        $this->assertNull(LineMapLayout::forPhoto('../AS600.png'));
        $this->assertNull(LineMapLayout::forPhoto('unknown.png'));
        $this->assertNull(LineMapLayout::forPhoto(null));
        $html = $this->renderMap(['line' => new Line(['name' => 'New line', 'photo' => 'unknown.png'])]);
        $this->assertStringContainsString('Denah ISO belum tersedia', $html);
        $this->assertStringNotContainsString('iso-equipment', $html);
    }

    private function renderMap(array $data = []): string
    {
        return view('pages.website.partials.line-map-iso', array_replace([
            'line' => new Line(['name' => 'DCAA01', 'photo' => 'AS1.png']), 'petaGambar' => null, 'petaRasio' => 1.5, 'petaIso' => [],
            'status4m' => ['man' => 'running', 'machine' => 'henkaten', 'method' => 'stop', 'material' => 'off'],
        ], $data))->render();
    }
}
