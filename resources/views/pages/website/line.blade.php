@extends('layouts.root.main')

@section('main')
    @php
        $statusMappings = [
            'running' => ['priority' => 1, 'overall' => 'RUNNING', 'shape' => 'circle', 'color' => 'success'],
            'henkaten' => ['priority' => 2, 'overall' => 'HENKATEN', 'shape' => 'triangle', 'color' => 'warning'],
            'stop' => ['priority' => 3, 'overall' => 'STOP', 'shape' => 'x', 'color' => 'danger'],
            'off' => ['priority' => 0, 'overall' => 'OFF', 'shape' => 'zzz', 'color' => 'dark'],
        ];

        $worstPriority = -1;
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
        @php $isManModal = $modal['modalId'] === 'manModal'; @endphp
        <div class="modal fade" id="{{ $modal['modalId'] }}" tabindex="-1" aria-label="{{ $modal['modalTitle'] }}"
            style="display: none;" aria-hidden="true">
            @if ($isManModal)
                <div class="modal-dialog modal-dialog-centered {{ $activeEmployees->isEmpty() ? '' : 'd-none' }}" data-man-no-planning>
                    <div class="modal-content">
                        <div class="modal-body text-center p-4">
                            <i class="ti ti-calendar-exclamation text-warning fs-8" aria-hidden="true"></i>
                            <h4 class="fw-bold mt-3 mb-2">Isi planning MP terlebih dahulu</h4>
                            <p class="text-muted mb-4">Belum ada operator terjadwal di {{ $line->name }} untuk shift ini.</p>
                            <div class="d-flex justify-content-center gap-2 flex-wrap">
                                @if ($activeEmployees->isEmpty())
                                    <button type="button" class="btn btn-light" data-bs-dismiss="modal">Tutup</button>
                                @else
                                    <button type="button" class="btn btn-light" data-man-change-time>Ubah waktu</button>
                                @endif
                                <a class="btn btn-primary" href="{{ route('employeePlanning.index', $line->origin_id) }}">Buat planning MP</a>
                            </div>
                        </div>
                    </div>
                </div>
            @endif
            @unless ($isManModal && $activeEmployees->isEmpty())
            <div class="modal-dialog modal-lg {{ strtolower($modal['title']) === 'man' ? 'modal-dialog-scrollable' : '' }}">
                <div class="modal-content">
                    <div class="modal-header d-flex align-items-center">
                        <h4 class="modal-title" id="myLargeModalLabel">
                            {{ strtolower($modal['title']) === 'man' ? 'Buat Henkaten MAN' : $modal['modalTitle'] }}
                        </h4>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>
                    <form class="mt-3 henkatenForm" action="{{ route('dashboard.storeHenkaten') }}" method="POST"
                        enctype="multipart/form-data" data-draft="new:{{ $origin->id }}:{{ $line->id }}:{{ strtolower($modal['title']) }}">
                        @csrf
                        @method('POST')
                        <div class="modal-body">
                            <input type="hidden" name="origin" class="origin-hidden">
                            @if (strtolower($modal['title']) === 'man')<div class="hk-grid hk-man-grid">@endif
                            {{-- Status: dua pilihan yang saling meniadakan, jadi segmented —
                                 bukan dua tombol lepas yang tidak kelihatan mana yang terpilih. --}}
                            <div class="hk-seksi {{ strtolower($modal['title']) === 'man' ? 'mt-0' : '' }}">
                                <span class="hk-label">Status</span>
                                <div class="hk-segment hk-segment-status statusRadio">
                                    <label class="hk-pilih is-henkaten">
                                        <input type="radio" id="{{ $modal['modalId'] }}HenkatenRadio"
                                            class="other-radio" name="status" value="henkaten"
                                            @if (strtolower($modal['title']) === 'man') @checked(old('status', 'henkaten') === 'henkaten') required @endif>
                                        <span><i class="ti ti-alert-triangle"></i>HENKATEN</span>
                                    </label>
                                    <label class="hk-pilih is-stop">
                                        <input type="radio" id="{{ $modal['modalId'] }}StopRadio"
                                            class="other-radio" name="status" value="stop"
                                            @if (strtolower($modal['title']) === 'man') @checked(old('status') === 'stop') @endif>
                                        <span><i class="ti ti-player-stop"></i>STOP</span>
                                    </label>
                                </div>
                            </div>

                            <input type="hidden" name="type" value="{{ strtolower($modal['title']) }}">
                            <input type="hidden" name="line" value="{{ $line->id }}">

                            {{-- Tab bawaan Bootstrap dibiarkan mengatur buka-tutup panelnya;
                                 yang diganti hanya tampilannya, supaya tidak ada mekanisme
                                 tab kedua yang harus dirawat. --}}
                            @if (strtolower($modal['title']) === 'man')
                            <div class="hk-seksi mt-0">
                                <span class="hk-label">Periode</span>
                                <div class="hk-segment hk-segment-netral">
                                    @foreach (['planned' => 'Planned', 'unplanned' => 'Unplanned'] as $value => $label)
                                        <label class="hk-pilih"><input type="radio" name="period_type" value="{{ $value }}" @checked(old('period_type', 'unplanned') === $value) required><span>{{ $label }}</span></label>
                                    @endforeach
                                </div>
                            </div>
                            </div>
                            <div class="hk-seksi">
                                <div class="hk-grid hk-man-grid">
                                    <div><label class="hk-label" for="man-start">Mulai (WIB)</label><input id="man-start" type="datetime-local" name="starts_at" class="form-control" value="{{ old('starts_at', now()->format('Y-m-d\TH:i')) }}" required></div>
                                    <div><label class="hk-label" for="man-end">Selesai otomatis (WIB)</label><input id="man-end" type="datetime-local" name="expected_end_at" class="form-control" value="{{ old('expected_end_at') }}" required></div>
                                </div>
                                <small class="text-muted d-block mt-2" data-man-duration aria-live="polite"></small>
                            </div>
                            @else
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
                            @endif

                            <div class="hk-seksi">
                                <span class="hk-label">Rincian</span>
                                <div class="hk-grid">
                            <div class="form-group pic-form">
                                <label class="form-label mb-2 fw-semibold" for="{{ $modal['modalId'] }}Category">Category</label>
                                <select class="select2 form-control select2-hidden-accessible category"
                                    style="width: 100%" tabindex="-1" aria-hidden="true"
                                    id="{{ $modal['modalId'] }}Category" name="category[]" multiple required
                                    data-placeholder="Pilih satu atau beberapa kategori" data-close-on-select="true">
                                    @foreach (\App\Models\Henkaten::CATEGORIES as $category)
                                        <option value="{{ $category }}">{{ $category }}</option>
                                    @endforeach
                                </select>
                            </div>

                            <div class="form-group pic-form">
                                <label class="form-label mb-2 fw-semibold" for="{{ $modal['modalId'] }}TableManagement">Henkaten Table No.</label>
                                <select class="select2 form-control select2-hidden-accessible hanketenManagement"
                                    style="width: 100%" tabindex="-1" aria-hidden="true"
                                    id="{{ $modal['modalId'] }}TableManagement" name="henkatenManagement[]" multiple required
                                    data-placeholder="Pilih satu atau beberapa tabel" data-close-on-select="true">
                                    @foreach ($henkatenManagements as $henkaten)
                                        <option value="{{ $henkaten->id }}">{{ $henkaten->table_no ? $henkaten->table_no.' · ' : '' }}{{ $henkaten->henkaten_item }}</option>
                                    @endforeach
                                </select>
                            </div>

                                </div>
                                @if (strtolower($modal['title']) === 'machine')
                                    <div class="form-group mt-3">
                                        <label class="form-label mb-2 fw-semibold" for="machineModalMachine">Mesin <span class="hk-opsional">opsional</span></label>
                                        <select class="select2 form-control" name="machine_id" id="machineModalMachine" style="width:100%" data-placeholder="Pilih mesin (opsional)">
                                            <option value="">Tanpa memilih mesin</option>
                                            @foreach (($machines ?? collect()) as $machine)
                                                <option value="{{ $machine->id }}">{{ $machine->code }} · {{ $machine->name }}</option>
                                            @endforeach
                                        </select>
                                        <small class="text-muted d-block mt-1">Boleh dikosongkan. Pilih mesin jika sudah terdaftar di Master Mesin.</small>
                                    </div>
                                @endif

                                <div class="form-group mt-3 description">
                                    <label class="form-label mb-2 fw-semibold"
                                        for="{{ $modal['modalId'] }}Abnormality">{{ strtolower($modal['title']) === 'man' ? 'Konten Henkaten' : 'Henkaten / Abnormality Content' }}</label>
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
                                        name="photo" data-henkaten-photo>
                                </div>
                            </div>
                            @if (strtolower($modal['title']) === 'man')
                                @include('pages.website.partials.man-create-fields')
                            @endif
                        </div>

                        {{-- Batal di kiri dan netral: tombol merah membaca sebagai
                             "hapus", padahal ini cuma menutup modal. --}}
                        <div class="modal-footer hk-footer">
                            <button type="button" class="btn btn-light" data-bs-dismiss="modal">Batal</button>
                            <button type="submit" class="btn btn-primary henkatenSubmitButton"
                                id="{{ $modal['modalId'] }}Submit">
                                <span class="spinner-border spinner-border-sm d-none" id="{{ $modal['modalId'] }}Spinner"
                                    role="status" aria-hidden="true"></span>
                                <span class="button-text">{{ strtolower($modal['title']) === 'man' ? 'Simpan Henkaten' : 'Simpan' }}</span>
                            </button>
                        </div>
                    </form>
                </div>
            </div>
            @endunless
        </div>
    @endforeach
    {{-- end of modal --}}

    @php $lineShifts = $activeEmployees->pluck('shift')->filter()->unique('id'); @endphp
    <div class="toolbar">
        <div class="me-auto">
            <div class="d-flex align-items-center flex-wrap gap-2">
                <h1>{{ $line->name }}</h1>
                @unless ($line->is_active)<span class="badge bg-light-secondary">Nonaktif</span>@endunless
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
    <section class="line-overview">
    <div class="overall {{ $overallClass }}">
        <div class="bigstate"><i class="sh sh-{{ $shape_status }}"></i><div><div class="d-label">Status line</div><div class="overall-badge">{{ $overall_status }}</div></div></div>
        <div class="ms-auto d-facts"><div><div class="d-label">Operator</div><b>{{ $activeEmployees->count() }}</b></div><div><div class="d-label">Case Open</div><b>{{ $pendingHistoryCount }}</b></div></div>
    </div>

        <div class="shift-timeline" id="shiftTimeline" data-zone="{{ config('app.timezone') }}"
            @if ($trialFrame ?? false) data-trial-line="{{ $line->id }}"
            @else data-url="{{ route('line.replay.timeline', $line->id) }}" @endif>
            <div class="st-heading">
                <h2>Timeline shift <small data-period></small></h2>
                <div class="st-totals"></div>
            </div>
            <div class="st-track" role="group" aria-label="Perubahan status line" hidden></div>
            <div class="st-controls" hidden>
                <button type="button" class="btn btn-sm btn-light" aria-label="Periode sebelumnya"><i class="ti ti-chevron-left"></i></button>
                <span></span>
                <button type="button" class="btn btn-sm btn-light" aria-label="Periode berikutnya"><i class="ti ti-chevron-right"></i></button>
            </div>
            <div class="st-info" aria-live="polite" hidden></div>
            <div class="st-note" role="status">Memuat riwayat status…</div>
        </div>
    </section>

    @php
        $mapPath = public_path('assets/images/' . $lineMap->photo);
        // ?arah=0..3: arah pandang peta ISO (tombol putar mengambil halaman ini dengan arah lain)
        $petaArah = max(0, min(3, (int) request('arah', 0)));
        $petaLayout = \App\Services\LineMapLayout::forPhoto($lineMap->photo, $petaArah);
        $machineMarkers = \App\Services\MachineMap::markers($line, $petaLayout, $mapMachines ?? collect(), $histories->map->henkaten);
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
        $manAfterMap = $manHenkaten->filter(fn($man) => $man->manAfter)->pluck('manAfter', 'employee_before_id')->all();
        $replacementPic = $manHenkaten->last(fn ($man) => $man->pic_after_id && $man->pic_before_id === $activePic?->employee_id)?->picAfter;
        $isBody = $origin->id === env('ORIGIN_BODY');

        /*
         * Data untuk peta isometrik.
         *
         * Dihitung dari $pinStyle yang sama persis dengan pin 2D, lalu diubah ke
         * titik TENGAH pin (pin 2D dipasang dari sudut kiri-atas, dan CSS-nya
         * aspect-ratio:1 sehingga tingginya sama dengan lebarnya). Satu rumus,
         * dua tampilan — tidak mungkin melenceng satu sama lain.
         */
        $petaIso = [];
        foreach ($activeEmployees as $emp) {
            if ((($manBorrowed ?? collect())->has($emp->employee_id) && !isset($manAfterMap[$emp->employee_id])) ||
                (!$showUnscannedEmployeesOnMap && !$attendance->contains('employee_active_id', $emp->id) && !isset($manAfterMap[$emp->employee_id]))) {
                continue;
            }
            $pos = $emp->pos;
            if (!$pos) {
                continue;
            }
            $sisiPx = ($pos->size ?: 5) * $vhPx;
            /*
             * Patung ISO seragam semua, jadi kartu "siapa ini" yang mengenali orangnya.
             * Nama, NPK, dan fotonya dari orang yang SEKARANG di pos itu — sama dengan
             * daftar man power, supaya kartu dan daftar tidak menyebut dua orang berbeda
             * setelah henkaten man selesai.
             */
            $isoOrang = $manAfterMap[$emp->employee_id] ?? $emp->employee;
            $isoFoto = optional($isoOrang)->photo;
            $petaIso[] = [
                'pos' => (string) $pos->pos,
                'nama' => optional($isoOrang)->name ?? 'Operator',
                'npk' => optional($isoOrang)->npk ?? '',
                'foto' => $isoFoto && is_file(public_path('uploads/doc/'.$isoFoto)) ? asset('uploads/doc/'.$isoFoto) : '',
                // sama dengan daftar man power: origin BODY tidak memakai scan
                'hadir' => $isBody || isset($manAfterMap[$emp->employee_id]) || $attendance->contains('employee_active_id', $emp->id),
                'status' => $line->status_man,
                'fx' => round(($pos->left * $vhPx + $sisiPx / 2) / $mapW, 5),
                'fy' => round(($pos->top * $vhPx + $sisiPx / 2) / $mapH, 5),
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
                    <button type="button" class="{{ $petaLayout ? '' : 'is-on' }}" data-map-view="2d">Denah</button>
                    <button type="button" class="{{ $petaLayout ? 'is-on' : '' }}" data-map-view="iso"
                        @disabled(!$petaLayout) title="{{ $petaLayout ? 'Denah isometrik' : 'Model ISO belum tersedia untuk gambar ini' }}">Iso</button>
                </div>
            </div>
        </div>
        <div class="card-body" id="lineMachineMap" data-machine-paused="false"
            data-state-url="{{ route('machines.map-state', $line) }}" data-stream-url="{{ route('dashboard.stream', $origin->id) }}"
            data-version="{{ $machineMapVersion ?? '0' }}" data-trial="{{ auth()->user()?->isTrial() ? '1' : '0' }}">
            @include('pages.website.partials.line-map-iso', [
                'petaIso' => $petaIso,
                'petaLayout' => $petaLayout,
                'petaArah' => $petaArah,
                'petaGambar' => is_file($mapPath) ? asset('assets/images/' . $lineMap->photo) : null,
                'petaMesin' => collect($machineMarkers)->keyBy('object_id'),
            ])
            <div class="line-map" @if ($petaLayout) hidden @endif>
                <img src="{{ asset('assets/images/' . $lineMap->photo) }}" class="line-map-img" alt="Denah area {{ $line->name }}" loading="lazy">
                <div class="machine-map-layer" aria-label="Mesin pada denah">
                    @foreach ($machineMarkers as $marker)
                        @php [$x0, $y0, $x1, $y1] = $marker['bounds']; @endphp
                        <a class="machine-map-pin" href="{{ $marker['url'] }}" data-machine-id="{{ $marker['id'] }}"
                            data-machine-status="{{ $marker['status'] }}" data-machine-alert="{{ $marker['open_count'] ? '1' : '0' }}"
                            aria-label="{{ $marker['label'] }}" title="{{ $marker['label'] }}"
                            style="left:{{ $x0 * 100 }}%;top:{{ $y0 * 100 }}%;width:{{ ($x1 - $x0) * 100 }}%;height:{{ ($y1 - $y0) * 100 }}%"><span>{{ $marker['code'] }}</span></a>
                    @endforeach
                </div>
                @foreach ($activeEmployees as $emp)
                    @continue((($manBorrowed ?? collect())->has($emp->employee_id) && !isset($manAfterMap[$emp->employee_id])) || (!$showUnscannedEmployeesOnMap && !$attendance->contains('employee_active_id', $emp->id) && !isset($manAfterMap[$emp->employee_id])))
                    @php
                        $pinEmployee = $manAfterMap[$emp->employee_id] ?? $emp->employee;
                        $pinPhoto = optional($pinEmployee)->photo;
                        $pinName = optional($pinEmployee)->name ?? 'Operator';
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
            <div class="machine-map-controls" @if (!$petaLayout) hidden @endif>
                <small class="text-muted">Mesin berkedip: kasus belum selesai. Kuning = Henkaten, merah = Stop. Hijau diam = sudah ditangani, bertahan sampai shift berganti. <span id="machineMapSync" role="status"></span></small>
                <button type="button" class="btn btn-light btn-sm" id="machineMapMotion" aria-pressed="false">Jeda kedip</button>
            </div>
            <script type="application/json" id="machineMapInitial">@json($machineMarkers)</script>
        </div>
    </div>
    </div>

    <div class="col-12 col-xl-6 d-grid gap-3">
            <div class="card mb-0">
                <div class="card-header gap-2 flex-wrap">
                    <h4 class="card-title">Status 4M</h4>
                    <a class="btn btn-light replay-link" href="#lineReplay"><i class="ti ti-history" aria-hidden="true"></i> Putar ulang</a>
                </div>
                <div class="table-responsive">
                    <table class="table"><tbody>
                        @foreach ($modals as $modal)
                            @php
                                $target = '#'.$modal['modalId'];
                                $shapeClass = ['circle' => 'sh-circle', 'triangle' => 'sh-triangle', 'x' => 'sh-x', 'zzz' => 'sh-zzz'][$modal['shape']] ?? 'sh-zzz';
                                $nada = ['success' => 'ok', 'warning' => 'warn', 'danger' => 'ng'][$modal['color']] ?? 'off';
                                $issues = $histories->filter(fn($history) => strtolower(optional($history->henkaten)->{'4M'} ?? '') === strtolower($modal['title']));
                                $issue = $issues->first(fn($history) => $history->henkaten->is_done === '0') ?? $issues->first();
                            @endphp
                            <tr>
                                <td style="width:110px"><b>{{ $modal['title'] }}</b></td>
                                {{-- Chip berwarna, bukan tombol abu-abu: sebelumnya satu-satunya
                                     yang berwarna cuma ikon 13px, jadi baris yang bermasalah
                                     terbaca senetral baris yang normal. --}}
                                <td style="width:170px">
                                    <button type="button" class="st4m is-{{ $nada }}" data-bs-toggle="modal"
                                        data-bs-target="{{ $target }}"
                                        @disabled(!$line->is_active)
                                        title="Catat abnormality {{ $modal['title'] }}">
                                        <i class="sh {{ $shapeClass }}"></i>
                                        <span>{{ $modal['status'] }}</span>
                                    </button>
                                </td>
                                <td class="text-muted">
                                    {{ optional($issue?->henkaten)->abnormality ?? '—' }}
                                    @if ($issue?->henkaten->is_done === '1' && !$issue->henkaten->manPeriod)
                                        <small class="d-block">Selesai · tetap ditampilkan sampai akhir shift</small>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody></table>
                </div>
            </div>
            @foreach ($histories->map->henkaten->filter(fn ($incident) => $incident->manPeriod?->isOpenAt(now())) as $incident)
                @php $period = $incident->manPeriod; @endphp
                <div class="card mb-0" data-man-refresh-in="{{ max(0, ($period->starts_at->isFuture() ? $period->starts_at : $period->expected_end_at)->timestamp - now()->timestamp) }}">
                    <div class="card-body">
                        <div class="d-flex justify-content-between align-items-center gap-2 flex-wrap mb-2">
                            <div><h4 class="card-title">Periode Henkaten MAN</h4><small class="text-muted">{{ $incident->case_number }}</small></div>
                            <span class="badge bg-light-{{ $period->starts_at->isFuture() ? 'info' : 'warning' }}">{{ $period->starts_at->isFuture() ? 'Terjadwal' : 'Berlangsung' }}</span>
                        </div>
                        <div class="hk-grid">
                            <div><span class="hk-label">Mulai</span>{{ $period->starts_at->format('d/m/Y H:i') }} WIB</div>
                            <div><span class="hk-label">Selesai otomatis</span>{{ $period->expected_end_at->format('d/m/Y H:i') }} WIB</div>
                        </div>
                        <div class="d-flex justify-content-end align-items-center flex-wrap gap-2 mt-3">
                            @if ($period->parent_id)
                                <a href="{{ route('henkaten.show', $period->parent_id) }}" class="btn btn-light btn-sm">Lihat kasus utama</a>
                            @elseif (auth()->user()->can('JP') || auth()->user()->can('LDR'))
                                <button class="btn btn-light" type="button" data-bs-toggle="collapse" data-bs-target="#extendMan-{{ $incident->id }}" aria-expanded="false" aria-controls="extendMan-{{ $incident->id }}">Perpanjang</button>
                                @unless ($period->starts_at->isFuture())
                                    <form method="POST" action="{{ route('dashboard.man.end', $incident->id) }}">
                                        @csrf
                                        <button class="btn btn-primary" type="submit">{{ $incident->operatorReplacements->isNotEmpty() ? 'Akhiri backup' : 'Akhiri Henkaten' }}</button>
                                    </form>
                                @endunless
                            @endif
                        </div>
                        @if (!$period->parent_id && (auth()->user()->can('JP') || auth()->user()->can('LDR')))
                            <div class="collapse" id="extendMan-{{ $incident->id }}" data-man-extend>
                                <form class="mt-3 pt-3 border-top" method="POST" action="{{ route('dashboard.man.extend', $incident->id) }}">
                                    @csrf
                                    <label class="hk-label" for="newManEnd-{{ $incident->id }}">Waktu selesai baru (WIB)</label>
                                    <div class="d-flex gap-2 flex-wrap">
                                        <input id="newManEnd-{{ $incident->id }}" class="form-control flex-grow-1 w-auto" type="datetime-local" name="expected_end_at"
                                            min="{{ $period->expected_end_at->copy()->addMinute()->format('Y-m-d\TH:i') }}" required>
                                        <button type="submit" class="btn btn-primary">Simpan</button>
                                    </div>
                                </form>
                            </div>
                        @endif
                    </div>
                </div>
            @endforeach
            <div class="card mb-0">
                <div class="card-header">
                    @php $filledPositions = $activeEmployees->reject(fn ($emp) => ($manBorrowed ?? collect())->has($emp->employee_id) && !isset($manAfterMap[$emp->employee_id]))->count(); @endphp
                    <div><h4 class="card-title">Man power</h4><p class="card-subtitle">{{ $filledPositions }} dari {{ $line->total_emp }} pos terisi</p></div>
                    <span class="badge {{ $filledPositions >= $line->total_emp ? 'bg-light-success' : 'bg-light-warning' }}">{{ max(0, $line->total_emp - $filledPositions) }} pos kosong</span>
                </div>
                <div class="card-body pt-0" style="max-height:360px;overflow-y:auto">
                    @forelse ($activeEmployees as $emp)
                        @php
                            $shownEmployee = $manAfterMap[$emp->employee_id] ?? $emp->employee;
                            $shownName = optional($shownEmployee)->name ?? '-';
                            $initials = collect(explode(' ', $shownName))->take(2)->map(fn($part) => mb_substr($part, 0, 1))->implode('');
                            $positionLabel = 'Pos ' . optional($emp->pos)->pos;
                            if ($line->name === 'DSAA01-02' && optional($emp->pos)->pos == '1') $positionLabel = 'HAITO';
                            if ($origin->name === 'ELECTRIC' && substr($line->name, 0, 2) === 'AS' && substr($line->name, 2, 1) !== '0' && optional($emp->pos)->pos == $line->total_emp && $line->total_emp !== 1) $positionLabel = 'LAST MAN';
                            $borrowed = isset($manAfterMap[$emp->employee_id]) ? null : ($manBorrowed ?? collect())->get($emp->employee_id);
                            $present = $isBody || isset($manAfterMap[$emp->employee_id]) || $attendance->contains('employee_active_id', $emp->id);
                        @endphp
                        <div class="person">
                            @if (optional($shownEmployee)->photo && is_file(public_path('uploads/doc/' . $shownEmployee->photo)))
                                <img src="{{ asset('uploads/doc/' . $shownEmployee->photo) }}" alt="{{ $shownName }}" class="av" style="object-fit:cover">
                            @else
                                <span class="av">{{ strtoupper($initials) }}</span>
                            @endif
                            <div class="me-auto"><b>{{ $shownName }}</b><small>{{ $positionLabel }} · {{ optional($shownEmployee)->npk }}</small></div>
                            @if ($borrowed)
                                <span class="badge bg-light-warning">Backup · {{ $borrowed->henkaten->line->name }}</span>
                            @else
                                <span class="badge {{ $present ? 'bg-light-success' : 'bg-light-warning' }}">{{ $present ? 'Hadir' : 'Belum scan' }}</span>
                            @endif
                        </div>
                    @empty
                        <div class="empty py-4"><i class="ti ti-users-off"></i><p>Belum ada planning operator.</p><a class="btn btn-primary planning-link" href="{{ route('employeePlanning.index', $origin->id ?? null) }}">Buat planning</a></div>
                    @endforelse

                    <div class="d-flex gap-2 flex-wrap mt-3 pt-3" style="border-top:1px solid var(--c-line)">
                        <span class="badge {{ $activePic ? 'bg-light-success' : 'bg-light-warning' }}">JP: {{ $replacementPic?->name ?? $activePic?->employee?->name ?? 'belum diisi' }}</span>
                        <span class="badge {{ $activeMh ? 'bg-light-success' : 'bg-light-warning' }}">MH: {{ optional(optional($activeMh)->employee)->name ?? 'belum diisi' }}</span>
                    </div>
                </div>
            </div>
    </div>
    </div>

    <div class="card mt-3">
            <div class="card-header">
                <div><h4 class="card-title">Abnormality line</h4><p class="card-subtitle">Problem terbuka dan kejadian yang selesai pada shift ini. Yang selesai tetap tampil sampai akhir shift.</p></div>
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
                            <th>Status kejadian</th>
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
                                <td>
                                    @if ($history->henkaten->case_number)<div class="small fw-bold mb-1">{{ $history->henkaten->case_number }}</div>@endif
                                    {{ $history->henkaten->abnormality }}
                                    @if ($history->henkaten->machine_label)<small class="d-block text-muted mt-1">{{ $history->henkaten->machine_label }}</small>@endif
                                </td>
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
                                            @if ($history->henkaten->manPeriod && !$ldrApproved)
                                                <span class="mb-1 badge bg-light-warning text-warning">Waiting Approval LDR</span>
                                            @elseif ($currentStatus === 'Leader')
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
                                        @elseif ($history->henkaten->manPeriod?->isOpenAt(now()))
                                            <span class="mb-1 badge bg-light-warning">{{ $history->henkaten->manPeriod->starts_at->isFuture() ? 'Terjadwal' : 'Periode berlangsung' }}</span>
                                        @else
                                            <span class="mb-1 badge bg-light-success text-success">
                                                Selesai
                                            </span>
                                        @endif
                                    </td>
                                    <td class="text-center td-aksi">
                                        <button type="button" class="btn-aksi is-lihat view-employee detail"
                                            data-history-id="{{ $history->henkaten->id }}">
                                            <i class="ti ti-search"></i>
                                        </button>
                                        @can('JP')
                                            @if ($history->henkaten->is_done === '0')
                                                <button class="btn-aksi is-tangani troubleshoot"
                                                    data-history-id="{{ $history->henkaten->id }}">
                                                    <i class="ti ti-edit"></i>
                                                </button>
                                            @endif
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
                        class="mt-3 henkatenTroubleshoot" enctype="multipart/form-data" data-draft="troubleshoot:{{ $origin->id }}:{{ $hid }}:line">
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
                                            @if ($history->henkaten->{"4M"} === 'man' && !$history->henkaten->manPeriod)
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
                                                name="photo" data-henkaten-photo>
                                        </div>
                                    </div>

                                    {{-- Done By --}}
                                    <div class="col-12 mb-3">
                                        <div class="form-group mt-3 mb-3 description">
                                            <label class="form-label">Done By</label>
                                            @if ($history->henkaten->manPeriod)
                                                <select id="{{ $doneById }}" class="form-select" name="doneBy" required>
                                                    <option value="">Pilih petugas</option>
                                                    @foreach ($employees as $employee)
                                                        <option value="{{ $employee->id }}" @selected(($history->henkaten->troubleshoot?->done_by ?? $employees->firstWhere('npk', auth()->user()->npk)?->id) === $employee->id)>{{ $employee->name }}</option>
                                                    @endforeach
                                                </select>
                                            @else
                                            <input class="form-control" list="doneBy_list" name="doneBy"
                                                placeholder="Input Name..." id="{{ $doneById }}" required
                                                value="{{ optional($history->henkaten->troubleshoot)->done_by }}">
                                            @endif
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

    {{-- Modal detail dipindah ke partial: dipakai juga oleh kartu bahan
         meeting pagi di Dashboard, jadi isinya harus satu definisi. --}}
    @foreach ($histories as $history)
        @include('pages.website.partials.henkaten-detail-modal', [
            'henkaten' => $history->henkaten,
            'namaLine' => $line->name,
            'approvalRecord' => $history,
            'showTimeline' => true,
        ])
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
    <script src="{{ asset('js/henkaten-photo-upload.js') }}?v={{ filemtime(public_path('js/henkaten-photo-upload.js')) }}"></script>
    <script src="{{ asset('js/machine-map-live.js') }}?v={{ filemtime(public_path('js/machine-map-live.js')) }}"></script>
    <script src="{{ asset('js/shift-timeline.js') }}?v={{ filemtime(public_path('js/shift-timeline.js')) }}"></script>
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
                success: function(data) {
                    if (data.status === 'success') {
                        window.appReloadWithToast(data.message || 'Status line berhasil diperbarui.');
                    } else {
                        window.appToast('error', data.message || 'Status line gagal diperbarui.');
                    }
                },
                error: function(error) {
                    window.appToast('error', error.responseJSON?.message || 'Status line gagal diperbarui.');
                }
            });
        } else {
            window.appToast('error', 'Pilih status terlebih dahulu.');
        }
    }

    /*
     * Saklar Denah / Iso.
     *
     * Didelegasikan ke document, jadi tidak ikut mati kalau ada skrip lain di
     * halaman ini yang melempar sebelum ready() selesai.
     */
    $(document).on('click', '.map-switch [data-map-view]', function() {
        const iso = this.dataset.mapView === 'iso';
        $('.map-switch [data-map-view]').removeClass('is-on');
        this.classList.add('is-on');
        $('.line-map-iso').prop('hidden', !iso);
        $('.line-map').prop('hidden', iso);
    });

    /*
     * Zoom, geser, dan putar peta ISO — langsung dengan cursor.
     *
     *   scroll                    zoom ke titik di bawah cursor; scroll turun saat
     *                             peta sudah paling jauh diteruskan ke halaman, jadi
     *                             peta tidak mengurung pengguliran halaman
     *   seret kiri/kanan          putar 90 derajat tiap SERET_PUTAR px (belum diperbesar)
     *   seret                     geser (setelah diperbesar)
     *   klik kanan/Shift + seret  putar, juga saat diperbesar
     *   cubit dua jari            zoom; usap datar satu jari = putar, usap tegak = gulir
     *   klik operator             kartu nama operator (lihat IIFE berikutnya)
     *   klik dua kali             kembali semula
     *
     * Zoom = mengubah viewBox SVG, tetap tajam di perbesaran berapa pun.
     * Putar menempel per 90 derajat karena gambarnya dibangun offline per arah;
     * arah lain diambil dari halaman ini sendiri (?arah=N) di latar begitu cursor
     * pertama kali masuk ke peta, supaya seretan tidak menunggu jaringan.
     * ponytail: satu halaman utuh per arah; endpoint khusus peta kalau ukurannya
     * mulai terasa di jaringan pabrik.
     */
    (function() {
        const MAKS = 6;
        const SERET_PUTAR = 80;
        const vb = (svg) => svg.getAttribute('viewBox').split(/\s+/).map(Number);
        const asal = (svg) => {
            if (!svg.dataset.vbAsal) svg.dataset.vbAsal = svg.getAttribute('viewBox');
            return svg.dataset.vbAsal.split(/\s+/).map(Number);
        };
        const kotakDari = (el) => el.closest('.line-map-iso');
        const diperbesar = (svg) => kotakDari(svg).hasAttribute('data-zoom');
        // skala layar->SVG, memperhitungkan letterbox preserveAspectRatio="meet"
        const skala = (svg) => {
            const [, , w, h] = vb(svg);
            const r = svg.getBoundingClientRect();
            return { s: Math.max(w / r.width, h / r.height), r, w, h };
        };
        function pasang(svg, [x, y, w]) {
            const [ax, ay, aw, ah] = asal(svg);
            w = Math.min(aw, Math.max(aw / MAKS, w));
            const h = w * ah / aw;
            x = Math.min(ax + aw - w, Math.max(ax, x));
            y = Math.min(ay + ah - h, Math.max(ay, y));
            svg.setAttribute('viewBox', [x, y, w, h].map((v) => +v.toFixed(2)).join(' '));
            kotakDari(svg).toggleAttribute('data-zoom', w < aw - 0.01);
        }
        function zoom(svg, f, cx, cy) {
            const [x, y, w, h] = vb(svg);
            let px = x + w / 2;
            let py = y + h / 2;
            if (cx != null) {
                const { s, r } = skala(svg);
                px = x + (cx - r.left - (r.width - w / s) / 2) * s;
                py = y + (cy - r.top - (r.height - h / s) / 2) * s;
            }
            pasang(svg, [px - (px - x) / f, py - (py - y) / f, w / f]);
        }
        function semula(svg) {
            svg.setAttribute('viewBox', asal(svg).join(' '));
            kotakDari(svg).removeAttribute('data-zoom');
        }
        const svgDari = (el) => el && el.closest ? el.closest('.line-map-iso .iso-svg') : null;

        /* ---------- arah pandang ---------- */
        const simpanan = new Map();
        const diambil = new Map();
        let sudahSiap = false;
        const urlArah = (a) => { const u = new URL(location.href); u.searchParams.set('arah', a); return u; };
        const bersih = (el) => {
            const c = el.cloneNode(true);
            const svg = c.querySelector('.iso-svg');
            if (svg && svg.dataset.vbAsal) svg.setAttribute('viewBox', svg.dataset.vbAsal);
            ['data-zoom', 'data-memuat', 'data-geser', 'data-putar'].forEach((a) => c.removeAttribute(a));
            return c.outerHTML;
        };
        function ambil(a) {
            if (simpanan.has(a)) return Promise.resolve();
            if (!diambil.has(a)) {
                diambil.set(a, fetch(urlArah(a), { credentials: 'same-origin' })
                    .then((res) => { if (!res.ok) throw new Error('HTTP ' + res.status); return res.text(); })
                    .then((teks) => {
                        const el = new DOMParser().parseFromString(teks, 'text/html').querySelector('.line-map-iso[data-arah]');
                        if (!el) throw new Error('peta tidak ada di respons');
                        simpanan.set(a, el.outerHTML);
                    })
                    .finally(() => diambil.delete(a)));
            }
            return diambil.get(a);
        }
        function siapkan(kotak) {
            const kini = Number(kotak.dataset.arah || 0);
            if (!simpanan.has(kini)) simpanan.set(kini, bersih(kotak));
            if (sudahSiap) return;
            sudahSiap = true;
            [1, 2, 3].forEach((d) => ambil((kini + d) % 4).catch(() => {}));
        }
        function tukar(kotak, a) {
            const wadah = document.createElement('div');
            wadah.innerHTML = simpanan.get(a);
            const el = wadah.firstElementChild;
            el.hidden = kotak.hidden;
            kotak.replaceWith(el);
            history.replaceState(history.state, '', urlArah(a));
            document.dispatchEvent(new Event('henkaten:map-rotated'));
            return el;
        }
        async function putar(kotak, d) {
            siapkan(kotak);
            const a = (Number(kotak.dataset.arah || 0) + d + 4) % 4;
            if (simpanan.has(a)) return tukar(kotak, a);
            kotak.setAttribute('data-memuat', '');
            try {
                await ambil(a);
                return kotak.isConnected ? tukar(kotak, a) : kotak;
            } catch (err) {
                kotak.removeAttribute('data-memuat');
                if (typeof window.appToast === 'function') window.appToast('error', 'Gagal memutar peta. Coba lagi.');
                return kotak;
            }
        }

        /* ---------- cursor ---------- */
        document.addEventListener('pointerover', function(e) {
            const svg = svgDari(e.target);
            if (svg) siapkan(kotakDari(svg));
        });

        document.addEventListener('wheel', function(e) {
            const svg = svgDari(e.target);
            if (!svg) return;
            const dy = e.deltaMode === 1 ? e.deltaY * 16 : e.deltaY;
            if (dy > 0 && !diperbesar(svg)) return;
            e.preventDefault();
            zoom(svg, Math.exp(-dy * (e.ctrlKey ? 0.01 : 0.0015)), e.clientX, e.clientY);
        }, { passive: false });

        const jari = new Map();
        let svgAktif = null;
        let mode = null;
        let akumulasi = 0;
        let sibuk = false;
        let jarakAwal = 0;
        const jarak = () => { const [a, b] = [...jari.values()]; return Math.hypot(a[0] - b[0], a[1] - b[1]) || 1; };

        document.addEventListener('pointerdown', function(e) {
            const svg = svgDari(e.target);
            if (!svg || e.button === 1) return;
            if (e.pointerType === 'mouse') e.preventDefault();
            siapkan(kotakDari(svg));
            svgAktif = svg;
            jari.set(e.pointerId, [e.clientX, e.clientY]);
            if (jari.size === 2) {
                mode = 'cubit';
                jarakAwal = jarak();
                return;
            }
            mode = e.button === 2 || e.shiftKey || !diperbesar(svg) ? 'putar' : 'geser';
            akumulasi = 0;
        });
        document.addEventListener('pointermove', function(e) {
            if (!svgAktif || !jari.has(e.pointerId)) return;
            const lama = jari.get(e.pointerId);
            jari.set(e.pointerId, [e.clientX, e.clientY]);
            const kotak = kotakDari(svgAktif);
            if (jari.size === 2) {
                const d = jarak();
                const [a, b] = [...jari.values()];
                zoom(svgAktif, d / jarakAwal, (a[0] + b[0]) / 2, (a[1] + b[1]) / 2);
                jarakAwal = d;
                return;
            }
            if (mode === 'geser') {
                kotak.setAttribute('data-geser', '');
                const [x, y, w] = vb(svgAktif);
                const { s } = skala(svgAktif);
                pasang(svgAktif, [x - (e.clientX - lama[0]) * s, y - (e.clientY - lama[1]) * s, w]);
                return;
            }
            if (mode !== 'putar') return;
            akumulasi += e.clientX - lama[0];
            if (Math.abs(akumulasi) > 4) kotak.setAttribute('data-putar', '');
            if (sibuk || Math.abs(akumulasi) < SERET_PUTAR) return;
            const arah = Math.sign(akumulasi);
            akumulasi -= arah * SERET_PUTAR;
            sibuk = true;
            putar(kotak, arah).then((el) => {
                sibuk = false;
                if (svgAktif) {
                    svgAktif = el.querySelector('.iso-svg');
                    el.setAttribute('data-putar', '');
                }
            });
        });
        const lepas = function(e) {
            jari.delete(e.pointerId);
            if (jari.size === 1 && mode === 'cubit') mode = null;
            if (!jari.size && svgAktif) {
                const kotak = kotakDari(svgAktif);
                if (kotak) { kotak.removeAttribute('data-geser'); kotak.removeAttribute('data-putar'); }
                svgAktif = null;
                mode = null;
            }
        };
        document.addEventListener('pointerup', lepas);
        document.addEventListener('pointercancel', lepas);
        document.addEventListener('contextmenu', function(e) {
            if (svgDari(e.target)) e.preventDefault();
        });
        document.addEventListener('dblclick', function(e) {
            const svg = svgDari(e.target);
            if (svg) semula(svg);
        });

        /* ---------- tombol: cadangan untuk papan ketik & pembaca layar ---------- */
        $(document).on('click', '[data-peta-zoom]', function() {
            const svg = kotakDari(this).querySelector('.iso-svg');
            const aksi = this.dataset.petaZoom;
            if (aksi === 'reset') semula(svg);
            else zoom(svg, aksi === 'in' ? 1.4 : 1 / 1.4);
        });
        $(document).on('click', '[data-peta-putar]', function() {
            putar(kotakDari(this), Number(this.dataset.petaPutar));
        });
    })();

    /*
     * Klik operator di peta ISO.
     *
     * Patungnya seragam semua, jadi klik memunculkan kartu siapa dia: foto,
     * nama, pos, NPK, hadir/belum scan. Datanya sudah ada di atribut grup
     * .iso-man, tidak ada panggilan jaringan.
     *
     * Seret bukan klik: lebih dari GESER px (memutar/menggeser peta) tidak
     * membuka kartu. Klik di mana saja, Esc, atau memutar peta menutupnya.
     * ponytail: kartu dibuat sekali pakai, tanpa state yang perlu disinkronkan.
     */
    (function() {
        const GESER = 6;
        let turun = null;
        const tutup = () => document.querySelectorAll('.iso-kartu').forEach((el) => el.remove());
        const inisial = (nama) => (nama.trim().split(/\s+/).slice(0, 2).map((w) => w[0]).join('') || '?').toUpperCase();

        function buka(g) {
            const kotak = g.closest('.line-map-iso');
            const d = g.dataset;
            const hadir = d.hadir === '1';
            // .person: tata letak dan tipografi kartu operator dipakai ulang dari daftar man power
            const kartu = document.createElement('div');
            kartu.className = 'iso-kartu person';
            kartu.title = 'Klik untuk menutup';
            if (d.foto) {
                const foto = document.createElement('img');
                foto.className = 'av';
                foto.src = d.foto;
                foto.alt = d.nama;
                kartu.append(foto);
            } else {
                const av = document.createElement('span');
                av.className = 'av';
                av.textContent = inisial(d.nama);
                kartu.append(av);
            }
            const teks = document.createElement('div');
            teks.className = 'me-auto';
            const nama = document.createElement('b');
            nama.textContent = d.nama;
            const sub = document.createElement('small');
            sub.textContent = ['Pos ' + d.pos, d.npk].filter(Boolean).join(' · ');
            teks.append(nama, sub);
            const lencana = document.createElement('span');
            lencana.className = 'badge ' + (hadir ? 'bg-light-success' : 'bg-light-warning');
            lencana.textContent = hadir ? 'Hadir' : 'Belum scan';
            kartu.append(teks, lencana);
            kotak.append(kartu);
            // di atas kepala operatornya, tetap di dalam kotak peta
            const r = g.getBoundingClientRect();
            const k = kotak.getBoundingClientRect();
            const x = r.left + r.width / 2 - k.left - kartu.offsetWidth / 2;
            kartu.style.left = Math.max(4, Math.min(k.width - kartu.offsetWidth - 4, x)) + 'px';
            kartu.style.top = Math.max(4, r.top - k.top - kartu.offsetHeight - 8) + 'px';
        }

        document.addEventListener('pointerdown', function(e) {
            const g = e.target.closest ? e.target.closest('.iso-man') : null;
            turun = g ? [g, e.clientX, e.clientY] : null;
            tutup();
        });
        document.addEventListener('pointerup', function(e) {
            if (!turun) return;
            const [g, x, y] = turun;
            turun = null;
            if (Math.hypot(e.clientX - x, e.clientY - y) <= GESER && g.isConnected) buka(g);
        });
        document.addEventListener('keydown', function(e) {
            if (e.key === 'Escape') tutup();
        });
    })();

    $(document).ready(function() {
        // ===== DataTable guard (biar ga error kalau plugin gak ada)
        if ($.fn.DataTable) {
            $('#henkatenHistory').DataTable({
                scrollX: true,
                language: {
                    emptyTable: 'Tidak ada abnormality terbuka atau kejadian selesai pada shift ini.',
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

        /*
         * pastikanModal() & openBsModal() ada di main.blade.php: Dashboard juga
         * memakainya untuk kartu bahan meeting pagi.
         *
         * Penundaannya diukur di ASIP02 (11 abnormality terbuka): 40 modal,
         * 3.748 elemen DOM -> 1.381 kalau ditunda.
         */

        // open troubleshoot modal
        $(document).on('click', '.troubleshoot', function() {
            const historyId = $(this).data('history-id');
            pastikanModal(`${historyId}Troubleshoot`);
            openBsModal(`${historyId}Troubleshoot`);

            const $modal = $(`#${historyId}Troubleshoot`);

            // OK/NG sekarang segmented radio; pengganti MP mengikuti
            // initializer global agar posisi dropdown tetap benar saat zoom 90%.
            window.pasangSelect2($modal[0]);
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

        const manTransitions = [...document.querySelectorAll('[data-man-refresh-in]')]
            .map(card => Number(card.dataset.manRefreshIn) * 1000);
        if (manTransitions.length) {
            const refreshAt = Date.now() + Math.min(...manTransitions) + 5000;
            const refreshMan = () => {
                const remaining = refreshAt - Date.now();
                if (remaining > 0) {
                    setTimeout(refreshMan, Math.min(remaining, 2147483647));
                } else if (document.querySelector('.modal.show, [data-man-extend].show, #hkSearch[open]') || document.hidden) {
                    setTimeout(refreshMan, 5000);
                } else if (document.body.hasAttribute('data-trial-account') && window.parent.trialHost) {
                    window.parent.trialHost.render();
                } else {
                    window.appReloadWithToast('Data line diperbarui mengikuti periode MAN.');
                }
            };
            refreshMan();
        }

        const manForm = document.querySelector('#manModal form');
        if (manForm) {
            const start = manForm.querySelector('#man-start');
            const end = manForm.querySelector('#man-end');
            const assignments = manForm.querySelector('[data-man-assignments]');
            const notice = manForm.querySelector('[data-man-loading]');
            const submit = manForm.querySelector('[type="submit"]');
            const manModal = manForm.closest('.modal');
            const noPlanning = manModal.querySelector('[data-man-no-planning]');
            const formDialog = manForm.closest('.modal-dialog');
            const changeTime = noPlanning.querySelector('[data-man-change-time]');
            changeTime.addEventListener('click', () => {
                noPlanning.classList.add('d-none');
                formDialog.classList.remove('d-none');
                start.focus();
            });
            let requestedStart = assignments.dataset.initialStart || start.value;
            let requestNumber = 0;
            const syncSources = () => {
                const sources = new Set(Array.from(assignments.querySelectorAll('[data-man-replacement]'))
                    .flatMap(select => (select.selectedOptions[0]?.dataset.sourceLines || '').split(',').filter(Boolean)));
                manForm.querySelectorAll('[data-man-source]').forEach(group => {
                    group.hidden = !sources.has(group.dataset.manSource);
                    group.querySelector('textarea').disabled = group.hidden;
                });
            };
            const syncPeriod = () => {
                const minutes = (Date.parse(end.value) - Date.parse(start.value)) / 60000;
                end.setCustomValidity(start.value && end.value && !(minutes > 0) ? 'Waktu selesai harus setelah waktu mulai.' : '');
                manForm.querySelector('[data-man-duration]').textContent = minutes > 0
                    ? [Math.floor(minutes / 60) ? Math.floor(minutes / 60) + ' jam' : '', minutes % 60 ? minutes % 60 + ' menit' : ''].filter(Boolean).join(' ')
                    : '';
            };
            const refreshAssignments = async () => {
                syncPeriod();
                if (!start.value || !assignments.dataset.url || start.value === requestedStart) return;
                requestedStart = start.value;
                const sequence = ++requestNumber;
                const selected = manForm._manDraftReplacements || new Map(Array.from(assignments.querySelectorAll('[data-man-replacement]'))
                    .map(select => [select.dataset.manOriginal, select.value]));
                submit.disabled = true;
                notice.hidden = false;
                notice.textContent = 'Memuat planning sesuai waktu mulai…';
                try {
                    const url = new URL(assignments.dataset.url, location.origin);
                    url.searchParams.set('starts_at', start.value);
                    const response = await fetch(url, {headers: {'X-Requested-With': 'XMLHttpRequest'}});
                    if (!response.ok || response.redirected) throw new Error('Planning tidak tersedia');
                    const html = await response.text();
                    if (sequence !== requestNumber) return;
                    $(assignments).find('.select2-hidden-accessible').select2('destroy');
                    assignments.innerHTML = html;
                    assignments.querySelectorAll('[data-man-replacement]').forEach(select => {
                        const value = selected.get(select.dataset.manOriginal);
                        if (Array.from(select.options).some(option => option.value === value)) select.value = value;
                    });
                    window.pasangSelect2(assignments);
                    manForm._manDraftReplacements = null;
                    syncSources();
                    notice.hidden = true;
                    submit.disabled = !assignments.querySelector('input[name="before[]"]');
                    if (submit.disabled) {
                        formDialog.classList.add('d-none');
                        noPlanning.classList.remove('d-none');
                        if (manModal.classList.contains('show')) changeTime.focus();
                    }
                } catch (error) {
                    if (sequence !== requestNumber) return;
                    requestedStart = '';
                    notice.textContent = 'Planning gagal dimuat. Ubah waktu mulai untuk mencoba lagi.';
                }
            };
            $(manForm).on('change', '[data-man-replacement]', syncSources);
            $(start).on('change', refreshAssignments);
            $(end).on('input change', syncPeriod);
            manForm.closest('.modal').addEventListener('shown.bs.modal', refreshAssignments);
            manForm.addEventListener('hk:man-draft', () => {
                if (!assignments.dataset.url || (requestedStart === start.value && notice.hidden)) manForm._manDraftReplacements = null;
                refreshAssignments();
            });
            manForm.addEventListener('invalid', event => {
                const quality = event.target.closest('[data-man-quality]');
                if (quality) quality.open = true;
                if (event.target.classList.contains('select2-hidden-accessible')) {
                    event.preventDefault();
                    const container = event.target.nextElementSibling;
                    const selection = container?.querySelector('.select2-selection');
                    if (!selection) return;
                    selection.setAttribute('aria-invalid', 'true');
                    if (!container.nextElementSibling?.matches('[data-man-field-error]')) {
                        const error = document.createElement('small');
                        error.className = 'text-danger d-block mt-1';
                        error.dataset.manFieldError = '';
                        error.textContent = 'Pilihan ini wajib diisi.';
                        container.after(error);
                    }
                    const firstInvalid = Array.from(manForm.elements).find(field => field.willValidate && !field.validity.valid);
                    if (firstInvalid === event.target) selection.focus();
                }
            }, true);
            $(manForm).on('change', 'select', function () {
                const container = this.nextElementSibling;
                if (!this.validity.valid || !container?.matches('.select2-container')) return;
                container.querySelector('.select2-selection')?.removeAttribute('aria-invalid');
                if (container.nextElementSibling?.matches('[data-man-field-error]')) container.nextElementSibling.remove();
            });
            syncPeriod();
            syncSources();
        }

        $('.henkatenForm').on('submit', function() {
            if (this === manForm && this.querySelector('.henkatenSubmitButton').disabled) return false;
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
