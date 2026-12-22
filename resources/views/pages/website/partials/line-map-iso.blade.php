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
        /*
         * Ruas jalan memotong tapak? (metode slab pada ruas garis) Dipakai supaya
         * operator tidak berjalan menembus mesin lain di tengah jalan -- dari atas
         * itu terlihat seperti naik ke atas mesinnya.
         */
        $lewat = function ($x0, $y0, $x1, $y1, $r) {
            [$rx, $ry, $rw, $rd] = $r;
            $t0 = 0;
            $t1 = 1;
            foreach ([[$x1 - $x0, $x0, $rx, $rx + $rw], [$y1 - $y0, $y0, $ry, $ry + $rd]] as [$d, $p, $lo, $hi]) {
                if (abs($d) < 0.01) {
                    if ($p < $lo || $p > $hi) {
                        return false;
                    }
                    continue;
                }
                [$a, $b] = [($lo - $p) / $d, ($hi - $p) / $d];
                $t0 = max($t0, min($a, $b));
                $t1 = min($t1, max($a, $b));
                if ($t0 > $t1) {
                    return false;
                }
            }

            return true;
        };
        $stationPoints = [];
        foreach (array_merge($petaIso ?? [], $stations ?? []) as $person) {
            if ($person['fx'] === null || $person['fy'] === null) {
                $stationPoints[] = $person;
                continue;
            }
            [$x, $y] = $floorPoint($person['fx'], $person['fy']);
            [$sx, $sy] = $project($x, $y);
            $stationPoints[] = $person + ['sx' => $sx, 'sy' => $sy];
            $bounds->push([$person['fx'] - .035, $person['fy'] - .035, $person['fx'] + .035, $person['fy'] + .035]);
            if (!isset($person['nama'])) {
                $screen[] = [$sx, $sy];
                continue;
            }
            // Operator punya tapak +-1,5. Benda di belakangnya kalau terpisah di
            // sisi jauh (x atau y lebih kecil); kalau tidak tegas, kedalaman tengah.
            $posisi = 0;
            /*
             * Tujuan "ke mesin lain": berdiri di LANTAI 4 (40 cm) dari tepi tapak
             * terdekat, bukan di titik tengahnya -- kalau ke tengah, operatornya
             * kelihatan naik ke atas mesin. Jalannya 6..25 (60 cm .. 2,5 m) dan
             * jalurnya tidak boleh memotong tapak mana pun.
             *
             * Hanya ke arah penonton atau menyamping: urutan gambar dikunci di
             * posisi pos, jadi kalau dia berjalan MENJAUH dia tetap tergambar di
             * atas mesin yang dilewatinya -- persis yang mau dihindari. Ke arah
             * penonton, paling jauh dia hilang di balik mesin, dan itu wajar.
             */
            $jarak = INF;
            $tujuan = null;
            $dalam = $x * $vx + $y * $vy;
            foreach ($objek as $i => $o) {
                [$rx, $ry, $rw, $rd] = $o['rect'];
                $dx = $rx + $rw / 2 - $x;
                $dy = $ry + $rd / 2 - $y;
                $panjang = hypot($dx, $dy);
                if ($panjang > 0.01) {
                    // t saat garis pos->tengah menyentuh tepi tapak (metode slab)
                    $tx = abs($dx) < 0.01 ? -INF : (($dx > 0 ? $rx : $rx + $rw) - $x) / $dx;
                    $ty = abs($dy) < 0.01 ? -INF : (($dy > 0 ? $ry : $ry + $rd) - $y) / $dy;
                    $t = max($tx, $ty) - 4 / $panjang;
                    $langkah = $t * $panjang;
                    [$px, $py] = [$x + $dx * $t, $y + $dy * $t];
                    if ($langkah >= 6 && $langkah <= 25 && $langkah < $jarak
                        && $px * $vx + $py * $vy >= $dalam - 1) {
                        $bersih = true;
                        foreach ($objek as $lain) {
                            [$lx, $ly, $lw, $ld] = $lain['rect'];
                            // tapak tempat dia berdiri sekarang tidak dihitung
                            if ($x >= $lx && $x <= $lx + $lw && $y >= $ly && $y <= $ly + $ld) {
                                continue;
                            }
                            if ($lewat($x, $y, $px, $py, $lain['rect'])) {
                                $bersih = false;
                                break;
                            }
                        }
                        if ($bersih) {
                            $jarak = $langkah;
                            $tujuan = [$px, $py];
                        }
                    }
                }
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
            $wx = $wy = 0;
            if ($tujuan) {
                [$tsx, $tsy] = $project($tujuan[0], $tujuan[1]);
                $wx = round($tsx - $sx, 2);
                $wy = round($tsy - $sy, 2);
            }
            $slot[$posisi][] = ['kind' => 'operator', 'depth' => $x * $vx + $y * $vy,
                'data' => $person + ['sx' => $sx, 'sy' => $sy, 'wx' => $wx, 'wy' => $wy]];
            // kotak gambar ikut menampung ujung jalannya, supaya tidak terpotong di tepi
            foreach ([[0, 0], [$wx, $wy]] as [$ox, $oy]) {
                $screen[] = [$sx + $ox - 14, $sy + $oy + 8];
                $screen[] = [$sx + $ox + 14, $sy + $oy + 21 * $layout['z']];
            }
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
        <div class="iso-tools">
        <label class="iso-names form-check form-switch">
            <input class="form-check-input" type="checkbox" role="switch" data-iso-names>
            <span>Nama operator</span>
        </label>
        <div class="peta-kontrol" role="group" aria-label="Kontrol peta">
            <button type="button" data-peta-putar="-1" title="Putar ke kiri" aria-label="Putar ke kiri"><i class="ti ti-rotate"></i></button>
            <button type="button" data-peta-putar="1" title="Putar ke kanan" aria-label="Putar ke kanan"><i class="ti ti-rotate-clockwise"></i></button>
            <span class="peta-kontrol-sekat" aria-hidden="true"></span>
            <button type="button" data-peta-zoom="out" title="Perkecil" aria-label="Perkecil"><i class="ti ti-minus"></i></button>
            <button type="button" data-peta-zoom="in" title="Perbesar" aria-label="Perbesar"><i class="ti ti-plus"></i></button>
            <button type="button" data-peta-zoom="reset" title="Kembali ke semula" aria-label="Kembali ke semula"><i class="ti ti-focus-centered"></i></button>
        </div>
        </div>
        <div class="iso-stage">
        <svg xmlns="http://www.w3.org/2000/svg" data-mesin="{{ $line->status_machine ?? '' }}"
            data-method="{{ $line->status_method ?? '' }}" data-material="{{ $line->status_material ?? '' }}" class="iso-svg" viewBox="{{ $left }} {{ $top }} {{ $width }} {{ $height }}"
            role="group" aria-label="Denah isometrik {{ $line->name }}, mengikuti tapak pada denah asli">
            <defs>
                <clipPath id="{{ $key }}-floor"><path d="{{ $floorPath }}"/></clipPath>
                {{-- arsir material; garisnya diwarnai CSS dari --material-alert --}}
                <pattern id="{{ $key }}-arsir" class="iso-material-arsir" width="8" height="8"
                    patternUnits="userSpaceOnUse" patternTransform="rotate(30)">
                    <line x1="0" y1="0" x2="0" y2="8" stroke-width="1.3"/>
                </pattern>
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
            {{-- Material berlaku se-line, bukan per titik: yang ditandai seluruh lantai.
                 clip di luar, animasi di dalam -- transform pada elemen ber-clip-path ikut
                 menggeser clip-nya. --}}
            <g clip-path="url(#{{ $key }}-floor)">
                <rect class="iso-material-wash" x="{{ $left - 40 }}" y="{{ $top - 40 }}"
                    width="{{ $width + 80 }}" height="{{ $height + 80 }}" fill="url(#{{ $key }}-arsir)"/>
            </g>
            @foreach ($scene as $item)
                @php
                    $data = $item['data'];
                    $machineMarker = $item['kind'] === 'equipment' ? ($petaMesin ?? collect())->get($data['id']) : null;
                @endphp
                @if ($item['kind'] === 'equipment' && isset($data['svg']))
                    {{-- model mesin per jenis, dibangun offline; lihat tools/anatomy/mesin.mjs --}}
                    <g class="iso-equipment iso-model" data-jenis="{{ $data['jenis'] }}" data-footprint="{{ $data['id'] }}"
                        data-map-label="{{ $data['nama'] }}"
                        data-machine-id="{{ $machineMarker['id'] ?? '' }}" data-machine-status="{{ $machineMarker['status'] ?? 'unmapped' }}"
                        data-machine-alert="{{ !empty($machineMarker['open_count']) ? '1' : '0' }}"
                        style="--jeda:-{{ ($data['id'] % 9) * 370 }}ms">
                        <title>{{ $machineMarker['label'] ?? $data['nama'] }}</title>
                        {!! $data['svg'] !!}
                    </g>
                @elseif ($item['kind'] === 'equipment')
                    <g class="iso-equipment" data-footprint="{{ $data['id'] }}" data-source-bounds="{{ implode(',', $data['sourceBounds']) }}"
                        data-map-label="Objek {{ $data['id'] + 1 }}"
                        data-machine-id="{{ $machineMarker['id'] ?? '' }}" data-machine-status="{{ $machineMarker['status'] ?? 'unmapped' }}"
                        data-machine-alert="{{ !empty($machineMarker['open_count']) ? '1' : '0' }}">
                        <title>{{ $machineMarker['label'] ?? 'Objek '.($data['id'] + 1) }}</title>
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
                        data-station="{{ $data['state'] ?? ($data['hadir'] ? 'present' : 'unscanned') }}"
                        data-pos="{{ $data['pos'] }}" data-nama="{{ $data['nama'] }}" data-npk="{{ $data['npk'] }}"
                        data-foto="{{ $data['foto'] ?? '' }}"
                        style="--jeda:-{{ ((int) $data['pos'] % 7) * 410 }}ms"
                        transform="translate({{ $data['sx'] }} {{ $data['sy'] }})">
                        <title>Pos {{ $data['pos'] }} · {{ $data['nama'] }}{{ $data['npk'] ? ' · '.$data['npk'] : '' }}{{ $data['hadir'] ? '' : ' · belum scan' }}</title>
                        {{-- --wx/--wy: pergeseran layar ke mesin tujuan, dihitung di atas --}}
                        {{-- tanpa tujuan yang bersih, tidak ada kelas jalan: tidak ada animasi kosong --}}
                        <g @class(['iso-jalan' => ($data['wx'] ?? 0) || ($data['wy'] ?? 0)])
                            style="--wx:{{ $data['wx'] ?? 0 }};--wy:{{ $data['wy'] ?? 0 }}">
                            {{-- patungnya kurus: kotak tembus pandang ini yang jadi sasaran klik, ikut jalan --}}
                            <rect x="-11" y="-44" width="22" height="52" fill="transparent"/>
                            <g class="iso-kerja">{!! $layout['worker'] !!}</g>
                        </g>
                        {{-- Lencana method: di luar .iso-jalan supaya tidak ikut bergoyang.
                             Status method se-line, jadi kendalinya di akar SVG lewat CSS. --}}
                    </g>
                @endif
            @endforeach
            {{-- Pin method digambar paling akhir, sesudah seluruh scene. Pada peta
                 isometrik objek yang di depan menimpa apa pun setinggi lantai: penanda
                 di kaki operator terkubur 13 mesin. Penanda yang bisa tertutup tidak ada
                 gunanya sebagai tanda, jadi ia melayang di atas kepala seperti pin peta. --}}
            @foreach ($scene as $item)
                @continue($item['kind'] === 'equipment' || ! $item['data']['hadir'])
                <g class="iso-method-tag" aria-hidden="true"
                    transform="translate({{ $item['data']['sx'] }} {{ $item['data']['sy'] }})">
                    <path class="iso-method-ekor" d="M0,-46V-57"/>
                    <circle class="iso-method-bulat" cx="0" cy="-67" r="10"/>
                    <path class="iso-method-garis" d="M-4.5,-70.5H4.5M-4.5,-67H4.5M-4.5,-63.5H1.5"/>
                </g>
            @endforeach
        </svg>
        <svg class="iso-leaders" aria-hidden="true"></svg>
        <div class="iso-labels"></div>
        </div>
        <div class="iso-extra">
            @foreach ($stationPoints as $point)
                @php
                    $state = $point['state'] ?? ($point['hadir'] ? 'present' : 'unscanned');
                    $caption = ['empty' => 'Kosong', 'left' => 'Pulang', 'replacement' => 'Pengganti', 'unscanned' => 'Belum scan', 'present' => 'Hadir'][$state];
                    $label = implode(' · ', array_filter(['Pos '.$point['pos'], $point['nama'] ?? '', $caption]));
                @endphp
                <button type="button" class="iso-pos" data-station="{{ $state }}" data-pos="{{ $point['pos'] }}"
                    @if(isset($point['sx'])) data-x="{{ $point['sx'] }}" data-y="{{ $point['sy'] }}" @endif
                    @if(isset($point['nama']))
                        data-nama="{{ $point['nama'] }}" data-npk="{{ $point['npk'] }}" data-foto="{{ $point['foto'] ?? '' }}"
                        data-hadir="{{ $point['hadir'] ? '1' : '0' }}"
                    @else disabled @endif
                    aria-label="{{ $label }}" title="{{ $label }}">
                    <b>{{ $point['pos'] }}</b>
                    @if($state !== 'present') <span>{{ $caption }}</span> @endif
                    @if(isset($point['nama'])) <span class="iso-pos-name">{{ $point['nama'] }}</span> @endif
                    @unless(isset($point['sx'])) <span>Tanpa koordinat</span> @endunless
                </button>
            @endforeach
        </div>
        <small class="iso-note">Posisi dan tapak mengikuti denah asli · tinggi objek ilustratif · seret untuk memutar · scroll untuk zoom · klik operator untuk melihat namanya · klik dua kali untuk kembali
            <span class="iso-note-4m">Pin di atas operator: standar kerja berubah · lantai berarsir: material berubah</span></small>
    </div>
@else
    <div class="line-map-iso" hidden><p class="text-muted">Denah ISO belum tersedia untuk gambar ini. Gunakan tampilan Denah.</p></div>
@endif
