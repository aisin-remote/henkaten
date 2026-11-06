@php
    $layout = $petaLayout ?? \App\Services\LineMapLayout::forPhoto($line->photo);
@endphp
@if ($layout)
    @php
        $ax = $layout['ax'];
        $ay = $layout['ay'];
        $project = fn($x, $y, $z = 0) => [$x * $ax[0] + $y * $ay[0], $x * $ax[1] + $y * $ay[1] + $z * $layout['z']];
        $floorPoint = fn($fx, $fy) => [($fx - .5) * $layout['worldWidth'], ($fy - .5) * $layout['worldDepth']];
        /*
         * Objek sudah datang dalam urutan gambar dari build (topologis, lihat
         * urutkan() di line-floor.mjs). Operator disisipkan tepat setelah benda
         * terakhir yang seluruhnya berada di sisi jauhnya — bukan menurut titik
         * tengah, yang salah untuk conveyor panjang.
         */
        $objek = array_values($layout['objects']);
        [$vx, $vy] = $layout['view'] ?? [1, 1];
        $slot = array_fill(0, count($objek) + 1, []);
        $bounds = collect($layout['objects'])->pluck('sourceBounds');
        $screen = collect($layout['objects'])->flatMap(fn($object) => $object['screenPoints'])->all();
        foreach ($petaIso ?? [] as $person) {
            [$x, $y] = $floorPoint($person['fx'], $person['fy']);
            [$sx, $sy] = $project($x, $y);
            // Operator punya tapak +-1,5. Benda di belakangnya kalau terpisah di
            // sisi jauh (x atau y lebih kecil); kalau tidak tegas, kedalaman tengah.
            $posisi = 0;
            foreach ($objek as $i => $o) {
                [$rx, $ry, $rw, $rd] = $o['rect'];
                // "jauh" mengikuti arah kamera ($vx, $vy = arah ke penonton)
                $jauhX = $vx > 0 ? $rx + $rw <= $x - 1.5 : $rx >= $x + 1.5;
                $jauhY = $vy > 0 ? $ry + $rd <= $y - 1.5 : $ry >= $y + 1.5;
                $dekatX = $vx > 0 ? $x + 1.5 <= $rx : $x - 1.5 >= $rx + $rw;
                $dekatY = $vy > 0 ? $y + 1.5 <= $ry : $y - 1.5 >= $ry + $rd;
                $belakang = $jauhX || $jauhY;
                if ($belakang === ($dekatX || $dekatY)) {
                    $belakang = ($rx + $rw / 2) * $vx + ($ry + $rd / 2) * $vy < $x * $vx + $y * $vy;
                }
                if ($belakang) {
                    $posisi = $i + 1;
                }
            }
            $slot[$posisi][] = ['kind' => 'operator', 'depth' => $x * $vx + $y * $vy, 'data' => $person + ['sx' => $sx, 'sy' => $sy]];
            $bounds->push([$person['fx'] - .035, $person['fy'] - .035, $person['fx'] + .035, $person['fy'] + .035]);
            $screen[] = [$sx - 14, $sy + 8];
            $screen[] = [$sx + 14, $sy + 18 * $layout['z']];
        }
        $scene = collect();
        foreach ($objek as $i => $o) {
            foreach (collect($slot[$i])->sortBy('depth') as $op) {
                $scene->push($op);
            }
            $scene->push(['kind' => 'equipment', 'data' => $o]);
        }
        foreach (collect($slot[count($objek)])->sortBy('depth') as $op) {
            $scene->push($op);
        }
        $x0 = max(0, $bounds->min(fn($b) => $b[0]) - .025);
        $y0 = max(0, $bounds->min(fn($b) => $b[1]) - .025);
        $x1 = min(1, $bounds->max(fn($b) => $b[2]) + .025);
        $y1 = min(1, $bounds->max(fn($b) => $b[3]) + .025);
        $floorCorners = [];
        foreach ([[$x0, $y0], [$x1, $y0], [$x1, $y1], [$x0, $y1]] as [$fx, $fy]) {
            [$x, $y] = $floorPoint($fx, $fy);
            $floorCorners[] = $project($x, $y);
        }
        $screen = collect(array_merge($screen, $floorCorners));
        $left = $screen->min(fn($p) => $p[0]) - 12;
        $top = $screen->min(fn($p) => $p[1]) - 12;
        $width = $screen->max(fn($p) => $p[0]) - $left + 12;
        $height = $screen->max(fn($p) => $p[1]) - $top + 12;
        $floorPath = 'M'.implode('L', array_map(fn($p) => round($p[0], 2).' '.round($p[1], 2), $floorCorners)).'Z';
        $key = 'iso-'.substr(hash('sha256', (string) ($line->id ?? $line->name)), 0, 12);
    @endphp
    <div class="iso line-map-iso" data-arah="{{ $petaArah ?? 0 }}">
        <div class="peta-kontrol" role="group" aria-label="Kontrol peta">
            <button type="button" data-peta-putar="-1" title="Putar ke kiri" aria-label="Putar ke kiri"><i class="ti ti-rotate"></i></button>
            <button type="button" data-peta-putar="1" title="Putar ke kanan" aria-label="Putar ke kanan"><i class="ti ti-rotate-clockwise"></i></button>
            <span class="peta-kontrol-sekat" aria-hidden="true"></span>
            <button type="button" data-peta-zoom="out" title="Perkecil" aria-label="Perkecil"><i class="ti ti-minus"></i></button>
            <button type="button" data-peta-zoom="in" title="Perbesar" aria-label="Perbesar"><i class="ti ti-plus"></i></button>
            <button type="button" data-peta-zoom="reset" title="Kembali ke semula" aria-label="Kembali ke semula"><i class="ti ti-focus-centered"></i></button>
        </div>
        <svg xmlns="http://www.w3.org/2000/svg" data-mesin="{{ $line->status_machine ?? '' }}" class="iso-svg" viewBox="{{ $left }} {{ $top }} {{ $width }} {{ $height }}"
            role="img" aria-label="Denah isometrik {{ $line->name }}, mengikuti tapak pada denah asli">
            <defs>
                <clipPath id="{{ $key }}-floor"><path d="{{ $floorPath }}"/></clipPath>
                @foreach ($layout['objects'] as $object)
                    @continue(!isset($object['topPath']))
                    <clipPath id="{{ $key }}-{{ $object['id'] }}"><path d="{{ $object['topPath'] }}" clip-rule="evenodd"/></clipPath>
                @endforeach
            </defs>
            <title>{{ $line->name }} · {{ count($petaIso ?? []) }} operator</title>
            <path class="iso-floor" d="{{ $floorPath }}"/>
            @if ($petaGambar)
                <g clip-path="url(#{{ $key }}-floor)"><image class="iso-denah" href="{{ $petaGambar }}" width="{{ $layout['width'] }}" height="{{ $layout['height'] }}"
                    transform="matrix({{ implode(' ', $layout['textureMatrix']) }})"/></g>
            @endif
            @foreach ($scene as $item)
                @php $data = $item['data']; @endphp
                @if ($item['kind'] === 'equipment' && isset($data['svg']))
                    {{-- model mesin per jenis, dibangun offline; lihat tools/anatomy/mesin.mjs --}}
                    <g class="iso-equipment iso-model" data-jenis="{{ $data['jenis'] }}" data-footprint="{{ $data['id'] }}"
                        style="--jeda:-{{ ($data['id'] % 9) * 370 }}ms">
                        @if ($data['nama'] !== '')<title>{{ $data['nama'] }}</title>@endif
                        {!! $data['svg'] !!}
                    </g>
                @elseif ($item['kind'] === 'equipment')
                    <g class="iso-equipment" data-footprint="{{ $data['id'] }}" data-source-bounds="{{ implode(',', $data['sourceBounds']) }}">
                        @foreach ($data['sides'] as $side)
                            <path class="iso-shade iso-equipment-side" data-shade="{{ $side['shade'] }}" d="{{ $side['path'] }}"/>
                        @endforeach
                        <path class="iso-equipment-top" d="{{ $data['topPath'] }}" fill-rule="evenodd"/>
                        @if ($petaGambar)
                            <g clip-path="url(#{{ $key }}-{{ $data['id'] }})">
                                <image class="iso-equipment-labels" href="{{ $petaGambar }}" width="{{ $layout['width'] }}" height="{{ $layout['height'] }}"
                                    transform="matrix({{ implode(' ', $data['textureMatrix']) }})"/>
                            </g>
                        @endif
                    </g>
                @else
                    {{-- data-* dibaca kartu "siapa ini" saat patungnya diklik; lihat line.blade.php --}}
                    <g class="iso-man" data-st="{{ $data['status'] }}" data-hadir="{{ $data['hadir'] ? '1' : '0' }}"
                        data-pos="{{ $data['pos'] }}" data-nama="{{ $data['nama'] }}" data-npk="{{ $data['npk'] }}"
                        data-foto="{{ $data['foto'] ?? '' }}"
                        style="--jeda:-{{ ((int) $data['pos'] % 7) * 410 }}ms"
                        transform="translate({{ $data['sx'] }} {{ $data['sy'] }})">
                        <title>Pos {{ $data['pos'] }} · {{ $data['nama'] }}{{ $data['npk'] ? ' · '.$data['npk'] : '' }}{{ $data['hadir'] ? '' : ' · belum scan' }}</title>
                        {{-- patungnya kurus: kotak tembus pandang ini yang jadi sasaran klik --}}
                        <rect x="-9" y="-38" width="18" height="42" fill="transparent"/>
                        <g class="iso-kerja">{!! $layout['worker'] !!}</g>
                    </g>
                @endif
            @endforeach
        </svg>
        <small class="iso-note">Posisi dan tapak mengikuti denah asli · tinggi objek ilustratif · seret untuk memutar · scroll untuk zoom · klik operator untuk melihat namanya · klik dua kali untuk kembali</small>
    </div>
@else
    <div class="line-map-iso" hidden><p class="text-muted">Denah ISO belum tersedia untuk gambar ini. Gunakan tampilan Denah.</p></div>
@endif
