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
        $this->assertSame(28, preg_match_all('/class="iso-equipment(?: iso-model)?"/', $html));
        // tapak dibangun jadi model mesin menurut jenisnya, bukan balok
        $this->assertStringContainsString('data-jenis="chute"', $html);
        $this->assertStringContainsString('data-jenis="mesin"', $html);
        $this->assertStringContainsString('<title>SMJE551</title>', $html);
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
        $this->assertSame(16, count($dc['objects']));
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

    public function test_all_built_floorplans_match_their_sources_and_render_without_invalid_coordinates(): void
    {
        $files = preg_grep('/@\d\.json$/', glob(resource_path('maps/*.json')), PREG_GREP_INVERT);
        $this->assertCount(28, $files);
        foreach ($files as $file) {
            $photo = pathinfo($file, PATHINFO_FILENAME).'.png';
            $this->assertNotNull(LineMapLayout::forPhoto($photo), $photo);
            $html = $this->renderMap(['line' => new Line(['name' => $photo, 'photo' => $photo])]);
            $this->assertStringContainsString('class="iso-equipment', $html, $photo);
            $this->assertStringNotContainsString('NaN', $html, $photo);
            $this->assertStringNotContainsString('INF', $html, $photo);
        }
    }

    public function test_a_replaced_image_with_the_same_filename_rejects_the_stale_geometry(): void
    {
        $original = public_path();
        $temporary = sys_get_temp_dir().'/henkaten-iso-'.bin2hex(random_bytes(6));
        mkdir($temporary.'/assets/images', 0777, true);
        file_put_contents($temporary.'/assets/images/AS600.png', 'different floorplan');
        try {
            $this->app->instance('path.public', $temporary);
            $this->assertNull(LineMapLayout::forPhoto('AS600.png'));
        } finally {
            $this->app->instance('path.public', $original);
            unlink($temporary.'/assets/images/AS600.png');
            rmdir($temporary.'/assets/images');
            rmdir($temporary.'/assets');
            rmdir($temporary);
        }
    }

    public function test_status_method_dan_material_menandai_operator_dan_lantai(): void
    {
        $html = $this->renderMap([
            'line' => new Line(['name' => 'DCAA01', 'photo' => 'AS1.png',
                'status_method' => 'henkaten', 'status_material' => 'stop']),
            'petaIso' => [['fx' => .5, 'fy' => .5, 'pos' => '1', 'nama' => 'Operator',
                'npk' => '', 'hadir' => true, 'status' => 'running']],
        ]);

        // Perlakuan keduanya se-line, jadi statusnya menempel di akar SVG dan
        // bukan di tiap objek. Dua nilai berbeda sekaligus: kalau salah satu
        // ditulis mati, tidak mungkin keduanya lolos.
        $this->assertMatchesRegularExpression('/<svg[^>]*data-method="henkaten"/', $html);
        $this->assertMatchesRegularExpression('/<svg[^>]*data-material="stop"/', $html);

        // sasaran yang diwarnai CSS: satu lencana per operator, satu arsir per lantai
        $this->assertSame(1, preg_match_all('/class="iso-method-tag"/', $html));
        $this->assertSame(1, preg_match_all('/class="iso-material-wash"/', $html));
    }

    private function renderMap(array $data = []): string
    {
        return view('pages.website.partials.line-map-iso', array_replace([
            'line' => new Line(['name' => 'DCAA01', 'photo' => 'AS1.png']), 'petaGambar' => null, 'petaIso' => [],
        ], $data))->render();
    }

    public function test_setiap_tapak_jadi_model_atau_balok_dan_bacaan_jenisnya_cocok_dengan_denah(): void
    {
        /*
         * jenis.json dibaca manusia dari denah. Kalau denahnya diganti, sha256-nya
         * beda dan bacaan lama harus diabaikan — jangan sampai rak tergambar di
         * tempat yang sekarang press.
         */
        $jenis = json_decode(file_get_contents(base_path('tools/anatomy/jenis.json')), true);
        $model = 0;
        foreach (preg_grep('/@\d\.json$/', glob(resource_path('maps/*.json')), PREG_GREP_INVERT) as $file) {
            $layout = json_decode(file_get_contents($file), true);
            $photo = pathinfo($file, PATHINFO_FILENAME).'.png';
            $this->assertSame($jenis[$photo]['sha256'] ?? null, $layout['sha256'], $photo);
            foreach ($layout['objects'] as $o) {
                $this->assertTrue(isset($o['svg']) || isset($o['topPath']), $photo.'#'.$o['id']);
                $this->assertCount(4, $o['rect'], $photo.'#'.$o['id']);
                $model += isset($o['svg']) ? 1 : 0;
            }
        }
        // 365 dari 375 tapak; sisanya bentuknya bukan persegi (conveyor U, chute miring)
        $this->assertGreaterThanOrEqual(360, $model);
    }

    public function test_lampu_menara_mengikuti_status_mesin_line(): void
    {
        $html = $this->renderMap(['line' => new Line(['name' => 'X', 'photo' => 'AS600.png', 'status_machine' => 'stop'])]);

        $this->assertStringContainsString('data-mesin="stop"', $html);
        $this->assertStringContainsString('iso-lamp iso-lamp-r', $html);
    }

    public function test_empat_arah_pandang_tersedia_dan_saling_berbeda(): void
    {
        $views = array_map(fn ($a) => LineMapLayout::forPhoto('AS600.png', $a), [0, 1, 2, 3]);

        foreach ($views as $a => $v) {
            $this->assertNotNull($v, 'arah '.$a);
            $this->assertSame($a, $v['arah']);
            $this->assertCount(28, $v['objects']);
        }
        // arah kamera ke penonton berputar 90 derajat tiap langkah
        $this->assertSame([[1, 1], [-1, 1], [-1, -1], [1, -1]], array_column($views, 'view'));
        $this->assertNotSame($views[0]['objects'][0]['svg'], $views[1]['objects'][0]['svg']);
        // arah di luar 0..3 jatuh ke arah 0, tidak membaca berkas sembarangan
        $this->assertSame(0, LineMapLayout::forPhoto('AS600.png', 7)['arah']);
    }

    public function test_kontrol_zoom_dan_putar_ada_di_peta(): void
    {
        $html = $this->renderMap(['line' => new Line(['name' => 'X', 'photo' => 'AS600.png']), 'petaArah' => 2,
            'petaLayout' => LineMapLayout::forPhoto('AS600.png', 2)]);

        $this->assertStringContainsString('data-arah="2"', $html);
        foreach (['data-peta-putar="-1"', 'data-peta-putar="1"', 'data-peta-zoom="in"', 'data-peta-zoom="out"', 'data-peta-zoom="reset"'] as $tombol) {
            $this->assertStringContainsString($tombol, $html);
        }
    }
}
