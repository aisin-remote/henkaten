<?php

namespace Tests\Feature;

use App\Models\Line;
use Tests\TestCase;

class LineMapIsoTest extends TestCase
{
    public function test_isometric_map_renders_dynamic_labels_and_escapes_user_data(): void
    {
        $html = $this->renderMap([
            'line' => new Line(['name' => 'AS600 <script>bad()</script> & BODY']),
            'petaGambar' => '/assets/images/AS1.png',
            'petaIso' => [['fx' => .5, 'fy' => .5, 'pos' => '1', 'nama' => '<img src=x onerror=alert(1)>',
                'npk' => '001234', 'hadir' => true, 'status' => 'henkaten']],
        ]);

        $this->assertStringContainsString('AS600 &lt;script&gt;bad()&lt;/script&gt; &amp; BODY</text>', $html);
        $this->assertStringContainsString('&lt;img src=x onerror=alert(1)&gt;', $html);
        $this->assertStringNotContainsString('<script>bad()', $html);
        $this->assertStringNotContainsString('{{', $html);
        $this->assertStringContainsString('class="iso-denah"', $html);
        $this->assertStringContainsString('data-m="machine" data-on="0"', $html);
        $this->assertStringContainsString('data-m="man" data-on="1"', $html);
        $this->assertStringContainsString('data-st="henkaten" data-hadir="1"', $html);
    }

    public function test_map_renders_without_a_photo_or_scheduled_operators(): void
    {
        $html = $this->renderMap();

        $this->assertStringContainsString('class="iso line-map-iso"', $html);
        $this->assertStringContainsString('DCAA01</text>', $html);
        $this->assertStringNotContainsString('class="iso-denah"', $html);
        $this->assertStringNotContainsString('class="iso-man"', $html);
    }

    private function renderMap(array $data = []): string
    {
        return view('pages.website.partials.line-map-iso', array_replace([
            'line' => new Line(['name' => 'DCAA01']), 'petaGambar' => null, 'petaRasio' => 1.5, 'petaIso' => [],
            'status4m' => ['man' => 'running', 'machine' => 'henkaten', 'method' => 'stop', 'material' => 'off'],
        ], $data))->render();
    }
}
