@extends('layouts.root.main')

@section('main')
    @php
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

    <div id="dashboardLive"
        data-live-url="{{ route('dashboard.live', $origin->id) }}"
        data-stream-url="{{ route('dashboard.stream', $origin->id) }}"
        data-version="{{ $dashboardVersion }}">
        @include('pages.website.partials.dashboard-live')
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

    @foreach ([['supervisorModal', 'Pilih Supervisor', 'supervisorSelect', $supervisors, 'supervisorForm'], ['firstPicModal', 'Pilih Leader 1', 'firstPicSelect', $employees, 'firstPicForm'], ['secondPicModal', 'Pilih Leader 2', 'secondPicSelect', $employees, 'secondPicForm']] as [$modalId, $title, $selectId, $options, $buttonId])
        <div class="modal fade" id="{{ $modalId }}" tabindex="-1" aria-hidden="true"><div class="modal-dialog modal-dialog-centered"><div class="modal-content"><div class="modal-header"><h5 class="modal-title">{{ $title }}</h5><button class="btn-close" type="button" data-bs-dismiss="modal" aria-label="Tutup"></button></div><div class="modal-body"><label class="form-label" for="{{ $selectId }}">Karyawan</label><select class="form-select" id="{{ $selectId }}"><option value="">Pilih karyawan</option>@foreach ($options as $option)<option value="{{ $option->id }}">{{ $option->name }}</option>@endforeach</select><div class="alert d-none mt-3 mb-0" role="alert" data-modal-feedback></div></div><div class="modal-footer"><button class="btn btn-light" type="button" data-bs-dismiss="modal">Batal</button><button class="btn btn-primary" type="button" id="{{ $buttonId }}"><i class="ti ti-check"></i> Simpan</button></div></div></div></div>
    @endforeach
@endsection

@push('scripts')
    <script>
        $(function() {
            const origin = localStorage.getItem('origin_id') || @json($origin->id ?? null);
            const live = document.getElementById('dashboardLive');
            let refreshing = false;
            let refreshPending = false;
            let retryTimer;
            let stream;
            let pageActive = true;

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

            async function refreshDashboard() {
                if (!pageActive) return;
                if (document.querySelector('.modal.show') || refreshing) {
                    refreshPending = true;
                    return;
                }

                clearTimeout(retryTimer);
                retryTimer = undefined;
                refreshing = true;
                refreshPending = false;

                try {
                    const response = await fetch(live.dataset.liveUrl, {
                        cache: 'no-store',
                        signal: AbortSignal.timeout?.(10000),
                        headers: { 'X-Requested-With': 'XMLHttpRequest' }
                    });

                    if (!response.ok || response.redirected) throw new Error('Dashboard tidak dapat diperbarui.');

                    const html = await response.text();
                    if (!pageActive) return;

                    live.querySelectorAll('.carousel').forEach(carousel => clearInterval(carousel._carouselTimer));
                    live.innerHTML = html;
                    window.pasangCarousel?.(live);
                    window.dispatchEvent(new Event('resize'));
                    document.dispatchEvent(new CustomEvent('henkaten:dashboard-updated'));
                } catch (error) {
                    if (pageActive) retryTimer = setTimeout(refreshDashboard, 10000);
                } finally {
                    refreshing = false;

                    if (refreshPending && !retryTimer) refreshDashboard();
                }
            }

            $(document).on('hidden.bs.modal', function() {
                if (refreshPending && !document.querySelector('.modal.show')) refreshDashboard();
            });

            function connectStream() {
                if (!window.EventSource || !live || stream) return;
                const streamUrl = new URL(live.dataset.streamUrl, window.location.origin);
                streamUrl.searchParams.set('last', live.dataset.version);
                stream = new EventSource(streamUrl);
                stream.addEventListener('DashboardUpdated', refreshDashboard);
            }

            connectStream();
            window.addEventListener('pagehide', function() {
                pageActive = false;
                clearTimeout(retryTimer);
                stream?.close();
                stream = undefined;
            });
            window.addEventListener('pageshow', function(event) {
                if (!event.persisted) return;
                pageActive = true;
                connectStream();
                refreshDashboard();
            });
        });
    </script>
@endpush
