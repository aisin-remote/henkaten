@php
    $reviewId = 'historyReview-'.$henkaten->id;
    $value = fn($text) => filled($text) ? $text : '—';
@endphp
<template class="modal-tunda" data-modal-id="{{ $reviewId }}">
    <div class="modal fade history-review-modal" id="{{ $reviewId }}" tabindex="-1"
        aria-labelledby="{{ $reviewId }}-title" aria-hidden="true">
        <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
            <div class="modal-content">
                <div class="modal-header">
                    <div>
                        <h4 class="modal-title" id="{{ $reviewId }}-title">Review Henkaten</h4>
                        <p class="history-review-subtitle">{{ $henkaten->case_number ? $henkaten->case_number.' · ' : '' }}{{ optional($henkaten->line)->name ?? '—' }}</p>
                    </div>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup review"></button>
                </div>
                <ul class="nav history-review-tabs" role="tablist" aria-label="Detail Henkaten">
                    <li class="nav-item" role="presentation">
                        <button class="nav-link active" type="button" role="tab" data-bs-toggle="tab"
                            data-bs-target="#{{ $reviewId }}-summary" aria-controls="{{ $reviewId }}-summary"
                            id="{{ $reviewId }}-summary-tab" aria-selected="true">Penanganan &amp; approval</button>
                    </li>
                    <li class="nav-item" role="presentation">
                        <button class="nav-link" type="button" role="tab" data-bs-toggle="tab"
                            data-bs-target="#{{ $reviewId }}-more" aria-controls="{{ $reviewId }}-more"
                            id="{{ $reviewId }}-more-tab" aria-selected="false">Informasi lengkap</button>
                    </li>
                </ul>
                <div class="modal-body">
                    <div class="history-review-issue">
                        <div class="d-flex flex-wrap align-items-center gap-2">
                            <span class="badge {{ $statusClass }}">{{ $statusText }}</span>
                            <span class="history-review-type">{{ strtoupper($henkaten->status) }} · {{ strtoupper($henkaten->{'4M'}) }}</span>
                        </div>
                        <p>{{ $henkaten->abnormality }}</p>
                        <small>{{ \Carbon\Carbon::parse($henkaten->date)->translatedFormat('j F Y · H:i:s') }}</small>
                        @if ($henkaten->machine_label)<small class="d-block mt-1">{{ $henkaten->machine_label }}</small>@endif
                    </div>
                    <div class="tab-content">
                        <div class="tab-pane fade show active" id="{{ $reviewId }}-summary" role="tabpanel"
                            aria-labelledby="{{ $reviewId }}-summary-tab">
                            <div class="history-review-grid">
                                <section>
                                    <h5>Penanganan</h5>
                                    @if ($troubleshoot)
                                        <p class="history-review-treatment">{{ $troubleshoot->troubleshoot }}</p>
                                        <small class="text-muted">Dikerjakan oleh {{ $troubleshoot->employee?->name ?? $troubleshoot->done_by ?? '—' }}</small>
                                        <dl class="history-review-facts">
                                            <div><dt>Result check</dt><dd>{{ strtoupper($value($troubleshoot->result_check)) }}</dd></div>
                                            <div><dt>Before / after</dt><dd>{{ strtoupper($value($troubleshoot->before_treatment)) }} → {{ strtoupper($value($troubleshoot->after_treatment)) }}</dd></div>
                                            <div><dt>Part</dt><dd>{{ $value($troubleshoot->part) }}</dd></div>
                                        </dl>
                                    @else
                                        <p class="history-review-treatment text-muted">Belum ada penanganan yang tersimpan untuk kejadian ini.</p>
                                    @endif
                                </section>
                                <section>
                                    <h5>Approval</h5>
                                    <ol class="history-review-steps">
                                        @foreach ($steps as $role => $step)
                                            <li>
                                                <span class="history-review-mark {{ $step['signed'] ? 'is-signed' : ($nextRole === $role ? 'is-current' : '') }}" aria-hidden="true">
                                                    @if ($step['signed'])<i class="ti ti-check"></i>@else{{ $loop->iteration }}@endif
                                                </span>
                                                <div>
                                                    <strong>{{ $step['label'] }}</strong>
                                                    @if ($step['signed'])<small>{{ $step['name'] }}</small>@endif
                                                </div>
                                                <span class="history-review-step-state">{{ $step['signed'] ? 'Disetujui' : ($nextRole === $role ? ($canApprove ? 'Giliran Anda' : 'Menunggu') : 'Belum') }}</span>
                                            </li>
                                        @endforeach
                                    </ol>
                                </section>
                            </div>
                        </div>
                        <div class="tab-pane fade" id="{{ $reviewId }}-more" role="tabpanel"
                            aria-labelledby="{{ $reviewId }}-more-tab">
                            <dl class="history-review-information">
                                <div><dt>Kategori</dt><dd>{{ $value($henkaten->category) }}</dd></div>
                                <div><dt>Henkaten Table No.</dt><dd>{{ $value($henkaten->table_numbers) }}</dd></div>
                                @if ($henkaten->tableSelections()->isNotEmpty())
                                    <div class="history-review-wide"><dt>Henkaten item</dt><dd>@foreach ($henkaten->tableSelections() as $table)<span class="d-block">{{ $value($table['henkaten_item'] ?? null) }}</span>@endforeach</dd></div>
                                @endif
                                <div><dt>Dokumen Henkaten</dt><dd>
                                    @if ($henkaten->photo)
                                        <a class="btn btn-light btn-sm" href="{{ asset('uploads/ts_henkaten/'.$henkaten->photo) }}" data-attachment="{{ $henkaten->photo }}" target="_blank" rel="noopener"><i class="ti ti-eye"></i> Lihat dokumen</a>
                                    @else Tidak ada dokumen @endif
                                </dd></div>
                                <div><dt>Dokumen penanganan</dt><dd>
                                    @if ($troubleshoot?->photo)
                                        <a class="btn btn-light btn-sm" href="{{ asset('uploads/ts_henkaten/'.$troubleshoot->photo) }}" data-attachment="{{ $troubleshoot->photo }}" target="_blank" rel="noopener"><i class="ti ti-eye"></i> Lihat dokumen</a>
                                    @else Tidak ada dokumen @endif
                                </dd></div>
                                <div><dt>PIC safety</dt><dd>{{ $value($troubleshoot?->pic_safety) }}</dd></div>
                                <div><dt>PIC quality</dt><dd>{{ $value($troubleshoot?->pic_quality) }}</dd></div>
                                <div><dt>Inspection report</dt><dd>{{ $value($troubleshoot?->inspection_report) }}</dd></div>
                                <div><dt>Waktu penanganan</dt><dd>{{ $troubleshoot ? \Carbon\Carbon::parse($troubleshoot->created_at)->translatedFormat('j F Y · H:i:s') : '—' }}</dd></div>
                            </dl>
                            @include('pages.website.partials.whatsapp-delivery-status', ['kind' => 'incident,progress,approval'])
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    @if ($canApprove)
                        <form action="{{ route('dashboard.troubleshootApproval') }}" method="POST" class="henkatenApproval history-review-approval">
                            @csrf
                            <input type="hidden" name="origin" class="origin-approval" value="{{ $originId }}">
                            <input type="hidden" name="henkaten_id" value="{{ $henkaten->id }}">
                            <input type="hidden" name="line" value="{{ $henkaten->line_id }}">
                            <input type="hidden" name="4M" value="{{ $henkaten->{'4M'} }}">
                            <input type="hidden" name="status" value="{{ $henkaten->status }}">
                            <button type="button" class="btn btn-light" data-bs-dismiss="modal">Kembali</button>
                            <button type="submit" class="btn btn-primary approveSubmitButton">
                                <span class="spinner-border spinner-border-sm d-none" aria-hidden="true"></span>
                                <i class="ti ti-check" aria-hidden="true"></i>
                                <span class="button-text">Setujui sebagai {{ $steps[$nextRole]['label'] }}</span>
                            </button>
                        </form>
                    @else
                        <button type="button" class="btn btn-light" data-bs-dismiss="modal">Kembali</button>
                        @if ($canHandle)
                            <button type="button" class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#historyTroubleshoot-{{ $henkaten->id }}"><i class="ti ti-tool"></i> Tangani</button>
                        @endif
                    @endif
                </div>
            </div>
        </div>
    </div>
</template>
