@extends('layouts.root.main')

@section('main')
    @php
        $priority = ['off' => 0, 'running' => 1, 'henkaten' => 2, 'stop' => 3];
        $lineStatus = function ($line) use ($priority) {
            return collect(['man', 'machine', 'method', 'material'])
                ->map(fn($item) => strtolower($line->{'status_'.$item} ?? 'off'))
                ->sortByDesc(fn($status) => $priority[$status] ?? -1)
                ->first() ?? 'off';
        };
        $lineStatuses = $lines->mapWithKeys(fn($line) => [$line->id => $lineStatus($line)]);
        $overall = $lineStatuses->sortByDesc(fn($status) => $priority[$status] ?? -1)->first() ?? 'off';
        $worstLine = $lines->first(fn($line) => $lineStatuses->get($line->id) === $overall);
        $statusLabels = ['running' => 'RUNNING', 'henkaten' => 'HENKATEN', 'stop' => 'STOP', 'off' => 'OFF'];
        $overallLabel = $statusLabels[$overall];
        $shape = ['running' => 'sh-circle', 'henkaten' => 'sh-triangle', 'stop' => 'sh-x', 'off' => 'sh-zzz'];
        $statusClass = ['running' => 'is-run', 'henkaten' => 'is-hen', 'stop' => 'is-stop', 'off' => 'is-off'];
        $m4Statuses = collect(['man', 'machine', 'method', 'material'])->mapWithKeys(function ($item) use ($lines, $priority) {
            $status = $lines
                ->map(fn($line) => strtolower($line->{'status_'.$item} ?? 'off'))
                ->sortByDesc(fn($value) => $priority[$value] ?? -1)
                ->first() ?? 'off';

            return [$item => $status];
        });
        $m4Labels = ['man' => 'Man', 'machine' => 'Machine', 'method' => 'Method', 'material' => 'Material'];
        $m4ProblemLines = collect($m4Labels)->mapWithKeys(function ($label, $item) use ($lines, $active4mProblems) {
            $problemLineIds = $active4mProblems
                ->filter(fn($problem) => strtolower($problem->{'4M'} ?? '') === $item)
                ->pluck('line_id');

            return [$item => $lines->filter(function ($line) use ($item, $problemLineIds) {
                $status = strtolower($line->{'status_'.$item} ?? 'off');

                return in_array($status, ['henkaten', 'stop'], true) || $problemLineIds->contains($line->id);
            })];
        });
        $totalPositions = $lines->sum(fn($line) => $line->position->count());
        $yellItems = collect([$yell->item_no_1 ?? null, $yell->item_no_2 ?? null, $yell->item_no_3 ?? null])->filter();
    @endphp

    <div class="toolbar">
        <div class="me-auto"><h1>Dashboard</h1><div class="sub">{{ now()->translatedFormat('l, j F Y') }} · {{ $origin->name ?? $lineGroups }}</div></div>
        <button class="btn btn-light" type="button" data-fs><i class="ti ti-maximize"></i> Layar penuh</button>
        <button class="btn btn-light" type="button" onclick="location.reload()"><i class="ti ti-refresh"></i> Segarkan</button>
    </div>

    <div class="topcard topcard-dashboard">
        <div class="topcard-readiness">
            <div class="topcard-row">
                <div><div class="d-label">Pos terisi</div><b>{{ $activeEmployees->count() }}<span class="unit">/{{ $totalPositions }}</span></b></div>
                <div><div class="d-label">JP</div><b>{{ $activePics->count() }}<span class="unit">/{{ $lines->count() }}</span></b></div>
                <div><div class="d-label">MH</div><b>{{ $activeMhs->count() }}<span class="unit">/{{ $lines->count() }}</span></b></div>
                @if ($activeMhs->count() < $lines->count())
                    <div class="topcard-warning"><div class="text-muted">{{ $lines->count() - $activeMhs->count() }} line belum ada MH</div><a href="{{ route('employeePlanning.index', request()->route('originId')) }}" class="fw-bold text-decoration-underline">Atur sekarang</a></div>
                @endif
            </div>
            <div class="topcard-sep"></div>
            <div class="topcard-brief align-items-start">
                <span class="d-label">Yel-yel</span>
                @if ($yellItems->isNotEmpty())
                    <button type="button" class="yell-preview" data-yell-preview data-bs-toggle="modal" data-bs-target="#yellModal">
                        <span>{{ $yellItems->first() }}</span>
                        <small><i class="ti ti-list-details"></i> Lihat semua</small>
                    </button>
                @else
                    <span>Belum ada yel-yel untuk hari ini</span>
                @endif
            </div>
        </div>

        <section class="topcard-shift" aria-labelledby="briefing-shift-title">
            <div class="topcard-shift-head"><h2 id="briefing-shift-title">Briefing shift</h2><span>Klik kartu untuk mengubah</span></div>
            <div class="topcard-shift-grid">
                @foreach ([['Supervisor', $pivot?->supervisor, '#supervisorModal'], ['Leader 1', $pivot?->firstPic, '#firstPicModal'], ['Leader 2', $pivot?->secondPic, '#secondPicModal']] as [$label, $person, $target])
                    <button type="button" class="topcard-shift-person" data-bs-toggle="modal" data-bs-target="{{ $target }}">
                        <span class="d-label">{{ $label }}</span><strong>{{ $person->name ?? 'Belum ditentukan' }}</strong><small>{{ $person->npk ?? 'Klik untuk memilih' }}</small>
                    </button>
                @endforeach
            </div>
        </section>
    </div>

    <div class="panel">
        <div class="hero">
            <div class="hero-main">
                <span class="sh {{ $shape[$overall] }}"></span>
                <div class="hero-word">{{ $overallLabel }}</div>
            </div>
            <div class="hero-where">{{ $worstLine?->name ?? 'Belum ada line' }} · diperbarui {{ now()->format('H:i') }}</div>
        </div>

        <section class="dashboard-m4" aria-labelledby="dashboard-m4-title">
            <div class="dashboard-m4-head">
                <h2 id="dashboard-m4-title">Status 4M </h2>
            </div>
            <div class="dashboard-m4-grid">
                @foreach ($m4Labels as $item => $label)
                    @php
                        $itemStatus = $m4Statuses->get($item, 'off');
                        $problemCount = $m4ProblemLines->get($item, collect())->count();
                    @endphp
                    <button type="button"
                        class="dashboard-m4-item {{ $statusClass[$itemStatus] ?? 'is-off' }}"
                        data-bs-toggle="modal"
                        data-bs-target="#dashboardM4{{ ucfirst($item) }}Modal"
                        aria-label="Lihat detail status {{ $label }}">
                        <span class="dashboard-m4-label">{{ $label }}</span>
                        <span class="dashboard-m4-value">
                            <strong><i class="sh {{ $shape[$itemStatus] ?? 'sh-zzz' }}"></i>{{ $statusLabels[$itemStatus] ?? strtoupper($itemStatus) }}</strong>
                            <i class="ti ti-chevron-right" aria-hidden="true"></i>
                        </span>
                        <small>{{ $problemCount ? $problemCount.' line perlu perhatian' : 'Tidak ada problem aktif' }}</small>
                    </button>
                @endforeach
            </div>
        </section>

        <div class="panel-sep"></div>
        <div class="section-head"><h2>Kejadian aktif</h2><span class="note">Henkaten dan stop yang perlu perhatian</span></div>
        @forelse ($histories as $history)
            @php
                $historyStatus = strtolower($history->status ?? 'henkaten');
                $isStop = $historyStatus === 'stop';
                $duration = \Carbon\Carbon::parse($history->date ?? $history->created_at)->diffForHumans(short: true);
            @endphp
            <div class="d-issue">
                <span class="sh {{ $isStop ? 'sh-x' : 'sh-triangle' }}" style="--s:30px"></span>
                <div class="me-auto"><div class="d-issue-title">{{ strtoupper($historyStatus) }} · {{ $history->line->name ?? '-' }}</div><div class="d-issue-sub">{{ $history->{'4M'} ?? '-' }} · {{ $history->abnormality ?? ($history->is_done ? 'Sudah ditangani' : 'Belum ditangani') }}</div></div>
                <div class="d-issue-dur">{{ $duration }}</div>
                <a class="btn btn-light btn-sm" href="{{ route('dashboard.line', ['lineId' => $history->line_id, 'originId' => request()->route('originId')]) }}">Lihat</a>
            </div>
        @empty
            <div class="empty py-4"><i class="ti ti-circle-check"></i><p>Tidak ada kejadian aktif.</p></div>
        @endforelse

        <div class="panel-sep"></div>
        <div class="section-head">
            <h2>Semua line</h2><span class="note">Status 4M dan kesiapan operator</span>
            <div class="line-status-distribution" aria-label="Distribusi status line">
                <span class="line-status-distribution-label">Distribusi status</span>
                <div class="d-counts">
                    @foreach (['running', 'henkaten', 'stop', 'off'] as $status)
                        <span><i class="sh {{ $shape[$status] }}" style="--s:12px"></i><b>{{ $lineStatuses->filter(fn($value) => $value === $status)->count() }}</b>{{ $status }}</span>
                    @endforeach
                </div>
            </div>
            <div class="car-nav"><button type="button" data-car="-1" aria-label="Sebelumnya"><i class="ti ti-chevron-left"></i></button><button type="button" data-car="1" aria-label="Berikutnya"><i class="ti ti-chevron-right"></i></button></div>
        </div>
        <div class="carousel" style="margin-inline:-24px">
            @forelse ($lines as $line)
                @php
                    $status = $lineStatuses->get($line->id, 'off');
                    $pic = $activePics->firstWhere('line_id', $line->id);
                    $mh = $activeMhs->firstWhere('line_id', $line->id);
                    $lineAssignments = $activeEmployees->where('line_id', $line->id);
                    $lineShifts = $lineAssignments->pluck('shift')->filter()->unique('id');
                @endphp
                <article class="lcard dc-card" id="{{ $line->id }}" tabindex="0">
                    <div class="d-flex align-items-center justify-content-between gap-2"><div class="lcard-name">{{ $line->name }}</div><span class="badge {{ $status === 'running' ? 'bg-light-success' : ($status === 'henkaten' ? 'bg-light-warning' : ($status === 'stop' ? 'bg-light-danger' : 'bg-light-secondary')) }}">{{ strtoupper($status) }}</span></div>
                    @if ($lineShifts->isNotEmpty())
                        <div class="d-flex flex-wrap gap-1 mt-2">
                            @foreach ($lineShifts as $lineShift)
                                <span class="badge bg-light-info">{{ $lineShift->displayLabel() }}</span>
                            @endforeach
                        </div>
                    @endif
                    <div class="lcard-marks">
                        @foreach (['man', 'machine', 'method', 'material'] as $item)
                            @php $itemStatus = strtolower($line->{'status_'.$item} ?? 'off'); @endphp
                            <span title="{{ ucfirst($item) }}: {{ $itemStatus }}"><i class="sh {{ $shape[$itemStatus] ?? 'sh-zzz' }}"></i></span>
                        @endforeach
                    </div>
                    <div class="d-flex justify-content-between gap-2 text-muted" style="font-size:12px"><span>{{ $lineAssignments->count() }} operator</span><span>JP {{ optional($pic?->employee)->name ? explode(' ', $pic->employee->name)[0] : '—' }}</span><span>MH {{ optional($mh?->employee)->name ? explode(' ', $mh->employee->name)[0] : '—' }}</span></div>
                </article>
            @empty
                <div class="empty w-100"><i class="ti ti-layout-grid-remove"></i><p>Belum ada line pada origin ini.</p></div>
            @endforelse
        </div>

    </div>

    {{-- Bahan meeting pagi. Jendelanya mulai kemarin 00:00 supaya mencakup tiga
         shift kemarin DAN shift malam yang baru berakhir pagi ini — itu yang
         dibahas saat rapat pagi. --}}
    @php
        $totalMeeting = $bahanMeeting->flatten()->count();
        $belumMeeting = $bahanMeeting->flatten()->reject(fn($h) => $h->sudah_ditangani && $h->approval_lengkap)->count();
        $labelM4 = ['man' => 'Man', 'machine' => 'Machine', 'method' => 'Method', 'material' => 'Material'];
    @endphp

    <section class="topcard meeting-card" aria-labelledby="meeting-title">
        <div class="section-head">
            <h2 id="meeting-title">Bahan meeting pagi</h2>
            <span class="note">Abnormality sejak {{ \Carbon\Carbon::yesterday()->translatedFormat('l, j F') }}</span>
            @if ($totalMeeting)
                <div class="meeting-angka ms-auto">
                    <span><b>{{ $totalMeeting }}</b> kejadian</span>
                    <span class="{{ $belumMeeting ? 'is-sisa' : '' }}"><b>{{ $belumMeeting }}</b> belum selesai</span>
                </div>
            @endif
        </div>

        @forelse ($bahanMeeting as $kunci => $kejadian)
            @php
                $shift = $kejadian->first()->shift;
                $mulai = \Carbon\Carbon::parse(explode(':', $kunci)[0]);
                $hari = $mulai->isToday() ? 'hari ini' : ($mulai->isYesterday() ? 'kemarin' : $mulai->translatedFormat('j F'));
            @endphp
            <div class="meeting-shift">
                <h3>{{ $shift?->displayLabel() ?? 'Tanpa shift' }} <span>{{ $hari }}</span></h3>
                <span class="meeting-shift-jumlah">{{ $kejadian->count() }}</span>
            </div>

            @foreach ($kejadian as $item)
                @php
                    $selesai = $item->sudah_ditangani && $item->approval_lengkap;
                    $itemStatus = strtolower($item->status ?? 'henkaten');
                @endphp
                <div class="d-issue meeting-baris">
                    <span class="sh {{ $itemStatus === 'stop' ? 'sh-x' : 'sh-triangle' }}" style="--s:24px"></span>
                    <div class="me-auto">
                        <div class="d-issue-title">{{ $item->line->name ?? '-' }}
                            <span class="badge {{ $itemStatus === 'stop' ? 'bg-light-danger' : 'bg-light-warning' }}">{{ strtoupper($itemStatus) }}</span>
                        </div>
                        <div class="d-issue-sub">
                            {{ $labelM4[$item->{'4M'}] ?? $item->{'4M'} }} ·
                            {{ $item->abnormality ?: 'Tanpa keterangan' }}
                        </div>
                    </div>
                    <span class="badge {{ $selesai ? 'bg-light-success' : ($item->sudah_ditangani ? 'bg-light-warning' : 'bg-light-danger') }}">
                        {{ $selesai ? 'Selesai' : ($item->sudah_ditangani ? 'Menunggu approval' : 'Belum ditangani') }}
                    </span>
                    <span class="meeting-jam">{{ \Carbon\Carbon::parse($item->date)->format('H:i') }}</span>
                    {{-- Modal, bukan pindah halaman: saat rapat orang membacakan
                         satu per satu, dan pindah-balik tiap baris memutus alurnya. --}}
                    <button type="button" class="btn btn-light btn-sm detail" data-history-id="{{ $item->id }}">Lihat</button>
                </div>
                @include('pages.website.partials.henkaten-detail-modal', [
                    'henkaten' => $item,
                    'namaLine' => $item->line->name ?? '-',
                ])
            @endforeach
        @empty
            <div class="empty py-4"><i class="ti ti-coffee"></i>
                <p>Tidak ada abnormality sejak kemarin. Tidak ada bahan yang perlu dibahas.</p>
            </div>
        @endforelse
    </section>

    @if ($yellItems->isNotEmpty())
        <div class="modal fade" id="yellModal" tabindex="-1" aria-labelledby="yellModalTitle" aria-hidden="true">
            <div class="modal-dialog modal-dialog-centered">
                <div class="modal-content">
                    {{-- Kepala memakai pola yang sama dengan modal detail abnormality,
                         supaya kedua modal di aplikasi ini terasa satu keluarga. --}}
                    <div class="modal-header">
                        <div class="line-detail-heading">
                            <span class="ibadge"><i class="ti ti-speakerphone"></i></span>
                            <div>
                                <h4 class="modal-title" id="yellModalTitle">Yel-yel hari ini</h4>
                                <p>{{ now()->translatedFormat('l, j F Y') }}</p>
                            </div>
                        </div>
                        <button class="btn-close" type="button" data-bs-dismiss="modal" aria-label="Tutup"></button>
                    </div>
                    <div class="modal-body">
                        {{-- Dibacakan keras-keras saat briefing, sering sambil berdiri agak
                             jauh dari layar — jadi tiap butir dapat kartunya sendiri dan
                             huruf yang lebih besar, bukan daftar rapat. --}}
                        <ol class="yell-list">
                            @foreach ($yellItems as $item)
                                <li>
                                    <span class="yell-no">{{ $loop->iteration }}</span>
                                    <p>{{ $item }}</p>
                                </li>
                            @endforeach
                        </ol>
                    </div>
                    <div class="modal-footer">
                        <button class="btn btn-light" type="button" data-bs-dismiss="modal">Tutup</button>
                    </div>
                </div>
            </div>
        </div>
    @endif

    @foreach ($m4Labels as $item => $label)
        @php $problemLines = $m4ProblemLines->get($item, collect()); @endphp
        <div class="modal fade" id="dashboardM4{{ ucfirst($item) }}Modal" tabindex="-1"
            aria-labelledby="dashboardM4{{ ucfirst($item) }}ModalTitle" aria-hidden="true">
            <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable">
                <div class="modal-content dashboard-m4-modal">
                    <div class="modal-header">
                        <div>
                            <h5 class="modal-title" id="dashboardM4{{ ucfirst($item) }}ModalTitle">Detail {{ $label }}</h5>
                            <small class="text-muted">Line dengan status HENKATEN atau STOP</small>
                        </div>
                        <button class="btn-close" type="button" data-bs-dismiss="modal" aria-label="Tutup"></button>
                    </div>
                    <div class="modal-body">
                        @forelse ($problemLines as $line)
                            @php
                                $lineItemStatus = strtolower($line->{'status_'.$item} ?? 'off');
                                $lineProblems = $active4mProblems->filter(fn($problem) =>
                                    $problem->line_id === $line->id
                                    && strtolower($problem->{'4M'} ?? '') === $item
                                );
                            @endphp
                            <article class="dashboard-m4-problem">
                                <div class="dashboard-m4-problem-head">
                                    <strong>{{ $line->name }}</strong>
                                    <span class="badge {{ $lineItemStatus === 'stop' ? 'bg-light-danger' : 'bg-light-warning' }}">
                                        {{ $statusLabels[$lineItemStatus] ?? strtoupper($lineItemStatus) }}
                                    </span>
                                </div>
                                <div class="dashboard-m4-abnormalities">
                                    @forelse ($lineProblems as $problem)
                                        <p>
                                            <span>{{ $problem->abnormality ?: 'Abnormality belum diberi keterangan' }}</span>
                                            @if ($problem->date)
                                                <small>{{ \Carbon\Carbon::parse($problem->date)->translatedFormat('j M, H:i') }}</small>
                                            @endif
                                        </p>
                                    @empty
                                        <p><span>Status line masih {{ strtoupper($lineItemStatus) }}, tetapi tidak ada abnormality aktif yang tercatat.</span></p>
                                    @endforelse
                                </div>
                                <a class="btn btn-light btn-sm" href="{{ route('dashboard.line', ['lineId' => $line->id, 'originId' => $origin->id]) }}">
                                    Lihat detail line <i class="ti ti-arrow-right"></i>
                                </a>
                            </article>
                        @empty
                            <div class="empty py-4">
                                <i class="ti ti-circle-check"></i>
                                <p>Tidak ada problem {{ $label }} yang masih aktif.</p>
                            </div>
                        @endforelse
                    </div>
                    <div class="modal-footer">
                        <button class="btn btn-light" type="button" data-bs-dismiss="modal">Tutup</button>
                    </div>
                </div>
            </div>
        </div>
    @endforeach

    @foreach ([['supervisorModal', 'Pilih Supervisor', 'supervisorSelect', $supervisors, 'supervisorForm'], ['firstPicModal', 'Pilih Leader 1', 'firstPicSelect', $employees, 'firstPicForm'], ['secondPicModal', 'Pilih Leader 2', 'secondPicSelect', $employees, 'secondPicForm']] as [$modalId, $title, $selectId, $options, $buttonId])
        <div class="modal fade" id="{{ $modalId }}" tabindex="-1" aria-hidden="true"><div class="modal-dialog modal-dialog-centered"><div class="modal-content"><div class="modal-header"><h5 class="modal-title">{{ $title }}</h5><button class="btn-close" type="button" data-bs-dismiss="modal" aria-label="Tutup"></button></div><div class="modal-body"><label class="form-label" for="{{ $selectId }}">Karyawan</label><select class="form-select" id="{{ $selectId }}"><option value="">Pilih karyawan</option>@foreach ($options as $option)<option value="{{ $option->id }}">{{ $option->name }}</option>@endforeach</select><div class="alert d-none mt-3 mb-0" role="alert" data-modal-feedback></div></div><div class="modal-footer"><button class="btn btn-light" type="button" data-bs-dismiss="modal">Batal</button><button class="btn btn-primary" type="button" id="{{ $buttonId }}"><i class="ti ti-check"></i> Simpan</button></div></div></div></div>
    @endforeach
@endsection

@push('scripts')
    <script src="{{ asset('js/pusher.min.js') }}"></script>
    <script>
        $(function() {
            const origin = localStorage.getItem('origin_id') || @json($origin->id ?? null);

            // Detail abnormality di kartu bahan meeting pagi. Modalnya menunggu
            // di <template> sampai diklik — lihat pastikanModal() di layout.
            $(document).on('click', '.meeting-baris .detail', function() {
                const id = $(this).data('history-id');
                window.pastikanModal(`${id}Detail`);
                window.openBsModal(`${id}Detail`);
            });
            function notify(status, message, modal) {
                iziToast[status === 'success' ? 'success' : 'error']({ title: status === 'success' ? 'Berhasil' : 'Gagal', message, position: 'bottomRight' });
                if (!modal) return;
                const feedback = document.querySelector(modal + ' [data-modal-feedback]');
                if (!feedback) return;
                feedback.className = 'alert alert-' + (status === 'success' ? 'success' : 'danger') + ' mt-3 mb-0';
                feedback.textContent = message;
            }
            function select(url, id, modal, button) {
                if (!id) return notify('error', 'Pilih karyawan terlebih dahulu.', modal);
                const $button = $(button);
                const buttonHtml = $button.html();
                $button.prop('disabled', true).html('<span class="spinner-border spinner-border-sm" aria-hidden="true"></span> Menyimpan...');
                $(modal + ' [data-modal-feedback]').addClass('d-none');
                $.get(url + '/' + encodeURIComponent(id), { origin }).done(function(data) {
                    if (data.status === 'success') {
                        bootstrap.Modal.getOrCreateInstance(document.querySelector(modal)).hide();
                        notify('success', data.message);
                        setTimeout(() => location.reload(), 500);
                    } else {
                        notify('error', data.message || 'Data tidak dapat disimpan.', modal);
                    }
                }).fail(function(xhr) {
                    notify('error', xhr.responseJSON?.message || 'Tidak dapat menghubungi server.', modal);
                }).always(function() {
                    $button.prop('disabled', false).html(buttonHtml);
                });
            }
            $('#supervisorForm').on('click', function() { select("{{ url('dashboard/selectSupervisor') }}", $('#supervisorSelect').val(), '#supervisorModal', this); });
            $('#firstPicForm').on('click', function() { select("{{ url('dashboard/selectFirstPic') }}", $('#firstPicSelect').val(), '#firstPicModal', this); });
            $('#secondPicForm').on('click', function() { select("{{ url('dashboard/selectSecondPic') }}", $('#secondPicSelect').val(), '#secondPicModal', this); });
            if (window.Pusher) {
                const pusher = new Pusher('8ee9e8a15df964407aec', { cluster: 'ap1', forceTLS: true });
                pusher.subscribe('henkaten').bind('DashboardUpdated', () => {
                    if (!document.querySelector('.modal.show')) location.reload();
                });
            }
        });
    </script>
@endpush
