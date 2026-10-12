<?php

/*
 * Pemeriksa peta 3D — dijalankan tangan, bukan bagian dari phpunit.
 *
 *   php tests/Manual/render-peta3d.php AS1.png
 *   php -S 127.0.0.1:8099 -t public      lalu buka /_peta3d-preview.html
 *
 * Yang dirender partial yang sama persis dengan yang dipakai aplikasi, jadi
 * tidak ada salinan kode yang bisa ketinggalan. Gunanya untuk melihat hasil
 * pembacaan denah tanpa perlu login dan tanpa perlu ada data shift. Hasilnya
 * berkas sementara di public/ yang sudah masuk .gitignore.
 */

$base = realpath(__DIR__ . '/../..');
require $base . '/vendor/autoload.php';
$app = require $base . '/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

$foto = $argv[1] ?? 'AS1.png';
[$w, $h] = getimagesize(public_path('assets/images/' . $foto));
$rasio = round($w / $h, 5);

// operator contoh, disebar di beberapa titik
$titik = [[0.30, 0.20], [0.52, 0.20], [0.70, 0.20], [0.30, 0.72], [0.55, 0.72], [0.80, 0.55]];

$pekerja = [];
foreach ($titik as $i => [$fx, $fy]) {
    $pekerja[] = [
        'pos' => (string) ($i + 1),
        'nama' => 'Operator ' . ($i + 1),
        'npk' => '1000' . $i,
        'hadir' => $i !== 4,
        'status' => $i === 2 ? 'henkaten' : 'running',
        'd' => 0.035,
        'wx' => round(($fx - 0.5) * 10, 4),
        'wz' => round(($fy - 0.5) * 10 / $rasio, 4),
    ];
}

$factory = app('view');
// tahan flush: render() membuang isi @push kalau dianggap render terluar
$factory->incrementRender();
$html = view('pages.website.partials.line-map-3d', [
    'peta3d' => $pekerja,
    'peta3dGambar' => '/assets/images/' . $foto,
    'peta3dRasio' => $rasio,
])->render();
$skrip = $factory->yieldPushContent('scripts');
$factory->decrementRender();
$html = str_replace(url('/') . '/', '/', $html);

$out = <<<HTML
<!doctype html><meta charset="utf-8"><title>pratinjau peta 3D</title>
<style>
body{margin:0;font:14px system-ui;background:#f1f5f9}
.card{padding:12px}
.line-map-3d{position:relative;width:1000px;height:640px;background:#fff;border-radius:12px;overflow:hidden}
.line-map-3d[hidden]{display:none}
.line-map-3d-kanvas{width:100%;height:100%}
.line-map-3d-kanvas canvas{display:block}
.line-map-3d-tip{position:absolute;pointer-events:none;background:#111;color:#fff;padding:4px 8px;border-radius:6px}
.line-map-3d-tip[hidden]{display:none}
.line-map-3d-status{position:absolute;inset:0;display:grid;place-items:center}
.line-map-3d-status[hidden]{display:none}
.line-map-3d-bantuan{position:absolute;left:8px;bottom:8px;color:#64748b;font-size:12px}
</style>
<div class="card">
  <div class="map-switch"><button data-map-view="2d">2D</button><button data-map-view="3d" class="is-on">3D</button></div>
  $html
  <div class="line-map" hidden></div>
</div>
$skrip
HTML;

file_put_contents(public_path('_peta3d-preview.html'), $out);
echo "public/_peta3d-preview.html\n";
