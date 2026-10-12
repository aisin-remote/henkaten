@extends('layouts.root.main')

@section('main')
    @php
        $statusMappings = [
            'running' => ['priority' => 1, 'overall' => 'RUNNING', 'shape' => 'circle', 'color' => 'success'],
            'henkaten' => ['priority' => 2, 'overall' => 'HENKATEN', 'shape' => 'triangle', 'color' => 'warning'],
            'stop' => ['priority' => 3, 'overall' => 'STOP', 'shape' => 'x', 'color' => 'danger'],
            'off' => ['priority' => 0, 'overall' => 'OFF', 'shape' => 'zzz', 'color' => 'dark'],
        ];

        $worstPriority = 0;
        $overall_status = $shape_status = $color_status = '';

        foreach (['man', 'machine', 'method', 'material'] as $property) {
            $status = $line->{"status_$property"};
            if (isset($statusMappings[$status])) {
                $priority = $statusMappings[$status]['priority'];
                if ($priority > $worstPriority) {
                    $worstPriority = $priority;
                    $overall_status = $statusMappings[$status]['overall'];
                    $shape_status = $statusMappings[$status]['shape'];
                    $color_status = $statusMappings[$status]['color'];
                }
            }
        }

        if (!function_exists('mapStatus')) {
            function mapStatus($status)
            {
                switch ($status) {
                    case 'running':
                        return 'NO HENKATEN';
                    case 'henkaten':
                        return 'HENKATEN';
                    case 'stop':
                        return 'STOP';
                    default:
                        return 'OFF';
                }
            }
        }

        if (!function_exists('mapStatusToShape')) {
            function mapStatusToShape($status)
            {
                switch ($status) {
                    case 'running':
                        return 'circle';
                    case 'henkaten':
                        return 'triangle';
                    case 'stop':
                        return 'x';
                    case 'off':
                        return 'zzz';
                    default:
                        return '';
                }
            }
        }

        if (!function_exists('mapStatusToColor')) {
            function mapStatusToColor($status)
            {
                switch ($status) {
                    case 'running':
                        return 'success';
                    case 'henkaten':
                        return 'warning';
                    case 'stop':
                        return 'danger';
                    default:
                        return 'dark';
                }
            }
        }

        $status_man = mapStatus($line->status_man);
        $status_method = mapStatus($line->status_method);
        $status_material = mapStatus($line->status_material);
        $status_machine = mapStatus($line->status_machine);

        $shape_man = mapStatusToShape($line->status_man);
        $shape_method = mapStatusToShape($line->status_method);
        $shape_material = mapStatusToShape($line->status_material);
        $shape_machine = mapStatusToShape($line->status_machine);

        $color_man = mapStatusToColor($line->status_man);
        $color_method = mapStatusToColor($line->status_method);
        $color_material = mapStatusToColor($line->status_material);
        $color_machine = mapStatusToColor($line->status_machine);

        $modals = [
            [
                'modalId' => 'methodModal',
                'modalTitle' => 'Method Henkaten',
                'title' => 'METHOD',
                'color' => $color_method,
                'status' => $status_method,
                'shape' => $shape_method,
            ],
            [
                'modalId' => 'manModal',
                'modalTitle' => 'Man Henkaten',
                'title' => 'MAN',
                'color' => $color_man,
                'status' => $status_man,
                'shape' => $shape_man,
            ],
            [
                'modalId' => 'materialModal',
                'modalTitle' => 'Material Henkaten',
                'title' => 'MATERIAL',
                'color' => $color_material,
                'status' => $status_material,
                'shape' => $shape_material,
            ],
            [
                'modalId' => 'machineModal',
                'modalTitle' => 'Machine Henkaten',
                'title' => 'MACHINE',
                'color' => $color_machine,
                'status' => $status_machine,
                'shape' => $shape_machine,
            ],
        ];
    @endphp

    {{-- modal henkaten --}}
    @foreach ($modals as $modal)
        <div class="modal fade" id="{{ $modal['modalId'] }}" tabindex="-1" aria-labelledby="bs-example-modal-lg"
            style="display: none;" aria-hidden="true">
            <div class="modal-dialog modal-lg">
                <div class="modal-content">
                    <div class="modal-header d-flex align-items-center">
                        <h4 class="modal-title" id="myLargeModalLabel">
                            {{ $modal['modalTitle'] }}
                        </h4>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>
                    <form class="mt-3 henkatenForm" action="{{ route('dashboard.storeHenkaten') }}" method="POST"
                        enctype="multipart/form-data">
                        @csrf
                        @method('POST')
                        <div class="modal-body">
                            <input type="hidden" name="origin" class="origin-hidden">
                            {{-- Status: dua pilihan yang saling meniadakan, jadi segmented —
                                 bukan dua tombol lepas yang tidak kelihatan mana yang terpilih. --}}
                            <div class="hk-seksi">
                                <span class="hk-label">Status</span>
                                <div class="hk-segment hk-segment-status statusRadio">
                                    <label class="hk-pilih is-henkaten">
                                        <input type="radio" id="{{ $modal['modalId'] }}HenkatenRadio"
                                            class="other-radio" name="status" value="henkaten">
                                        <span><i class="ti ti-alert-triangle"></i>HENKATEN</span>
                                    </label>
                                    <label class="hk-pilih is-stop">
                                        <input type="radio" id="{{ $modal['modalId'] }}StopRadio"
                                            class="other-radio" name="status" value="stop">
                                        <span><i class="ti ti-player-stop"></i>STOP</span>
                                    </label>
                                </div>
                            </div>

                            <input type="hidden" name="type" value="{{ strtolower($modal['title']) }}">
                            <input type="hidden" name="line" value="{{ $line->id }}">

                            {{-- Tab bawaan Bootstrap dibiarkan mengatur buka-tutup panelnya;
                                 yang diganti hanya tampilannya, supaya tidak ada mekanisme
                                 tab kedua yang harus dirawat. --}}
                            <div class="hk-seksi">
                                <span class="hk-label">Periode</span>
                                <ul class="nav hk-segment" role="tablist">
                                    <li class="nav-item" role="presentation">
                                        <a class="nav-link hk-pilih" data-bs-toggle="tab"
                                            href="#planned-{{ $modal['modalId'] }}" role="tab" aria-selected="false"
                                            tabindex="-1"><span>Planned</span></a>
                                    </li>
                                    <li class="nav-item" role="presentation">
                                        <a class="nav-link hk-pilih" data-bs-toggle="tab"
                                            href="#unplanned-{{ $modal['modalId'] }}" role="tab" aria-selected="false"
                                            tabindex="-1"><span>Unplanned</span></a>
                                    </li>
                                </ul>

                                <div class="tab-content hk-tanggal">
                                    <div class="tab-pane" id="planned-{{ $modal['modalId'] }}" role="tabpanel">
                                        <div class="hk-field">
                                            <i class="ti ti-calendar"></i>
                                            <input type="text" class="form-control buttonClass planned-input"
                                                name="planned" placeholder="Pilih rentang tanggal" readonly />
                                        </div>
                                    </div>
                                    <div class="tab-pane" id="unplanned-{{ $modal['modalId'] }}" role="tabpanel">
                                        <div class="hk-field">
                                            <i class="ti ti-calendar"></i>
                                            <input type="text" class="form-control buttonClass unplanned-input"
                                                name="unplanned" placeholder="Pilih rentang tanggal" readonly />
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <div class="hk-seksi">
                                <span class="hk-label">Rincian</span>
                                <div class="hk-grid">
                            <div class="form-group pic-form">
                                <label class="form-label mb-2 fw-semibold">Category</label>
                                <select class="select2 form-control select2-hidden-accessible category"
                                    style="width: 100%; height: 36px" tabindex="-1" aria-hidden="true"
                                    id="{{ $modal['modalId'] }}Category" name="category" required>
                                    <option value="0">-- Select Category --</option>
                                    <option value="Safety Issue">Safety Issue</option>
                                    <option value="Productivity Issue">Productivity Issue</option>
                                    <option value="Cost Issue">Cost Issue</option>
                                    <option value="Quality Issue">Quality Issue</option>
                                    <option value="Other">Other</option>
                                </select>
                            </div>

                            <div class="form-group pic-form">
                                <label class="form-label mb-2 fw-semibold">Henkaten Table No.</label>
                                <select class="select2 form-control select2-hidden-accessible hanketenManagement"
                                    style="width: 100%; height: 36px" tabindex="-1" aria-hidden="true"
                                    id="{{ $modal['modalId'] }}TableManagement" name="henkatenManagement" required>
                                    <option value="0">-- Select --</option>
                                    @foreach ($henkatenManagements as $henkaten)
                                        <option value="{{ $henkaten->id }}">{{ $henkaten->henkaten_item }}</option>
                                    @endforeach
                                </select>
                            </div>

                                </div>

                                <div class="form-group mt-3 description">
                                    <label class="form-label mb-2 fw-semibold"
                                        for="{{ $modal['modalId'] }}Abnormality">Henkaten / Abnormality Content</label>
                                    <textarea class="form-control" rows="3" name="abnormality"
                                        id="{{ $modal['modalId'] }}Abnormality"
                                        placeholder="Jelaskan abnormality yang terjadi" required></textarea>

                                    {{-- Yang pernah berulang di line ini. <details> supaya buka-tutupnya
                                         gratis; isinya tersaring sendiri saat mengetik. --}}
                                    @php
                                        $berulang = $abnormalityBerulang[strtolower($modal['title'])] ?? collect();
                                    @endphp
                                    @if ($berulang->isNotEmpty())
                                        <details class="hk-ulang">
                                            <summary>
                                                <i class="ti ti-history"></i>
                                                Pernah terjadi di line ini
                                                <span class="hk-ulang-jumlah">{{ $berulang->count() }}</span>
                                            </summary>
                                            <p class="hk-ulang-kosong d-none">Tidak ada yang cocok dengan ketikanmu.</p>
                                            @foreach ($berulang as $ulang)
                                                <button type="button" class="hk-ulang-item"
                                                    data-teks="{{ $ulang['teks'] }}">
                                                    <span class="hk-ulang-judul">
                                                        <span>{{ $ulang['teks'] }}</span>
                                                        <span class="hk-ulang-kali">{{ $ulang['jumlah'] }}&times;</span>
                                                    </span>
                                                    <span class="hk-ulang-meta">
                                                        terakhir {{ Carbon\Carbon::parse($ulang['terakhir'])->format('j M Y') }}
                                                    </span>
                                                    @if ($ulang['solusi'])
                                                        <span class="hk-ulang-solusi">{{ $ulang['solusi'] }}</span>
                                                    @endif
                                                </button>
                                            @endforeach
                                        </details>
                                    @endif
                                </div>

                                <div class="form-group mt-3 description">
                                    <label class="form-label mb-2 fw-semibold" for="{{ $modal['modalId'] }}Photo">
                                        Dokumen pendukung <span class="hk-opsional">opsional</span>
                                    </label>
                                    <input class="form-control" type="file" id="{{ $modal['modalId'] }}Photo"
                                        name="photo">
                                </div>
                            </div>
                        </div>

                        {{-- Batal di kiri dan netral: tombol merah membaca sebagai
                             "hapus", padahal ini cuma menutup modal. --}}
                        <div class="modal-footer hk-footer">
                            <button type="button" class="btn btn-light" data-bs-dismiss="modal">Batal</button>
                            <button type="submit" class="btn btn-primary henkatenSubmitButton"
                                id="{{ $modal['modalId'] }}Submit">
                                <span class="spinner-border spinner-border-sm d-none" id="{{ $modal['modalId'] }}Spinner"
                                    role="status" aria-hidden="true"></span>
                                <span class="button-text">Simpan</span>
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    @endforeach
    {{-- end of modal --}}

    {{-- modal error --}}
    <div class="modal fade" id="manModal-flag" tabindex="-1" aria-labelledby="bs-example-modal-lg"
        style="display: none;" aria-hidden="true">
        <div class="modal-dialog modal-sm">
            <div class="modal-content modal-filled bg-light-danger">
                <div class="modal-body p-4">
                    <div class="text-center text-danger">
                        <i class="ti ti-hexagon-letter-x fs-7"></i>
                        <h4 class="mt-2">Oh snap!</h4>
                        <p class="mt-3">
                            Create Employee Planning First!
                        </p>
                        <button type="button" class="btn btn-danger" data-bs-dismiss="modal">Close</button>
                        <a href="{{ route('employeePlanning.index') }}" type="button"
                            class="btn btn-secondary font-medium waves-effect text-start">
                            Create Planning
                        </a>
                    </div>
                </div>
            </div>
        </div>
    </div>
    {{-- end of modal --}}

    @php $lineShifts = $activeEmployees->pluck('shift')->filter()->unique('id'); @endphp
    <div class="toolbar">
        <div class="me-auto">
            <div class="d-flex align-items-center flex-wrap gap-2">
                <h1>{{ $line->name }}</h1>
                @foreach ($lineShifts as $lineShift)
                    <span class="badge bg-light-info">{{ $lineShift->displayLabel() }}</span>
                @endforeach
            </div>
            <div class="sub">{{ $origin->name ?? 'Line' }} · {{ now()->translatedFormat('j M Y') }} · {{ $activeEmployees->count() }} operator</div>
        </div>
        {{-- pindah ke line tetangga tanpa balik ke dashboard; tombolnya hilang
             di line pertama/terakhir, jadi posisi terbaca dari tombolnya sendiri --}}
        @if ($lineSebelum)
            <a class="btn btn-light" href="{{ route('dashboard.line', array_filter(['lineId' => $lineSebelum->id, 'originId' => $origin->id ?? null])) }}"
                title="Line sebelumnya: {{ $lineSebelum->name }}">
                <i class="ti ti-chevron-left"></i><span class="d-none d-lg-inline ms-1">{{ $lineSebelum->name }}</span>
            </a>
        @endif
        @if ($daftarLine->count() > 1)
            {{-- select2 sudah ter-vendor dan dipasang otomatis oleh pasangSelect2()
                 di layout; kotak ini cuma perlu kelas .select2 --}}
            <div class="line-lompat">
                <select class="select2 form-select" id="lompatLine" aria-label="Lompat ke line lain">
                    @foreach ($daftarLine as $satu)
                        <option value="{{ route('dashboard.line', array_filter(['lineId' => $satu->id, 'originId' => $origin->id ?? null])) }}"
                            @selected($satu->id === $line->id)>{{ $satu->name }}</option>
                    @endforeach
                </select>
            </div>
        @endif
        @if ($lineSesudah)
            <a class="btn btn-light" href="{{ route('dashboard.line', array_filter(['lineId' => $lineSesudah->id, 'originId' => $origin->id ?? null])) }}"
                title="Line berikutnya: {{ $lineSesudah->name }}">
                <span class="d-none d-lg-inline me-1">{{ $lineSesudah->name }}</span><i class="ti ti-chevron-right"></i>
            </a>
        @endif
        <a class="btn btn-light" href="{{ route('employeePlanning.index', $origin->id ?? null) }}"><i class="ti ti-calendar"></i> Planning</a>
        @if ($overall_status === 'OFF' || $overall_status === 'RUNNING')
            <button class="btn btn-primary" type="button" data-bs-toggle="modal" data-bs-target="#ModalStatus"><i class="ti ti-power"></i> Ubah status</button>
        @endif
    </div>

    @php $overallClass = ['RUNNING' => 'is-run', 'HENKATEN' => 'is-hen', 'STOP' => 'is-stop', 'OFF' => 'is-off'][$overall_status] ?? 'is-off'; @endphp
    <div class="overall {{ $overallClass }}">
        <div class="bigstate"><i class="sh sh-{{ $shape_status }}"></i><div><div class="d-label">Status line</div><div class="overall-badge">{{ $overall_status }}</div></div></div>
        <div class="ms-auto d-facts"><div><div class="d-label">Operator</div><b>{{ $activeEmployees->count() }}</b></div><div><div class="d-label">Pending</div><b>{{ $histories->count() }}</b></div></div>
    </div>

    @php
        $mapPath = public_path('assets/images/' . $lineMap->photo);
        [$mapW, $mapH] = @getimagesize($mapPath) ?: [2617, 1745];
        $vhPx = 10.8;
        $pinStyle = function ($pos) use ($vhPx, $mapW, $mapH) {
            return sprintf(
                'left:%.4f%%;top:%.4f%%;width:%.4f%%',
                $pos->left * $vhPx / $mapW * 100,
                $pos->top * $vhPx / $mapH * 100,
                ($pos->size ?: 5) * $vhPx / $mapW * 100,
            );
        };
        $photoMap = $manHenkaten->where('henkaten.is_done', '1')->filter(fn($man) => $man->manAfter)->pluck('manAfter.photo', 'employee_before_id')->all();
        $isBody = $origin->id === env('ORIGIN_BODY');

        /*
         * Data untuk peta 3D.
         *
         * Dihitung dari $pinStyle yang sama persis dengan pin 2D, lalu diubah ke
         * titik TENGAH pin (pin 2D dipasang dari sudut kiri-atas, dan CSS-nya
         * aspect-ratio:1 sehingga tingginya sama dengan lebarnya). Satu rumus,
         * dua tampilan — tidak mungkin melenceng satu sama lain.
         */
        $peta3d = [];
        foreach ($activeEmployees as $emp) {
            if (!$showUnscannedEmployeesOnMap && !$attendance->contains('employee_active_id', $emp->id)) {
                continue;
            }
            $pos = $emp->pos;
            if (!$pos) {
                continue;
            }
            $sisiPx = ($pos->size ?: 5) * $vhPx;
            $fx = ($pos->left * $vhPx + $sisiPx / 2) / $mapW;
            $fy = ($pos->top * $vhPx + $sisiPx / 2) / $mapH;
            $peta3d[] = [
                'pos' => (string) $pos->pos,
                'nama' => optional($emp->employee)->name ?? 'Operator',
                'npk' => optional($emp->employee)->npk ?? '',
                'hadir' => $attendance->contains('employee_active_id', $emp->id),
                'status' => $line->status_man,
                'd' => round($sisiPx / $mapW, 5),
                // lebar lantai dipatok 10 satuan di sisi JS
                'wx' => round(($fx - 0.5) * 10, 4),
                'wz' => round(($fy - 0.5) * 10 / ($mapW / $mapH), 4),
            ];
        }
    @endphp

    <div class="row g-3 mb-3">
    <div class="col-12 col-xl-6">
    <div class="card h-100 mb-0">
        <div class="card-header">
            <div class="d-flex align-items-center gap-3">
                <span class="ibadge"><i class="ti ti-map-2"></i></span>
                <div><h4 class="card-title">Peta area</h4><p class="card-subtitle">Posisi operator aktif di {{ $line->name }}</p></div>
            </div>
            <div class="d-flex align-items-center gap-3">
                <div class="legend"><span><i class="sh sh-circle" style="--s:13px"></i> Normal</span><span><i class="sh sh-triangle" style="--s:13px"></i> Henkaten</span></div>
                <div class="map-switch" role="group" aria-label="Tampilan peta">
                    <button type="button" data-map-view="2d">2D</button>
                    <button type="button" class="is-on" data-map-view="3d">3D</button>
                </div>
            </div>
        </div>
        <div class="card-body">
            @include('pages.website.partials.line-map-3d', [
                'peta3d' => $peta3d,
                'peta3dGambar' => asset('assets/images/' . $lineMap->photo),
                'peta3dRasio' => round($mapW / $mapH, 5),
            ])
            {{-- tampilan awal 3D; 2D disembunyikan dari awal supaya tidak berkedip --}}
            <div class="line-map" hidden>
                <img src="{{ asset('assets/images/' . $lineMap->photo) }}" class="line-map-img" alt="Denah area {{ $line->name }}" loading="lazy">
                @foreach ($activeEmployees as $emp)
                    @continue(!$showUnscannedEmployeesOnMap && !$attendance->contains('employee_active_id', $emp->id))
                    @php
                        $pinPhoto = $photoMap[$emp->employee_id] ?? optional($emp->employee)->photo;
                        $pinName = optional($emp->employee)->name ?? 'Operator';
                        $pinInitial = collect(explode(' ', $pinName))->take(2)->map(fn($part) => mb_substr($part, 0, 1))->implode('');
                    @endphp
                    <div class="line-map-pin {{ $line->status_man !== 'running' ? 'is-hen' : '' }}" style="{{ $pinStyle($emp->pos) }}" title="{{ $pinName }}">
                        @if ($pinPhoto && is_file(public_path('uploads/doc/' . $pinPhoto)))
                            <img src="{{ asset('uploads/doc/' . $pinPhoto) }}" alt="{{ $pinName }}" loading="lazy">
                        @else
                            <span class="av">{{ strtoupper($pinInitial) }}</span>
                        @endif
                    </div>
                @endforeach
            </div>
        </div>
    </div>
    </div>

    <div class="col-12 col-xl-6 d-grid gap-3">
            <div class="card mb-0">
                <div class="card-header"><h4 class="card-title">Status 4M</h4><span class="text-muted" style="font-size:12px">Klik status untuk mencatat abnormality</span></div>
                <div class="table-responsive">
                    <table class="table"><tbody>
                        @foreach ($modals as $modal)
                            @php
                                $flag = $activeEmployees->isEmpty() && $modal['modalId'] === 'manModal' ? '-flag' : '';
                                $target = '#'.$modal['modalId'].$flag;
                                $shapeClass = ['circle' => 'sh-circle', 'triangle' => 'sh-triangle', 'x' => 'sh-x', 'zzz' => 'sh-zzz'][$modal['shape']] ?? 'sh-zzz';
                                $issue = $histories->first(fn($history) => strtolower(optional($history->henkaten)->{'4M'} ?? '') === strtolower($modal['title']));
                            @endphp
                            <tr>
                                <td style="width:120px"><b>{{ $modal['title'] }}</b></td>
                                <td style="width:180px"><button type="button" class="btn btn-sm btn-light" data-bs-toggle="modal" data-bs-target="{{ $target }}"><i class="sh {{ $shapeClass }}" style="--s:13px"></i><span class="ms-2">{{ $modal['status'] }}</span></button></td>
                                <td class="text-muted">{{ optional($issue?->henkaten)->abnormality ?? '—' }}</td>
                            </tr>
                        @endforeach
                    </tbody></table>
                </div>
            </div>
            <div class="card mb-0">
                <div class="card-header">
                    <div><h4 class="card-title">Man power</h4><p class="card-subtitle">{{ $activeEmployees->count() }} dari {{ $line->total_emp }} pos terisi</p></div>
                    <span class="badge {{ $activeEmployees->count() >= $line->total_emp ? 'bg-light-success' : 'bg-light-warning' }}">{{ max(0, $line->total_emp - $activeEmployees->count()) }} pos kosong</span>
                </div>
                <div class="card-body pt-0" style="max-height:360px;overflow-y:auto">
                    @forelse ($activeEmployees as $emp)
                        @php
                            $shownEmployee = $emp->employee;
                            foreach ($manHenkaten as $man) {
                                if ($man->henkaten->is_done === '1' && $man->employee_before_id == $emp->employee_id && $man->manAfter) $shownEmployee = $man->manAfter;
                            }
                            $shownName = optional($shownEmployee)->name ?? '-';
                            $initials = collect(explode(' ', $shownName))->take(2)->map(fn($part) => mb_substr($part, 0, 1))->implode('');
                            $positionLabel = 'Pos ' . optional($emp->pos)->pos;
                            if ($line->name === 'DSAA01-02' && optional($emp->pos)->pos == '1') $positionLabel = 'HAITO';
                            if ($origin->name === 'ELECTRIC' && substr($line->name, 0, 2) === 'AS' && substr($line->name, 2, 1) !== '0' && optional($emp->pos)->pos == $line->total_emp && $line->total_emp !== 1) $positionLabel = 'LAST MAN';
                            $present = $isBody || $attendance->contains('employee_active_id', $emp->id);
                        @endphp
                        <div class="person">
                            @if (optional($shownEmployee)->photo && is_file(public_path('uploads/doc/' . $shownEmployee->photo)))
                                <img src="{{ asset('uploads/doc/' . $shownEmployee->photo) }}" alt="{{ $shownName }}" class="av" style="object-fit:cover">
                            @else
                                <span class="av">{{ strtoupper($initials) }}</span>
                            @endif
                            <div class="me-auto"><b>{{ $shownName }}</b><small>{{ $positionLabel }} · {{ optional($shownEmployee)->npk }}</small></div>
                            <span class="badge {{ $present ? 'bg-light-success' : 'bg-light-warning' }}">{{ $present ? 'Hadir' : 'Belum scan' }}</span>
                        </div>
                    @empty
                        <div class="empty py-4"><i class="ti ti-users-off"></i><p>Belum ada planning operator.</p><a class="btn btn-primary planning-link" href="{{ route('employeePlanning.index', $origin->id ?? null) }}">Buat planning</a></div>
                    @endforelse

                    <div class="d-flex gap-2 flex-wrap mt-3 pt-3" style="border-top:1px solid var(--c-line)">
                        <span class="badge {{ $activePic ? 'bg-light-success' : 'bg-light-warning' }}">JP: {{ optional(optional($activePic)->employee)->name ?? 'belum diisi' }}</span>
                        <span class="badge {{ $activeMh ? 'bg-light-success' : 'bg-light-warning' }}">MH: {{ optional(optional($activeMh)->employee)->name ?? 'belum diisi' }}</span>
                    </div>
                </div>
            </div>
    </div>
    </div>

    <div class="card mt-3">
            <div class="card-header">
                <div><h4 class="card-title">Abnormality hari ini</h4><p class="card-subtitle">Henkaten dan stop yang masih menunggu penanganan atau approval</p></div>
                <div class="d-flex align-items-center gap-3 flex-wrap">
                    <span class="badge bg-light-secondary">{{ $histories->count() }} kejadian</span>
                    <a class="btn btn-light btn-sm" href="{{ route('history', ['originId' => $line->origin_id, 'line' => $line->id]) }}#history-list">
                        Lihat semua abnormality <i class="ti ti-arrow-right" aria-hidden="true"></i>
                    </a>
                </div>
            </div>
            <div class="card-body">
                <table class="table" id="henkatenHistory" style="width:100%">
                    <thead>
                        <tr>
                            <th>Line Status</th>
                            <th>4M</th>
                            <th>Abnormality</th>
                            <th class="text-center">Time</th>
                            <th class="text-center">Troubleshoot</th>
                            <th>Status</th>
                            <th class="text-center">Detail</th>
                            @if (auth()->user()->role !== 'JP')
                                <th class="text-center">Action</th>
                            @endif
                        </tr>
                    </thead>
                    <tbody style="font-size: 15px">
                        @foreach ($histories as $history)
                            @php
                                /*
                                 * Label di tabel ini memakai satu bahasa: latar nada
                                 * tipis + teks warna semantik. Blok warna penuh
                                 * (bg-warning / bg-danger) menyala sendirian di
                                 * tengah tema yang lain-lainnya kalem.
                                 */
                                $statusColor = [
                                    'running' => 'bg-light-success text-success',
                                    'henkaten' => 'bg-light-warning text-warning',
                                    'stop' => 'bg-light-danger text-danger',
                                    'default' => 'bg-light-secondary',
                                ];
                                $color = $statusColor[$history->henkaten->status] ?? $statusColor['default'];

                                $userRole = auth()->user()->role;
                                $isLeader = $userRole === 'LDR';
                                $isSupervisor = $userRole === 'SPV';
                                $isManager = $userRole === 'MGR';

                                $ldrApproved = $history->ldr !== null;
                                $spvApproved = $history->spv !== null;
                                $mgrApproved = $history->mgr !== null;

                                $currentStatus = $history->status ?? null;
                            @endphp
                            <tr>
                                <td>
                                    <span class="mb-1 badge {{ $color }}">
                                        {{ $history->henkaten->status }}
                                    </span>
                                </td>
                                <td>{{ strtoupper($history->henkaten->{"4M"}) }}</td>
                                <td>{{ $history->henkaten->abnormality }}</td>
                                @php
                                    $mulai = Carbon\Carbon::parse($history->henkaten->date);
                                    $selesai = $history->henkaten->end_date
                                        ? Carbon\Carbon::parse($history->henkaten->end_date)
                                        : null;
                                @endphp
                                {{-- rentang sehari ditulis sebagai satu tanggal: "9 Oct 07:37 - 9 Oct"
                                     cuma mengulang tanggal yang sama dan memaksa kolomnya melebar --}}
                                <td>
                                    {{ $mulai->format('j F Y, H:i:s') }}
                                    @if ($selesai && !$selesai->isSameDay($mulai))
                                        - {{ $selesai->format('j F Y') }}
                                    @endif
                                </td>

                                @if (!$history->henkaten->troubleshoot)
                                    <td class="text-center">
                                        <span class="mb-1 badge bg-light-danger text-danger">Belum ditangani</span>
                                    </td>
                                    <td>
                                        <span class="mb-1 badge bg-light-danger text-danger">
                                            Waiting Troubleshoot
                                        </span>
                                    </td>
                                    <td class="text-center td-aksi">
                                        <button type="button" class="btn-aksi is-lihat view-employee detail"
                                            data-history-id="{{ $history->henkaten->id }}">
                                            <i class="ti ti-search"></i>
                                        </button>
                                        @can('JP')
                                            <button class="btn-aksi is-tangani troubleshoot"
                                                data-history-id="{{ $history->henkaten->id }}">
                                                <i class="ti ti-edit"></i>
                                            </button>
                                            <form
                                                action="{{ route('dashboard.henkaten.destroy', ['id' => $history->henkaten->id]) }}"
                                                method="post" class="delete d-inline-block m-0">
                                                @csrf
                                                @method('DELETE')
                                                <button type="submit" class="btn-aksi is-hapus delete">
                                                    <i class="ti ti-x"></i>
                                                </button>
                                            </form>
                                        @endcan
                                    </td>

                                    @can('LDR')
                                        <td class="text-center td-aksi">
                                            <button class="btn-aksi is-tangani troubleshoot"
                                                data-history-id="{{ $history->henkaten->id }}">
                                                <i class="ti ti-edit"></i>
                                            </button>
                                            <form
                                                action="{{ route('dashboard.henkaten.destroy', ['id' => $history->henkaten->id]) }}"
                                                method="post" class="delete d-inline-block m-0">
                                                @csrf
                                                @method('DELETE')
                                                <button type="submit" class="btn-aksi is-hapus delete">
                                                    <i class="ti ti-x"></i>
                                                </button>
                                            </form>
                                        </td>
                                    @endcan

                                    @can('SPV')
                                        <td class="text-center td-aksi">
                                            <button class="btn-aksi is-menunggu" data-history-id="{{ $history->henkaten->id }}"
                                                disabled>
                                                <i class="ti ti-checks"></i>
                                            </button>
                                        </td>
                                    @endcan

                                    @can('MGR')
                                        <td class="text-center td-aksi">
                                            <button class="btn-aksi is-menunggu" data-history-id="{{ $history->henkaten->id }}"
                                                disabled>
                                                <i class="ti ti-checks"></i>
                                            </button>
                                        </td>
                                    @endcan
                                @else
                                    <td class="text-center">{{ $history->henkaten->troubleshoot->troubleshoot }}</td>
                                    <td>
                                        @if ($history->henkaten->is_done === '0')
                                            @if ($currentStatus === 'Leader')
                                                <span class="mb-1 badge bg-light-warning text-warning">
                                                    Waiting Approval SPV
                                                </span>
                                            @elseif($currentStatus === null)
                                                <span class="mb-1 badge bg-light-warning text-warning">
                                                    Waiting Approval LDR
                                                </span>
                                            @elseif($currentStatus === 'Supervisor')
                                                <span class="mb-1 badge bg-light-warning text-warning">
                                                    Waiting Approval MGR
                                                </span>
                                            @endif
                                        @else
                                            <span class="mb-1 badge bg-light-success text-success">
                                                Done Approval {{ $currentStatus }}
                                            </span>
                                        @endif
                                    </td>
                                    <td class="text-center td-aksi">
                                        <button type="button" class="btn-aksi is-lihat view-employee detail"
                                            data-history-id="{{ $history->henkaten->id }}">
                                            <i class="ti ti-search"></i>
                                        </button>
                                        @can('JP')
                                            <button class="btn-aksi is-tangani troubleshoot"
                                                data-history-id="{{ $history->henkaten->id }}">
                                                <i class="ti ti-edit"></i>
                                            </button>
                                        @endcan
                                    </td>

                                    @if ($isLeader)
                                        @if (!$ldrApproved)
                                            <td class="text-center td-aksi">
                                                <button class="btn-aksi is-menunggu approve"
                                                    data-history-id="{{ $history->henkaten->id }}">
                                                    <span class="rounded-3"><i class="ti ti-checks"></i></span>
                                                </button>
                                            </td>
                                        @else
                                            <td class="text-center td-aksi">
                                                <button class="btn-aksi is-selesai approve"
                                                    data-history-id="{{ $history->henkaten->id }}" disabled>
                                                    <span class="rounded-3"><i class="ti ti-checks"></i></span>
                                                </button>
                                            </td>
                                        @endif
                                    @elseif ($isSupervisor)
                                        @if (!$ldrApproved)
                                            <td class="text-center td-aksi">
                                                <button class="btn-aksi is-menunggu approve"
                                                    data-history-id="{{ $history->henkaten->id }}" disabled>
                                                    <span class="rounded-3"><i class="ti ti-checks"></i></span>
                                                </button>
                                            </td>
                                        @elseif (!$spvApproved)
                                            <td class="text-center td-aksi">
                                                <button class="btn-aksi is-menunggu approve"
                                                    data-history-id="{{ $history->henkaten->id }}">
                                                    <span class="rounded-3"><i class="ti ti-checks"></i></span>
                                                </button>
                                            </td>
                                        @else
                                            <td class="text-center td-aksi">
                                                <button class="btn-aksi is-selesai approve"
                                                    data-history-id="{{ $history->henkaten->id }}" disabled>
                                                    <span class="rounded-3"><i class="ti ti-checks"></i></span>
                                                </button>
                                            </td>
                                        @endif
                                    @elseif ($isManager)
                                        @if (!$ldrApproved)
                                            <td class="text-center td-aksi">
                                                <button class="btn-aksi is-menunggu approve"
                                                    data-history-id="{{ $history->henkaten->id }}" disabled>
                                                    <span class="rounded-3"><i class="ti ti-checks"></i></span>
                                                </button>
                                            </td>
                                        @elseif (!$spvApproved)
                                            <td class="text-center td-aksi">
                                                <button class="btn-aksi is-menunggu approve"
                                                    data-history-id="{{ $history->henkaten->id }}" disabled>
                                                    <span class="rounded-3"><i class="ti ti-checks"></i></span>
                                                </button>
                                            </td>
                                        @elseif (!$mgrApproved)
                                            <td class="text-center td-aksi">
                                                <button class="btn-aksi is-menunggu approve"
                                                    data-history-id="{{ $history->henkaten->id }}">
                                                    <span class="rounded-3"><i class="ti ti-checks"></i></span>
                                                </button>
                                            </td>
                                        @else
                                            <td class="text-center td-aksi">
                                                <button class="btn-aksi is-selesai approve"
                                                    data-history-id="{{ $history->henkaten->id }}" disabled>
                                                    <span class="rounded-3"><i class="ti ti-checks"></i></span>
                                                </button>
                                            </td>
                                        @endif
                                    @endif
                                @endif
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
    </div>

    {{-- Satu set <datalist> untuk seluruh halaman, BUKAN satu per modal: id
         harus unik, dan isinya sama saja karena sumbernya line yang sama. --}}
    @foreach ([
        'part' => 'part_list',
        'pic_quality' => 'pic_quality_list',
        'pic_safety' => 'pic_safety_list',
        'done_by' => 'doneBy_list',
    ] as $kolom => $listId)
        <datalist id="{{ $listId }}">
            @foreach ($saranIsian[$kolom] as $nilai)
                <option value="{{ $nilai }}"></option>
            @endforeach
        </datalist>
    @endforeach

    {{-- =========================
        MODAL TROUBLESHOOT (FIXED: unique IDs + troubleshoot visible + origin per-modal)
    ========================= --}}
    @foreach ($histories as $history)
        @php
            $hid = $history->henkaten->id;
            $accordionId = "accordion-$hid";
            $collapseOneId = "collapseOne-$hid";
            $collapseTwoId = "collapseTwo-$hid";
            $collapseThreeId = "collapseThree-$hid";

            $originId = "origin-troubleshoot-$hid";
            $troubleshootId = "troubleshoot-$hid";

            $needId = "need-$hid";
            $noNeedId = "noNeed-$hid";

            $partId = "part-$hid";
            $picQualityId = "pic_quality-$hid";
            $picSafetyId = "pic_safety-$hid";
            $doneById = "doneBy-$hid";


            $photoId = "photo-$hid";
        @endphp

        {{-- Ditunda sampai diklik: lihat pastikanModal() di bawah. Satu baris
             abnormality membawa tiga modal; pada line tersibuk itu 40 modal
             dan ~5.000 elemen DOM yang dibangun browser padahal jarang dibuka. --}}
        <template class="modal-tunda" data-modal-id="{{ $hid }}Troubleshoot">
        <div class="modal fade modal-lg troubleshootModal" id="{{ $hid }}Troubleshoot" tabindex="-1"
            aria-labelledby="bs-example-modal-xl" style="display: none;" aria-hidden="true">
            <div class="modal-dialog">
                <div class="modal-content">
                    <div class="modal-header d-flex align-items-center">
                        <h4 class="modal-title">Troubleshoot</h4>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>

                    <form action="{{ route('dashboard.troubleshootHenkaten') }}" method="POST"
                        class="mt-3 henkatenTroubleshoot" enctype="multipart/form-data">
                        @csrf
                        @method('POST')

                        <div class="modal-body">
                            <input type="hidden" name="origin" id="{{ $originId }}">
                            <input type="hidden" name="henkaten_id" value="{{ $hid }}">
                            <input type="hidden" name="4M" value="{{ $history->henkaten->{"4M"} }}">
                            <input type="hidden" name="status" value="{{ $history->henkaten->status }}">
                            <input type="hidden" name="line" value="{{ $history->henkaten->line_id }}">

                            {{-- FIX: troubleshoot wajib diisi, jadi tampilkan --}}
                            <div class="form-group mt-3 mb-3 description">
                                <label class="form-label fw-semibold">Troubleshoot</label>
                                <textarea class="form-control" rows="3" name="troubleshoot" id="{{ $troubleshootId }}" required>{{ trim(optional($history->henkaten->troubleshoot)->troubleshoot ?? '') }}</textarea>
                            </div>

                            <div class="accordion accordion-flush position-relative overflow-hidden mt-2"
                                id="{{ $accordionId }}">
                                <div class="row">
                                    <div class="col-12">
                                        <div class="accordion-item">
                                            <h2 class="accordion-header" id="flush-headingOne-{{ $hid }}">
                                                <button
                                                    class="accordion-button collapsed"
                                                    type="button" data-bs-toggle="collapse"
                                                    data-bs-target="#{{ $collapseOneId }}" aria-expanded="false"
                                                    aria-controls="{{ $collapseOneId }}">
                                                    Quality Inspections
                                                </button>
                                            </h2>
                                            <div id="{{ $collapseOneId }}" class="accordion-collapse collapse"
                                                aria-labelledby="flush-headingOne-{{ $hid }}"
                                                data-bs-parent="#{{ $accordionId }}">
                                                <div class="accordion-body px-3 fw-normal">
                                                    {{-- Dua nilai yang saling meniadakan: segmented, sama seperti modal
                                                         henkaten. Judul tengah dilepas — sisanya label rata kiri, jadi
                                                         satu baris di tengah bikin matanya lompat. --}}
                                                    <div class="hk-seksi">
                                                        <span class="hk-label">Abnormality Inspection Report</span>
                                                        <div class="hk-segment hk-segment-netral">
                                                            <label class="hk-pilih">
                                                                <input type="radio" name="inspection" id="{{ $needId }}" value="need" required
                                                                    @checked(optional($history->henkaten->troubleshoot)->inspection_report == 'need')>
                                                                <span>Need</span>
                                                            </label>
                                                            <label class="hk-pilih">
                                                                <input type="radio" name="inspection" id="{{ $noNeedId }}" value="no need"
                                                                    @checked(optional($history->henkaten->troubleshoot)->inspection_report == 'no need')>
                                                                <span>No Need</span>
                                                            </label>
                                                        </div>
                                                    </div>

                                                    <div class="row">
                                                        <div class="col-12">
                                                            <div class="hk-seksi">
                                                                <label class="hk-label" for="{{ $partId }}">Part</label>
                                                                <input type="text" class="form-control" list="part_list" id="{{ $partId }}"
                                                                    name="part" placeholder="Pilih atau ketik part"
                                                                    value="{{ optional($history->henkaten->troubleshoot)->part }}">
                                                            </div>
                                                        </div>

                                                        <div class="col-12">
                                                            <div class="hk-seksi">
                                                                <span class="hk-label">Before Treatment</span>
                                                                <div class="hk-segment hk-segment-nilai">
                                                                    <label class="hk-pilih is-ok">
                                                                        <input type="radio" name="beforeTreatment" value="ok" required
                                                                            @checked(optional($history->henkaten->troubleshoot)->before_treatment == 'ok')>
                                                                        <span><i class="ti ti-check"></i>OK</span>
                                                                    </label>
                                                                    <label class="hk-pilih is-ng">
                                                                        <input type="radio" name="beforeTreatment" value="ng"
                                                                            @checked(optional($history->henkaten->troubleshoot)->before_treatment == 'ng')>
                                                                        <span><i class="ti ti-x"></i>NG</span>
                                                                    </label>
                                                                </div>
                                                            </div>
                                                        </div>

                                                        <div class="col-12">
                                                            <div class="hk-seksi">
                                                                <span class="hk-label">After Treatment</span>
                                                                <div class="hk-segment hk-segment-nilai">
                                                                    <label class="hk-pilih is-ok">
                                                                        <input type="radio" name="afterTreatment" value="ok" required
                                                                            @checked(optional($history->henkaten->troubleshoot)->after_treatment == 'ok')>
                                                                        <span><i class="ti ti-check"></i>OK</span>
                                                                    </label>
                                                                    <label class="hk-pilih is-ng">
                                                                        <input type="radio" name="afterTreatment" value="ng"
                                                                            @checked(optional($history->henkaten->troubleshoot)->after_treatment == 'ng')>
                                                                        <span><i class="ti ti-x"></i>NG</span>
                                                                    </label>
                                                                </div>
                                                            </div>
                                                        </div>

                                                        <div class="col-12">
                                                            <div class="hk-seksi">
                                                                <label class="hk-label" for="{{ $picQualityId }}">PIC</label>
                                                                <input class="form-control" list="pic_quality_list" name="picQuality"
                                                                    placeholder="Input PIC ..." id="{{ $picQualityId }}" required
                                                                    value="{{ optional($history->henkaten->troubleshoot)->pic_quality }}">
                                                            </div>
                                                        </div>
                                                    </div>

                                                </div>
                                            </div>
                                        </div>
                                    </div>

                                    {{-- Safety --}}
                                    <div class="col-12">
                                        <div class="accordion-item">
                                            <h2 class="accordion-header" id="flush-headingThree-{{ $hid }}">
                                                <button
                                                    class="accordion-button collapsed"
                                                    type="button" data-bs-toggle="collapse"
                                                    data-bs-target="#{{ $collapseThreeId }}" aria-expanded="false"
                                                    aria-controls="{{ $collapseThreeId }}">
                                                    Safety
                                                </button>
                                            </h2>
                                            <div id="{{ $collapseThreeId }}" class="accordion-collapse collapse"
                                                aria-labelledby="flush-headingThree-{{ $hid }}"
                                                data-bs-parent="#{{ $accordionId }}">
                                                <div class="accordion-body px-3 fw-normal">
                                                    <div class="row">
                                                        <div class="col-12">
                                                            <div class="hk-seksi">
                                                                <span class="hk-label">Result Check</span>
                                                                <div class="hk-segment hk-segment-nilai">
                                                                    <label class="hk-pilih is-ok">
                                                                        <input type="radio" name="resultCheck" value="ok" required
                                                                            @checked(optional($history->henkaten->troubleshoot)->result_check == 'ok')>
                                                                        <span><i class="ti ti-check"></i>OK</span>
                                                                    </label>
                                                                    <label class="hk-pilih is-ng">
                                                                        <input type="radio" name="resultCheck" value="ng"
                                                                            @checked(optional($history->henkaten->troubleshoot)->result_check == 'ng')>
                                                                        <span><i class="ti ti-x"></i>NG</span>
                                                                    </label>
                                                                </div>
                                                            </div>
                                                        </div>

                                                        <div class="col-12">
                                                            <div class="hk-seksi">
                                                                <label class="hk-label" for="{{ $picSafetyId }}">PIC</label>
                                                                <input class="form-control" list="pic_safety_list" name="picSafety"
                                                                    placeholder="Input PIC ..." id="{{ $picSafetyId }}" required
                                                                    value="{{ optional($history->henkaten->troubleshoot)->pic_safety }}">
                                                            </div>
                                                        </div>
                                                    </div>
                                                </div>
                                            </div>
                                        </div>
                                    </div>

                                    {{-- Man replacement (optional) --}}
                                    <div class="col-12">
                                        <div class="accordion-item">
                                            @if ($history->henkaten->{"4M"} === 'man')
                                                <h2 class="accordion-header" id="flush-headingTwo-{{ $hid }}">
                                                    <button
                                                        class="accordion-button collapsed"
                                                        type="button" data-bs-toggle="collapse"
                                                        data-bs-target="#{{ $collapseTwoId }}" aria-expanded="false"
                                                        aria-controls="{{ $collapseTwoId }}">
                                                        Man Henkaten <small class="text-danger ps-1"> *Jika ada
                                                            perubahan</small>
                                                    </button>
                                                </h2>

                                                <div id="{{ $collapseTwoId }}" class="accordion-collapse collapse"
                                                    aria-labelledby="flush-headingTwo-{{ $hid }}"
                                                    data-bs-parent="#{{ $accordionId }}">
                                                    <div class="accordion-body px-3 fw-normal">
                                                        @foreach ($activeEmployees as $emp)
                                                            <div class="row mt-1">
                                                                <div class="col-lg-1">
                                                                    <label class="form-label fw-semibold"
                                                                        style="color: white">Pos</label>
                                                                    <p
                                                                        class="mt-2 text-center badge bg-danger rounded-pill">
                                                                        Pos {{ $emp->pos->pos }}
                                                                    </p>
                                                                </div>
                                                                <div class="col-lg-5">
                                                                    <div class="mb-4">
                                                                        <label class="form-label fw-semibold">Current
                                                                            Employee</label>
                                                                        <input type="text" class="form-control"
                                                                            placeholder="John"
                                                                            value="{{ $emp->employee->name }}" disabled>
                                                                        <input type="hidden"
                                                                            class="form-control employeeBefore"
                                                                            name="before[]"
                                                                            value="{{ $emp->employee->id }}">
                                                                    </div>
                                                                </div>
                                                                <div class="col-lg-1">
                                                                    <label class="form-label fw-semibold"
                                                                        style="color: white">Last</label>
                                                                    <p class="text-center mt-1">- to -</p>
                                                                </div>
                                                                <div class="col-lg-5">
                                                                    <div class="mb-4">
                                                                        <label class="form-label fw-semibold">Replacement
                                                                            Employee</label>
                                                                        <select
                                                                            class="select2 form-select select2-hidden-accessible employeeReplacement"
                                                                            style="width: 100%; height: 36px"
                                                                            tabindex="-1" aria-hidden="true"
                                                                            name="after[]">
                                                                            <option value="0">Select Employee</option>
                                                                            @foreach ($employees as $employee)
                                                                                <option value="{{ $employee->id }}">
                                                                                    {{ $employee->name }}
                                                                                </option>
                                                                            @endforeach
                                                                        </select>
                                                                    </div>
                                                                </div>
                                                            </div>
                                                        @endforeach

                                                        <div class="row mt-1">
                                                            <div class="col-lg-1">
                                                                <label class="form-label fw-semibold"
                                                                    style="color: white">Pos</label>
                                                                <p class="mt-2 text-center badge bg-dark rounded-pill">PIC
                                                                </p>
                                                            </div>
                                                            <div class="col-lg-5">
                                                                <div class="mb-4">
                                                                    <label class="form-label fw-semibold">Current
                                                                        PIC/JP</label>
                                                                    <input type="text" class="form-control"
                                                                        placeholder="John"
                                                                        value="{{ optional(optional($activePic)->employee)->name }}"
                                                                        disabled>
                                                                    <input type="hidden" class="form-control"
                                                                        name="picBefore"
                                                                        value="{{ optional(optional($activePic)->employee)->id }}">
                                                                </div>
                                                            </div>
                                                            <div class="col-lg-1">
                                                                <label class="form-label fw-semibold"
                                                                    style="color: white">Last</label>
                                                                <p class="text-center mt-1">- to -</p>
                                                            </div>
                                                            <div class="col-lg-5">
                                                                <div class="mb-4">
                                                                    <label class="form-label fw-semibold">Replacement
                                                                        Employee</label>
                                                                    <select
                                                                        class="select2 form-select select2-hidden-accessible employeeReplacement"
                                                                        style="width: 100%; height: 36px" tabindex="-1"
                                                                        aria-hidden="true" name="picAfter">
                                                                        <option value="0">Select Employee</option>
                                                                        @foreach ($employees as $employee)
                                                                            <option value="{{ $employee->id }}">
                                                                                {{ $employee->name }}
                                                                            </option>
                                                                        @endforeach
                                                                    </select>
                                                                </div>
                                                            </div>
                                                        </div>

                                                    </div>
                                                </div>
                                            @endif
                                        </div>
                                    </div>

                                    {{-- Upload --}}
                                    <div class="col-12 mt-4">
                                        <div class="mb-3">
                                            <label for="{{ $photoId }}" class="form-label">Dokumen pendukung
                                                <span class="hk-opsional">opsional</span></label>
                                            <input class="form-control" id="{{ $photoId }}" type="file"
                                                name="photo">
                                        </div>
                                    </div>

                                    {{-- Done By --}}
                                    <div class="col-12 mb-3">
                                        <div class="form-group mt-3 mb-3 description">
                                            <label class="form-label">Done By</label>
                                            <input class="form-control" list="doneBy_list" name="doneBy"
                                                placeholder="Input Name..." id="{{ $doneById }}" required
                                                value="{{ optional($history->henkaten->troubleshoot)->done_by }}">
                                        </div>
                                    </div>

                                </div>
                            </div>
                        </div>

                        <div class="modal-footer hk-footer">
                            <button type="button" class="btn btn-light" data-bs-dismiss="modal">Batal</button>
                            <button type="submit" class="btn btn-primary troubleshootSubmitButton">
                                <span class="spinner-border spinner-border-sm d-none" role="status"
                                    aria-hidden="true"></span>
                                <span class="button-text">Simpan</span>
                            </button>
                        </div>
                    </form>

                </div>
            </div>
        </div>
        </template>
    @endforeach
    {{-- end of modal troubleshoot --}}

    {{-- modal approve --}}
    @foreach ($histories as $history)
        @php $hid = $history->henkaten->id; @endphp
        {{-- Ditunda sampai diklik: lihat pastikanModal() di bawah. Satu baris
             abnormality membawa tiga modal; pada line tersibuk itu 40 modal
             dan ~5.000 elemen DOM yang dibangun browser padahal jarang dibuka. --}}
        <template class="modal-tunda" data-modal-id="{{ $hid }}Approve">
        <div class="modal fade modal-md" id="{{ $hid }}Approve" tabindex="-1"
            aria-labelledby="bs-example-modal-xl" style="display: none;" aria-hidden="true">
            <div class="modal-dialog">
                <div class="modal-content">
                    <div class="modal-header d-flex align-items-center">
                        <h4 class="modal-title">Approval</h4>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>
                    <form action="{{ route('dashboard.troubleshootApproval') }}" method="POST"
                        class="mt-3 henkatenApproval">
                        @csrf
                        @method('POST')
                        <div class="modal-body">
                            <input type="hidden" name="origin" class="origin-hidden">
                            <input type="hidden" name="henkaten_id" value="{{ $hid }}">
                            <input type="hidden" name="line" value="{{ $history->henkaten->line_id }}">
                            <input type="hidden" name="4M" value="{{ $history->henkaten->{"4M"} }}">
                            <input type="hidden" name="status" value="{{ $history->henkaten->status }}">
                            Do you really want to approve?
                        </div>
                        <div class="modal-footer hk-footer">
                            <button type="button" class="btn btn-light" data-bs-dismiss="modal">Batal</button>
                            <button type="submit" class="btn btn-primary approveSubmitButton">
                                <span class="spinner-border spinner-border-sm d-none" role="status"
                                    aria-hidden="true"></span>
                                <span class="button-text">Approve</span>
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
        </template>
    @endforeach
    {{-- end of modal approve --}}

    {{-- modal detail (lengkap seperti sebelumnya) --}}
    @foreach ($histories as $history)
        @php
            $hid = $history->henkaten->id;
            $isHenkaten = $history->henkaten->status === 'henkaten';
            $troubleshoot = $history->henkaten->troubleshoot;
            $detailValue = fn($value) => filled($value) ? strtoupper((string) $value) : '—';
            $tableItem = optional($history->henkaten->henkatenManagement)->henkaten_item;
            $tableNo = optional($history->henkaten->henkatenManagement)->table_no;
        @endphp

        {{-- Ditunda sampai diklik: lihat pastikanModal() di bawah. Satu baris
             abnormality membawa tiga modal; pada line tersibuk itu 40 modal
             dan ~5.000 elemen DOM yang dibangun browser padahal jarang dibuka. --}}
        <template class="modal-tunda" data-modal-id="{{ $hid }}Detail">
        <div class="modal fade line-detail-modal" id="{{ $hid }}Detail" tabindex="-1"
            aria-labelledby="detail-title-{{ $hid }}" aria-hidden="true">
            <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
                <div class="modal-content">
                    <div class="modal-header">
                        <div class="line-detail-heading">
                            <span class="ibadge"><i class="ti ti-file-description"></i></span>
                            <div>
                                <h4 class="modal-title" id="detail-title-{{ $hid }}">Detail abnormality</h4>
                                <p>{{ $line->name }} · {{ \Carbon\Carbon::parse($history->henkaten->date)->translatedFormat('j F Y, H:i') }}</p>
                            </div>
                        </div>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
                    </div>

                    <div class="modal-body">
                        <div class="line-detail-summary">
                            <div class="line-detail-state {{ $isHenkaten ? 'is-henkaten' : 'is-stop' }}">
                                <i class="sh {{ $isHenkaten ? 'sh-triangle' : 'sh-x' }}"></i>
                                <div>
                                    <span>Status line</span>
                                    <strong>{{ strtoupper($history->henkaten->status) }}</strong>
                                </div>
                            </div>
                            <div class="line-detail-fact"><span>4M</span><strong>{{ $detailValue($history->henkaten->{'4M'}) }}</strong></div>
                            <div class="line-detail-fact"><span>Kategori</span><strong>{{ $detailValue($history->henkaten->category) }}</strong></div>
                            <div class="line-detail-fact">
                                <span>Penanganan</span>
                                <strong class="{{ $troubleshoot ? 'text-success' : 'text-warning' }}">{{ $troubleshoot ? 'SUDAH DITANGANI' : 'BELUM DITANGANI' }}</strong>
                            </div>
                        </div>

                        <ul class="nav line-detail-tabs" role="tablist">
                            <li class="nav-item" role="presentation">
                                <button class="nav-link active" data-bs-toggle="tab" data-bs-target="#{{ $hid }}Abnormal"
                                    type="button" role="tab" aria-controls="{{ $hid }}Abnormal" aria-selected="true">
                                    <i class="ti ti-alert-triangle"></i> Abnormality
                                </button>
                            </li>
                            <li class="nav-item" role="presentation">
                                <button class="nav-link" data-bs-toggle="tab" data-bs-target="#{{ $hid }}Trouble"
                                    type="button" role="tab" aria-controls="{{ $hid }}Trouble" aria-selected="false">
                                    <i class="ti ti-tool"></i> Penanganan
                                </button>
                            </li>
                        </ul>

                        <div class="tab-content line-detail-content">
                            <div class="tab-pane fade show active" id="{{ $hid }}Abnormal" role="tabpanel">
                                <div class="line-detail-grid">
                                    <div class="line-detail-field is-wide">
                                        <span>Henkaten table</span>
                                        <strong>{{ $tableItem ? $tableItem . ($tableNo ? ' · Table no. ' . $tableNo : '') : '—' }}</strong>
                                    </div>
                                    <div class="line-detail-field is-wide">
                                        <span>Isi abnormality</span>
                                        <p>{{ $detailValue($history->henkaten->abnormality) }}</p>
                                    </div>
                                    <div class="line-detail-field">
                                        <span>Waktu kejadian</span>
                                        <strong>{{ \Carbon\Carbon::parse($history->henkaten->date)->translatedFormat('j F Y, H:i:s') }}</strong>
                                    </div>
                                    <div class="line-detail-field">
                                        <span>Dokumen pendukung</span>
                                        @if ($history->henkaten->photo)
                                            <a class="btn btn-light-secondary btn-sm line-detail-document" href="{{ asset('uploads/ts_henkaten/' . $history->henkaten->photo) }}" target="_blank" rel="noopener noreferrer">
                                                <i class="ti ti-eye"></i> Lihat dokumen
                                            </a>
                                        @else
                                            <strong class="text-muted">Tidak ada dokumen</strong>
                                        @endif
                                    </div>
                                </div>
                            </div>

                            <div class="tab-pane fade" id="{{ $hid }}Trouble" role="tabpanel">
                                @if (!$troubleshoot)
                                    <div class="line-detail-empty">
                                        <span class="ibadge"><i class="ti ti-tool-off"></i></span>
                                        <div>
                                            <strong>Belum dilakukan penanganan</strong>
                                            <p>Detail troubleshoot akan tampil setelah masalah ditangani.</p>
                                        </div>
                                    </div>
                                @else
                                    <div class="line-detail-grid">
                                        <div class="line-detail-field is-wide"><span>Troubleshoot</span><p>{{ $detailValue($troubleshoot->troubleshoot) }}</p></div>
                                        <div class="line-detail-field"><span>Result check</span><strong>{{ $detailValue($troubleshoot->result_check) }}</strong></div>
                                        <div class="line-detail-field"><span>Inspection report</span><strong>{{ $detailValue($troubleshoot->inspection_report) }}</strong></div>
                                        <div class="line-detail-field"><span>Part</span><strong>{{ $detailValue($troubleshoot->part) }}</strong></div>
                                        <div class="line-detail-field"><span>Done by</span><strong>{{ $detailValue($troubleshoot->done_by) }}</strong></div>
                                        <div class="line-detail-field"><span>Before treatment</span><strong>{{ $detailValue($troubleshoot->before_treatment) }}</strong></div>
                                        <div class="line-detail-field"><span>After treatment</span><strong>{{ $detailValue($troubleshoot->after_treatment) }}</strong></div>
                                        <div class="line-detail-field"><span>PIC safety</span><strong>{{ $detailValue($troubleshoot->pic_safety) }}</strong></div>
                                        <div class="line-detail-field"><span>PIC quality</span><strong>{{ $detailValue($troubleshoot->pic_quality) }}</strong></div>
                                        <div class="line-detail-field"><span>Waktu penanganan</span><strong>{{ \Carbon\Carbon::parse($troubleshoot->created_at)->translatedFormat('j F Y, H:i:s') }}</strong></div>
                                        <div class="line-detail-field">
                                            <span>Dokumen penanganan</span>
                                            @if ($troubleshoot->photo)
                                                <a class="btn btn-light-secondary btn-sm line-detail-document" href="{{ asset('uploads/ts_henkaten/' . $troubleshoot->photo) }}" target="_blank" rel="noopener noreferrer">
                                                    <i class="ti ti-eye"></i> Lihat dokumen
                                                </a>
                                            @else
                                                <strong class="text-muted">Tidak ada dokumen</strong>
                                            @endif
                                        </div>
                                    </div>
                                @endif
                            </div>
                        </div>
                    </div>

                    <div class="modal-footer">
                        <button type="button" class="btn btn-light" data-bs-dismiss="modal">Tutup</button>
                    </div>

                </div>
            </div>
        </div>
        </template>
    @endforeach
    {{-- end of modal detail --}}

    <!-- Status Modal -->
    <div class="modal fade" id="ModalStatus" tabindex="-1" aria-labelledby="exampleModalLabel" aria-hidden="true">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="exampleModalLabel">Change Status</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <div class="align-item-center">
                        <p>Current status is :</p>
                        <div class="card bg-{{ $color_status }} overflow-hidden card-hover">
                            <div class="d-flex">
                                <div class="p-3 ps-4 pt-4 text-center">
                                    <h3 class="text-white mb-0 fs-6 fw-bolder">
                                        {{ $overall_status }}
                                    </h3>
                                </div>
                                <div class="align-self-center me-3 ms-auto">
                                    <h2 class="fs-7 text-success mb-0"></h2>
                                </div>
                                <div class="p-4 bg-{{ $color_status }}">
                                    <h3 class="text-white box mb-0 fw-bolder">
                                        <i class="ti ti-{{ $shape_status }}"></i>
                                    </h3>
                                </div>
                            </div>
                        </div>
                    </div>

                    <form id="statusForm">
                        @if ($overall_status === 'OFF' || $overall_status === 'RUNNING')
                            <div class="form-check mt-3">
                                <input class="form-check-input" type="radio" id="OffSwitch" name="switchStatus"
                                    value="off">
                                <label class="form-check-label" for="OffSwitch">Turn Off</label>
                            </div>
                            <div class="form-check mt-3">
                                <input class="form-check-input" type="radio" id="RunningSwitch" name="switchStatus"
                                    value="running">
                                <label class="form-check-label" for="RunningSwitch">Running</label>
                            </div>
                        @endif
                    </form>

                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
                        @if ($overall_status === 'OFF' || $overall_status === 'RUNNING')
                            <button type="submit" class="btn btn-primary" onclick="submitLineForm()">Save
                                changes</button>
                        @endif
                    </div>
                </div>
            </div>
        </div>
    </div>

    {{-- modal confirmation --}}
    <div class="modal fade" id="confirmationModal" tabindex="-1" aria-labelledby="exampleModalLabel"
        aria-hidden="true">
        <div class="modal-dialog modal-sm">
            <div class="modal-content modal-filled bg-light-warning">
                <div class="modal-header">
                    <h5 class="modal-title" id="exampleModalLabel">Confirm Deletion</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <div class="text-center text-warning">
                        <i class="ti ti-alert-octagon fs-7"></i>
                        <p class="mt-3">
                            Are you sure you want to delete this record?
                        </p>
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
                        <button type="button" class="btn btn-danger" id="confirmDelete">Delete</button>
                    </div>
                </div>
            </div>
        </div>
    </div>
    {{-- end of modal --}}

    {{-- Penggeser waktu. Disisipkan sebagai blok mandiri supaya markup halaman
         ini tidak perlu disetir dari JavaScript. --}}
    @include('pages.website.partials.line-replay', ['line' => $line])
@endsection

@push('scripts')
    <script>
        /*
         * Dipasang lewat jQuery, bukan addEventListener: select2 memicu event
         * change-nya dari jQuery, dan pendengar DOM biasa tidak ikut terpanggil.
         */
        jQuery(function($) {
            $('#lompatLine').on('change', function() {
                if (this.value) window.location.href = this.value;
            });
        });
    </script>
@endpush

{{--
    Dipindahkan ke @push('scripts') supaya dirender di ujung <body>, SESUDAH
    layout memuat jQuery.

    Sebelumnya blok ini berada di luar section, jadi Blade mengeluarkannya
    duluan — sebelum <!DOCTYPE html> — sehingga halaman ini harus memuat
    jQuery-nya sendiri (muatan kedua, ±90 KB) dan doctype-nya terdorong ke
    bawah sampai browser masuk quirks mode.
--}}
@push('scripts')
<script>
    function submitLineForm() {
        const offSwitchChecked = $("#OffSwitch").is(':checked');
        const runningSwitchChecked = $("#RunningSwitch").is(':checked');
        const myid = @json(['id' => $line->id]);

        if (offSwitchChecked || runningSwitchChecked) {
            const formDataVal = offSwitchChecked ? $("#OffSwitch").val() : $("#RunningSwitch").val();

            $.ajax({
                type: 'GET',
                url: "{{ url('dashboard/updateStatus') }}" + "/" + myid.id,
                data: {
                    onOffSwitch: formDataVal
                },
                success: function() {
                    window.location.reload();
                },
                error: function(error) {
                    console.error('Gagal:', error);
                }
            });
        } else {
            alert("Please select an option");
        }
    }

    /*
     * Layout lama memuat toastr; layout sekarang memuat iziToast dan halaman ini
     * tidak ikut diubah. Jadi tiap kali ada flash session, baris pertama di
     * $(document).ready melempar ReferenceError dan SELURUH sisa blok itu tidak
     * pernah jalan — termasuk yang memasang handler tombol Troubleshoot. Itu
     * sebabnya setelah simpan henkaten tombolnya mati sampai halaman di-refresh
     * (refresh = flash sudah habis = tidak ada yang dilempar).
     *
     * Dijaga typeof supaya notifikasi yang gagal tidak akan pernah lagi
     * menjatuhkan hal lain, sama seperti safeSelect2 dan guard DataTable.
     */
    function notif(status, message) {
        if (!message) return;
        if (typeof iziToast === 'undefined') {
            console.warn('iziToast tidak dimuat, notifikasi dilewati:', message);
            return;
        }
        iziToast[status === 'success' ? 'success' : 'error']({
            title: status === 'success' ? 'Berhasil' : 'Gagal',
            message: message,
            position: 'bottomRight',
        });
    }

    $(document).ready(function() {

        // ===== flash session -> notifikasi
        const sessionError = @json(session('error'));
        const sessionSuccess = @json(session('success'));
        const firstError = @json($errors->first());
        if (firstError) notif('error', firstError);
        else if (sessionError) notif('error', sessionError);
        else if (sessionSuccess) notif('success', sessionSuccess);

        // ===== DataTable guard (biar ga error kalau plugin gak ada)
        if ($.fn.DataTable) {
            $('#henkatenHistory').DataTable({
                scrollX: true,
                language: {
                    emptyTable: 'Tidak ada abnormality yang menunggu.',
                    search: 'Cari:',
                    zeroRecords: 'Data tidak ditemukan.'
                },
                columnDefs: [{
                    orderable: false,
                    targets: -1
                }]
            });
        }

        // ===== planned/unplanned disable per modal
        $(document).on('change', '.planned-input', function() {
            const modal = $(this).closest('.modal');
            const val = $(this).val();
            modal.find('.unplanned-input').prop('disabled', val !== '');
        });

        $(document).on('change', '.unplanned-input', function() {
            const modal = $(this).closest('.modal');
            const val = $(this).val();
            modal.find('.planned-input').prop('disabled', val !== '');
        });

        // ===== Select2 GUARD (jangan sampai error kalau select2 belum ada)
        function safeSelect2($el, options) {
            if (!$.fn.select2) return; // select2 belum loaded -> skip, jangan error
            if (!$el.length) return;
            $el.select2(options);
        }

        // init select2 di modal henkaten
        safeSelect2($('#machineModalTableManagement'), {
            dropdownParent: $('#machineModal')
        });
        safeSelect2($('#manModalTableManagement'), {
            dropdownParent: $('#manModal')
        });
        safeSelect2($('#methodModalTableManagement'), {
            dropdownParent: $('#methodModal')
        });
        safeSelect2($('#materialModalTableManagement'), {
            dropdownParent: $('#materialModal')
        });

        safeSelect2($('#machineModalCategory'), {
            dropdownParent: $('#machineModal')
        });
        safeSelect2($('#manModalCategory'), {
            dropdownParent: $('#manModal')
        });
        safeSelect2($('#methodModalCategory'), {
            dropdownParent: $('#methodModal')
        });
        safeSelect2($('#materialModalCategory'), {
            dropdownParent: $('#materialModal')
        });

        /*
         * Modal per-baris abnormality disimpan di dalam <template> dan baru
         * dipasang ke DOM saat tombolnya diklik.
         *
         * Isi <template> tetap ikut terkirim, tapi tidak pernah dibangun jadi
         * elemen: tidak kena style, tidak kena layout. Itu bagian yang mahal di
         * tablet — bukan ukuran berkasnya, yang setelah gzip cuma 47 KB.
         *
         * Diukur di ASIP02 (11 abnormality terbuka): 40 modal, 6.726 elemen.
         */
        function pastikanModal(modalId) {
            const tpl = document.querySelector('template.modal-tunda[data-modal-id="' + modalId + '"]');
            if (!tpl) return; // sudah dipasang sebelumnya

            // disisipkan di posisi aslinya, bukan dipindah ke body, supaya tidak
            // ada aturan CSS yang bergantung pada induknya ikut berubah
            tpl.parentNode.insertBefore(tpl.content, tpl);
            tpl.remove();
        }

        // ===== Bootstrap 5 modal OPEN (tanpa jQuery plugin)
        function openBsModal(modalId) {
            const el = document.getElementById(modalId);
            if (!el) return;
            const instance = bootstrap.Modal.getOrCreateInstance(el);
            instance.show();
        }

        // open troubleshoot modal
        $(document).on('click', '.troubleshoot', function() {
            const historyId = $(this).data('history-id');
            pastikanModal(`${historyId}Troubleshoot`);
            openBsModal(`${historyId}Troubleshoot`);

            const $modal = $(`#${historyId}Troubleshoot`);

            // OK/NG sekarang segmented radio, jadi tidak ada select2 lagi di
            // sini selain pengganti MP
            safeSelect2($modal.find('.employeeReplacement'), {
                dropdownParent: $modal
            });
        });

        // open approve modal
        $(document).on('click', '.approve', function() {
            const historyId = $(this).data('history-id');
            pastikanModal(`${historyId}Approve`);
            openBsModal(`${historyId}Approve`);
        });

        // open detail modal
        $(document).on('click', '.detail', function() {
            const historyId = $(this).data('history-id');
            pastikanModal(`${historyId}Detail`);
            openBsModal(`${historyId}Detail`);
        });

        // ===== set origin per-form
        /*
         * Markup spinner-nya sudah lama ada di ketiga form modal tapi tidak pernah
         * dinyalakan, jadi tombolnya diam saja setelah ditekan. Di jaringan pabrik
         * jeda itu terbaca sebagai "tidak kepencet" dan orang menekan dua kali.
         *
         * Tombol dimatikan SESUDAH form terkirim (setTimeout 0): tombol submit yang
         * disabled saat event submit masih berjalan justru membatalkan
         * pengirimannya.
         */
        function kunciTombolKirim($tombol, teks) {
            setTimeout(function() {
                $tombol.prop('disabled', true)
                    .find('.spinner-border').removeClass('d-none');
                $tombol.find('.button-text').text(teks);
            }, 0);
        }

        function fillOriginInForm($form) {
            const origin = localStorage.getItem('origin_id');
            $form.find('input[name="origin"]').val(origin);
        }

        $('.henkatenForm').on('submit', function() {
            fillOriginInForm($(this));

            kunciTombolKirim($(this).find('.henkatenSubmitButton'), 'Menyimpan...');
            return true;
        });

        // delegasi: form ini baru ada setelah modalnya dipasang dari <template>
        $(document).on('submit', '.henkatenTroubleshoot', function() {
            fillOriginInForm($(this));
            kunciTombolKirim($(this).find('.troubleshootSubmitButton'), 'Menyimpan...');
            return true;
        });

        // delegasi: form ini baru ada setelah modalnya dipasang dari <template>
        $(document).on('submit', '.henkatenApproval', function() {
            fillOriginInForm($(this));
            kunciTombolKirim($(this).find('.approveSubmitButton'), 'Memproses...');
            return true;
        });

        // delete confirm
        let deleteForm;
        $(document).on('click', 'form.delete button.delete, form.delete', function(event) {
            // biar ga salah tangkap klik form, lebih aman tangkap button saja:
        });

        $('.delete').on('click', function(event) {
            event.preventDefault();
            deleteForm = $(this).closest('form');
            openBsModal('confirmationModal');
        });

        $('#confirmDelete').on('click', function() {
            if (deleteForm) deleteForm.submit();
        });

        /*
         * Panel "pernah terjadi di line ini": menyaring daftar sesuai ketikan,
         * dan klik salah satunya menyalin teksnya ke textarea. Buka-tutupnya
         * diurus <details> sendiri, jadi di sini cuma soal isi.
         */
        $('.hk-ulang-item').on('click', function() {
            const $panel = $(this).closest('.hk-ulang');
            $panel.siblings('textarea').val($(this).data('teks')).trigger('input').focus();
            $panel.prop('open', false);
        });

        $('.hk-ulang').siblings('textarea').on('input', function() {
            const cari = this.value.trim().toLowerCase();
            const $panel = $(this).siblings('.hk-ulang');
            let cocok = 0;

            $panel.find('.hk-ulang-item').each(function() {
                const ada = !cari || String($(this).data('teks')).toLowerCase().includes(cari);
                $(this).toggleClass('d-none', !ada);
                cocok += ada ? 1 : 0;
            });

            $panel.find('.hk-ulang-jumlah').text(cocok);
            $panel.find('.hk-ulang-kosong').toggleClass('d-none', cocok > 0);
            // dibuka sendiri hanya kalau ketikannya benar-benar menyentuh sesuatu
            if (cari.length >= 3 && cocok > 0) $panel.prop('open', true);
        });

    });
</script>
@endpush
