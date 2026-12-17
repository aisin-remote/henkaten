<?php
// Local visual fixture: production Blade/CSS, synthetic operators, no database or gateway calls.
require __DIR__.'/../../vendor/autoload.php';
$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
$theme = in_array('--dark', $argv, true) ? ' data-theme="dark"' : '';
$html = '<!doctype html><html lang="id"'.$theme.'><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Perbandingan denah dan ISO</title><link rel="stylesheet" href="/css/theme.css"><link rel="stylesheet" href="/css/anatomy-iso.css"><link rel="stylesheet" href="/css/machine-map.css"><style>body{margin:0;padding:20px;background:var(--c-surface);color:var(--c-ink);font:14px Arial,sans-serif}section{max-width:1500px;margin:0 auto 28px}h2{font-size:18px}main{display:grid;grid-template-columns:1fr 1fr;gap:16px}article{background:var(--c-card);border:1px solid var(--c-line);border-radius:20px;padding:18px;min-width:0}article>img{width:100%;height:auto;max-height:52vh;object-fit:contain}.iso-svg{height:390px}@media(max-width:650px){main{grid-template-columns:1fr}body{padding:10px}}</style></head><body><h1>Denah asli / ISO</h1>';
// Tiap denah memperagakan satu kombinasi status. AS548 sengaja dua kanal
// sekaligus dengan warna berbeda: itu yang membuktikan --method-alert dan
// --material-alert tidak saling menimpa.
$peragaan = [
    'AS600.png' => [],
    'DC-line.png' => ['status_method' => 'henkaten'],
    'AS1.png' => ['status_material' => 'henkaten'],
    'AS548.png' => ['status_method' => 'henkaten', 'status_material' => 'stop'],
];
foreach ($peragaan as $photo => $status) {
    // status_machine: lampu menara dan animasi mesin ikut status ini
    $line = new App\Models\Line(array_merge(['name' => pathinfo($photo, PATHINFO_FILENAME), 'photo' => $photo,
        'status_machine' => 'running', 'status_method' => 'running', 'status_material' => 'running'], $status));
    $judul = $status
        ? implode(' + ', array_map(fn($k, $v) => str_replace('status_', '', $k).' '.$v, array_keys($status), $status))
        : 'semua normal';
    $people = [];
    foreach ([[.22, .4], [.47, .5], [.73, .55]] as $i => [$fx, $fy]) {
        $people[] = ['fx' => $fx, 'fy' => $fy, 'pos' => (string) ($i + 1), 'nama' => 'Operator contoh '.($i + 1),
            'npk' => '', 'hadir' => true, 'status' => 'running'];
    }
    $map = view('pages.website.partials.line-map-iso', ['line' => $line, 'petaIso' => $people,
        'petaGambar' => '/assets/images/'.$photo])->render();
    $html .= '<section><h2>'.e($line->name).' · '.e($judul).'</h2><main><article><img alt="Denah asli '.e($line->name).'" src="/assets/images/'.e($photo).'"></article><article>'.$map.'</article></main></section>';
}
$html .= '</body></html>';
file_put_contents(storage_path('app/line-map-preview'.($theme ? '-dark' : '').'.html'), $html);
echo "Preview written to storage/app.\n";
