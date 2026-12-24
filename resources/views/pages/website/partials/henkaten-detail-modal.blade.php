{{--
    Modal "Detail abnormality".

    Dipakai dua halaman: riwayat di halaman Line, dan kartu bahan meeting pagi
    di Dashboard. Satu definisi — kalau isinya berubah, berubah di keduanya.

    Dibungkus <template> dan baru dipasang ke DOM saat tombolnya diklik; lihat
    pastikanModal() di main.blade.php.

    @param App\Models\Henkaten $henkaten  sudah memuat troubleshoot & henkatenManagement
    @param string              $namaLine
--}}
@php
    $hid = $henkaten->id;
    $isHenkaten = $henkaten->status === 'henkaten';
    $troubleshoot = $henkaten->troubleshoot;
    $approvalRecord = $approvalRecord ?? $henkaten->getRelation('approval');
    $qualityInfo = $henkaten->qualitySummary();
    $isLegacy = (bool) $approvalRecord?->is_legacy;
    $originLabel = mb_strtoupper(trim((string) ($qualityInfo['origin_name'] ?? 'PLANT')));
    $doneByName = $troubleshoot?->employee?->name ?? $troubleshoot?->done_by ?? 'petugas line';

    $jpSigned = \App\Models\Approval::signed($approvalRecord?->jp);
    $ldrSigned = \App\Models\Approval::signed($approvalRecord?->ldr);
    $spvSigned = \App\Models\Approval::signed($approvalRecord?->spv);
    $mgrSigned = \App\Models\Approval::signed($approvalRecord?->mgr);

    $approvalComplete = $isLegacy
        ? match ($approvalRecord?->status) {
            'Leader' => $ldrSigned,
            'Supervisor' => $ldrSigned && $spvSigned,
            'Manager' => $ldrSigned && $spvSigned && $mgrSigned,
            default => false,
        }
        : $jpSigned;

    $approvalColumn = match ($approvalRecord?->status) {
        'Leader' => 'ldr',
        'Supervisor' => 'spv',
        'Manager' => 'mgr',
        default => null,
    };
    $approvalName = $approvalColumn ? ($approvalRecord->{$approvalColumn} ?? null) : null;

    $timelineItems = [
        [
            'title' => 'Abnormality dicatat',
            'time' => $henkaten->date,
            'description' => 'Masalah pertama kali dicatat pada line ini.',
            'state' => 'done',
        ],
    ];

    if ($isLegacy) {
        if ($troubleshoot) {
            $timelineItems[] = [
                'title' => 'Penanganan dilakukan',
                'time' => $troubleshoot->created_at,
                'description' => 'Ditangani oleh ' . $doneByName . '.',
                'state' => 'done',
            ];
            $timelineItems[] = [
                'title' => 'Menunggu approval',
                'time' => null,
                'timeLabel' => $approvalComplete ? 'Tahap sebelumnya' : 'Tahap saat ini',
                'description' => $approvalComplete ? 'Kasus diteruskan ke proses approval (alur legacy).' : 'Penanganan sudah dicatat dan menunggu persetujuan berjenjang LDR → SPV → MGR.',
                'state' => $approvalComplete ? 'done' : 'current',
            ];

            if ($approvalComplete) {
                $timelineItems[] = [
                    'title' => 'Approval selesai (Legacy)',
                    'time' => $approvalRecord->updated_at,
                    'description' => $approvalName ? 'Disetujui oleh ' . $approvalName . '.' : 'Persetujuan sudah lengkap.',
                    'state' => 'done',
                ];
            }
        } else {
            $timelineItems[] = [
                'title' => 'Menunggu troubleshoot',
                'time' => null,
                'timeLabel' => 'Tahap saat ini',
                'description' => 'Belum ada penanganan yang tersimpan untuk masalah ini.',
                'state' => 'current',
            ];
        }
    } else {
        // 2. Penanganan Produksi & Safety
        if ($troubleshoot) {
            $timelineItems[] = [
                'title' => 'Penanganan Produksi & Safety',
                'time' => $troubleshoot->created_at,
                'description' => 'Ditangani oleh ' . $doneByName . ' (Result Check Safety: ' . strtoupper((string) $troubleshoot->result_check) . ').',
                'state' => 'done',
            ];
        } else {
            $timelineItems[] = [
                'title' => 'Menunggu troubleshoot Produksi',
                'time' => null,
                'timeLabel' => 'Tahap saat ini',
                'description' => 'Belum ada penanganan Produksi & Safety yang tersimpan.',
                'state' => 'current',
            ];
        }

        // 3. Quality Inspection & Approval (bisa dilakukan sebelum atau sesudah Approval JP)
        $qiState = $qualityInfo['state'];
        $timelineItems[] = match ($qiState) {
            'approved' => [
                'title' => 'Quality Inspection disetujui (OK)',
                'time' => $qualityInfo['approved_at'],
                'description' => 'Disahkan oleh ' . ($qualityInfo['approved_by'] ?: $qualityInfo['pic_quality'] ?: 'Quality')
                    . ' · Judgement berlaku Cross-Plant OK.',
                'state' => 'done',
            ],
            'ng_hold' => [
                'title' => 'Quality Inspection: NG HOLD',
                'time' => $qualityInfo['approved_at'],
                'description' => 'Diperiksa oleh ' . ($qualityInfo['approved_by'] ?: $qualityInfo['pic_quality'] ?: 'Quality')
                    . " · Hasil NG, dibatasi INTERNAL {$originLabel} ONLY (tidak bisa cross-plant).",
                'state' => 'current',
            ],
            default => [
                'title' => 'Menunggu Quality Inspection',
                'time' => null,
                'timeLabel' => 'Tahap saat ini',
                'description' => "Belum disahkan Quality · Judgement sementara dibatasi INTERNAL {$originLabel} ONLY.",
                'state' => 'current',
            ],
        };

        // 4. Approval Operasional (JP)
        if ($jpSigned) {
            $jpDesc = 'Disetujui secara operasional oleh ' . $approvalRecord->jp . '.';
            if ($approvalRecord->approved_without_quality) {
                $jpDesc .= " Di-approve tanpa menunggu Quality/Manager (INTERNAL {$originLabel} ONLY · eskalasi dikirim ke Manager).";
            }
            $timelineItems[] = [
                'title' => $approvalRecord->approved_without_quality
                    ? 'Approval JP (tanpa Quality)'
                    : 'Approval operasional JP',
                'time' => $approvalRecord->jp_approved_at ?? $approvalRecord->updated_at,
                'description' => $jpDesc,
                'state' => 'done',
            ];
        } elseif ($troubleshoot) {
            $timelineItems[] = [
                'title' => 'Menunggu approval JP',
                'time' => null,
                'timeLabel' => 'Tahap saat ini',
                'description' => $qiState === 'pending'
                    ? "Siap di-approve JP (bila lanjut tanpa Quality, dibatasi INTERNAL {$originLabel} ONLY & notif dikirim ke Manager)."
                    : 'Penanganan & Quality sudah tercatat; menunggu approval operasional JP.',
                'state' => 'current',
            ];
        } else {
            $timelineItems[] = [
                'title' => 'Approval operasional JP',
                'time' => null,
                'timeLabel' => 'Menunggu',
                'description' => 'Dilakukan oleh JP setelah penanganan Produksi selesai.',
                'state' => 'pending',
            ];
        }

        // 5. Status Mengetahui LDR / SPV / MGR (non-blocking)
        $ackSummary = collect([
            ['LDR', $ldrSigned, $approvalRecord?->ldr, $approvalRecord?->ldr_ack_at],
            ['SPV', $spvSigned, $approvalRecord?->spv, $approvalRecord?->spv_ack_at],
            ['MGR', $mgrSigned, $approvalRecord?->mgr, $approvalRecord?->mgr_ack_at],
        ]);
        $ackCount = $ackSummary->where(1, true)->count();
        $ackParts = $ackSummary->map(function (array $row) {
            [$label, $done, $name, $at] = $row;
            if (! $done) {
                return "{$label}: belum";
            }
            $timeText = $at ? ' (' . \Carbon\Carbon::parse($at)->translatedFormat('j M H:i') . ')' : '';

            return "{$label}: {$name}{$timeText}";
        })->implode(' · ');

        $latestAckAt = $ackSummary->pluck(3)->filter()->sortDesc()->first();
        $timelineItems[] = [
            'title' => $ackCount === 3 ? 'Mengetahui lengkap (LDR, SPV, MGR)' : "Mengetahui ({$ackCount}/3 · non-blocking)",
            'time' => $ackCount === 3 ? $latestAckAt : null,
            'timeLabel' => $ackCount === 3 ? null : ($jpSigned ? 'Non-blocking' : 'Menunggu JP'),
            'description' => $ackParts,
            'state' => $ackCount === 3 ? 'done' : ($jpSigned ? 'current' : 'pending'),
        ];
    }

    $detailValue = fn($value) => filled($value) ? strtoupper((string) $value) : '—';
    $selectedTables = $henkaten->tableSelections();
    $type = strtolower((string) $henkaten->{'4M'});
    $machineLabel = $type === 'machine' ? $henkaten->machine_label : null;
@endphp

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
                            @if ($henkaten->case_number)<strong class="d-block mt-1">{{ $henkaten->case_number }}</strong>@endif
                            <p>{{ $namaLine }} · {{ \Carbon\Carbon::parse($henkaten->date)->translatedFormat('j F Y, H:i') }}</p>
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
                                <strong>{{ strtoupper($henkaten->status) }}</strong>
                            </div>
                        </div>
                        <div class="line-detail-fact"><span>4M</span><strong>{{ $detailValue($henkaten->{'4M'}) }}</strong></div>
                        <div class="line-detail-fact"><span>Kategori</span><strong>{{ $detailValue($henkaten->category) }}</strong></div>
                        <div class="line-detail-fact">
                            <span>Penanganan</span>
                            <strong class="{{ $troubleshoot ? 'text-success' : 'text-warning' }}">{{ $troubleshoot ? 'SUDAH DITANGANI' : 'BELUM DITANGANI' }}</strong>
                        </div>
                    </div>

                    <ul class="nav line-detail-tabs {{ ($showTimeline ?? false) ? 'has-timeline' : '' }}" role="tablist">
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
                        @if ($showTimeline ?? false)
                            <li class="nav-item" role="presentation">
                                <button class="nav-link" data-bs-toggle="tab" data-bs-target="#{{ $hid }}Timeline"
                                    type="button" role="tab" aria-controls="{{ $hid }}Timeline" aria-selected="false">
                                    <i class="ti ti-route"></i> History
                                </button>
                            </li>
                        @endif
                    </ul>

                    <div class="tab-content line-detail-content">
                        <div class="tab-pane fade show active" id="{{ $hid }}Abnormal" role="tabpanel">
                            <div class="line-detail-grid">
                                @if ($type === 'machine')
                                    <div class="line-detail-field is-wide">
                                        <span>Mesin</span>
                                        @if ($machineLabel)
                                            <strong>{{ $machineLabel }}</strong>
                                        @else
                                            <strong class="text-muted">Belum dicatat</strong>
                                        @endif
                                    </div>
                                @endif
                                <div class="line-detail-field is-wide">
                                    <span>Henkaten table</span>
                                    @forelse ($selectedTables as $table)
                                        <strong>{{ ($table['henkaten_item'] ?: '—') . (!empty($table['table_no']) ? ' · Table no. ' . $table['table_no'] : '') }}</strong>
                                    @empty
                                        <strong>—</strong>
                                    @endforelse
                                </div>
                                <div class="line-detail-field is-wide">
                                    <span>Isi abnormality</span>
                                    <p>{{ $detailValue($henkaten->abnormality) }}</p>
                                </div>
                                <div class="line-detail-field">
                                    <span>Waktu kejadian</span>
                                    <strong>{{ \Carbon\Carbon::parse($henkaten->date)->translatedFormat('j F Y, H:i:s') }}</strong>
                                </div>
                                @if ($type === 'man' && $henkaten->manPeriod)
                                    <div class="line-detail-field"><span>Mulai</span><strong>{{ $henkaten->manPeriod->starts_at->format('d/m/Y H:i') }} WIB</strong></div>
                                    <div class="line-detail-field"><span>Selesai otomatis</span><strong>{{ $henkaten->manPeriod->expected_end_at->format('d/m/Y H:i') }} WIB</strong></div>
                                    <div class="line-detail-field"><span>Selesai aktual</span><strong>{{ ($henkaten->manPeriod->ended_at ?? (!$henkaten->manPeriod->isOpenAt(now()) ? $henkaten->manPeriod->expected_end_at : null))?->format('d/m/Y H:i') ?? 'Belum selesai' }}</strong></div>
                                    @if ($henkaten->manPeriod->parent_id)
                                        <div class="line-detail-field"><span>Kasus utama</span><a href="{{ route('henkaten.show', $henkaten->manPeriod->parent_id) }}">Lihat kasus utama</a></div>
                                    @endif
                                @endif
                                <div class="line-detail-field">
                                    <span>Dokumen pendukung</span>
                                    @if ($henkaten->photo)
                                        <a class="btn btn-light-secondary btn-sm line-detail-document" href="{{ asset('uploads/ts_henkaten/' . $henkaten->photo) }}" data-attachment="{{ $henkaten->photo }}" target="_blank" rel="noopener noreferrer">
                                            <i class="ti ti-eye"></i> Lihat dokumen
                                        </a>
                                    @else
                                        <strong class="text-muted">Tidak ada dokumen</strong>
                                    @endif
                                </div>
                                @include('pages.website.partials.whatsapp-delivery-status', ['kind' => 'incident'])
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
                                    @if ($type === 'man')
                                        @php
                                            $replacements = $henkaten->operatorReplacements;
                                            $operatorName = fn ($employee) => $employee
                                                ? $employee->name . (filled($employee->npk) ? ' (NPK ' . $employee->npk . ')' : '')
                                                : 'Tidak tercatat';
                                        @endphp
                                        <div class="line-detail-field is-wide">
                                            <span>Pergantian operator</span>
                                            @if ($henkaten->manPeriod?->parent_id && $replacements->isEmpty())
                                                <p>Detail operator yang dialihkan tersedia di <a href="{{ route('henkaten.show', $henkaten->manPeriod->parent_id) }}">kasus utama</a>.</p>
                                            @elseif ($replacements->isEmpty())
                                                <p>Belum ada pergantian operator yang dicatat.</p>
                                            @else
                                                <ul class="mb-0 ps-3">
                                                    @foreach ($replacements as $replacement)
                                                        @if ($replacement->employee_after_id)
                                                            <li><strong>{{ $operatorName($replacement->manBefore) }} → {{ $operatorName($replacement->manAfter) }}</strong></li>
                                                        @endif
                                                        @if ($replacement->pic_after_id)
                                                            <li><strong>JP: {{ $operatorName($replacement->picBefore) }} → {{ $operatorName($replacement->picAfter) }}</strong></li>
                                                        @endif
                                                    @endforeach
                                                </ul>
                                            @endif
                                        </div>
                                    @endif
                                    @php
                                        $qApproval = $approvalRecord;
                                        $qTone = match ($qualityInfo['state']) {
                                            'approved' => 'bg-light-success text-success',
                                            'ng_hold' => 'bg-light-danger text-danger',
                                            'legacy' => 'bg-light-secondary text-secondary',
                                            default => 'bg-light-warning text-warning',
                                        };
                                    @endphp
                                    @if ($qualityInfo['state'] !== 'legacy')
                                        <div class="line-detail-field is-wide">
                                            <span>Status Quality &amp; Ruang Lingkup Judgement</span>
                                            <div class="d-flex flex-wrap align-items-center gap-2 mt-1">
                                                <span class="badge {{ $qTone }}">{{ $qualityInfo['badge_label'] }}</span>
                                                @if ($qApproval?->approved_without_quality)
                                                    <span class="badge bg-light-danger text-danger">Di-approve tanpa Quality (Notif Manager)</span>
                                                @endif
                                            </div>
                                        </div>
                                    @endif
                                    <div class="line-detail-field"><span>Result check (Safety)</span><strong>{{ $detailValue($troubleshoot->result_check) }}</strong></div>
                                    <div class="line-detail-field"><span>PIC safety</span><strong>{{ $detailValue($troubleshoot->pic_safety) }}</strong></div>
                                    <div class="line-detail-field"><span>Done by</span><strong>{{ $detailValue($troubleshoot->employee?->name ?? $troubleshoot->done_by) }}</strong></div>
                                    <div class="line-detail-field"><span>Waktu penanganan</span><strong>{{ \Carbon\Carbon::parse($troubleshoot->created_at)->translatedFormat('j F Y, H:i:s') }}</strong></div>
                                    <div class="line-detail-field is-wide"><hr class="my-1"><strong class="small text-muted">Quality Inspection {{ $qualityInfo['state'] === 'legacy' ? '(Legacy)' : '' }}</strong></div>
                                    <div class="line-detail-field"><span>Inspection report</span><strong>{{ $detailValue($qualityInfo['inspection_report']) }}</strong></div>
                                    <div class="line-detail-field"><span>Part</span><strong>{{ $detailValue($qualityInfo['part']) }}</strong></div>
                                    <div class="line-detail-field"><span>Before treatment</span><strong>{{ $detailValue($qualityInfo['before_treatment']) }}</strong></div>
                                    <div class="line-detail-field"><span>After treatment</span><strong>{{ $detailValue($qualityInfo['after_treatment']) }}</strong></div>
                                    <div class="line-detail-field"><span>PIC quality</span><strong>{{ $detailValue($qualityInfo['pic_quality']) }}</strong></div>
                                    @if ($qualityInfo['approved_by'])
                                        <div class="line-detail-field"><span>Disahkan Quality oleh</span><strong>{{ $qualityInfo['approved_by'] }} ({{ optional($qualityInfo['approved_at'])->translatedFormat('j M Y, H:i') }})</strong></div>
                                    @endif
                                    @if ($qApproval && ! $qApproval->is_legacy)
                                        <div class="line-detail-field is-wide">
                                            <span>Approval JP &amp; Mengetahui</span>
                                            <div class="d-flex flex-wrap gap-2 mt-1">
                                                <span class="badge {{ \App\Models\Approval::signed($qApproval->jp) ? 'bg-light-success text-success' : 'bg-light-secondary text-secondary' }}">JP: {{ $qApproval->jp ?: 'Menunggu' }}</span>
                                                <span class="badge {{ \App\Models\Approval::signed($qApproval->ldr) ? 'bg-light-success text-success' : 'bg-light-secondary text-secondary' }}">LDR Mengetahui: {{ $qApproval->ldr ?: '—' }}</span>
                                                <span class="badge {{ \App\Models\Approval::signed($qApproval->spv) ? 'bg-light-success text-success' : 'bg-light-secondary text-secondary' }}">SPV Mengetahui: {{ $qApproval->spv ?: '—' }}</span>
                                                <span class="badge {{ \App\Models\Approval::signed($qApproval->mgr) ? 'bg-light-success text-success' : 'bg-light-secondary text-secondary' }}">MGR Mengetahui: {{ $qApproval->mgr ?: '—' }}</span>
                                            </div>
                                        </div>
                                    @endif
                                    <div class="line-detail-field">
                                        <span>Dokumen penanganan</span>
                                        @if ($troubleshoot->photo)
                                            <a class="btn btn-light-secondary btn-sm line-detail-document" href="{{ asset('uploads/ts_henkaten/' . $troubleshoot->photo) }}" data-attachment="{{ $troubleshoot->photo }}" target="_blank" rel="noopener noreferrer">
                                                <i class="ti ti-eye"></i> Lihat dokumen
                                            </a>
                                        @else
                                            <strong class="text-muted">Tidak ada dokumen</strong>
                                        @endif
                                    </div>
                                    @include('pages.website.partials.whatsapp-delivery-status', ['kind' => 'progress,approval'])
                                </div>
                            @endif
                        </div>

                        @if ($showTimeline ?? false)
                            <div class="tab-pane fade" id="{{ $hid }}Timeline" role="tabpanel">
                                <ol class="line-detail-timeline">
                                    @foreach ($timelineItems as $step)
                                        <li class="line-detail-timeline-item is-{{ $step['state'] }}">
                                            <span class="line-detail-timeline-mark" aria-hidden="true"></span>
                                            <div class="line-detail-timeline-copy">
                                                <div class="line-detail-timeline-heading">
                                                    <strong>{{ $step['title'] }}</strong>
                                                    @if ($step['time'])
                                                        <time>{{ \Carbon\Carbon::parse($step['time'])->translatedFormat('j M Y, H:i') }}</time>
                                                    @else
                                                        <span class="line-detail-timeline-pending">{{ $step['timeLabel'] ?? '—' }}</span>
                                                    @endif
                                                </div>
                                                <p>{{ $step['description'] }}</p>
                                            </div>
                                        </li>
                                    @endforeach
                                </ol>
                            </div>
                        @endif
                    </div>
                </div>

                <div class="modal-footer">
                    <button type="button" class="btn btn-light" data-bs-dismiss="modal">Tutup</button>
                    @if ($detailActionTarget ?? null)
                        <button type="button" class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#{{ $detailActionTarget }}">{{ $detailActionLabel }}</button>
                    @endif
                </div>
            </div>
        </div>
    </div>
</template>
