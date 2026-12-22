@php
    $notch = $operationalNotch;
    $shiftName = $notch['shift']['name'] ?? 'Tanpa shift';
    $initials = fn ($name, $fallback) => $name ? collect(explode(' ', trim($name)))->filter()->take(2)->map(fn ($word) => mb_substr($word, 0, 1))->implode('') : $fallback;
@endphp
<aside class="operational-notch" id="operationalNotch" aria-label="Kontrol shift">
    <button type="button" class="operational-notch-toggle" id="operationalNotchToggle" aria-expanded="false" aria-controls="operationalNotchPanel"
        aria-label="{{ $notch['origin']['name'] }}, {{ $shiftName }}, {{ $notch['actions']['total'] }} tindakan. Buka kontrol shift.">
        <span class="operational-origin-label" data-context-origin title="{{ $notch['origin']['name'] }}">{{ $notch['origin']['name'] }}</span>
        <span class="operational-notch-divider" aria-hidden="true"></span>
        <span class="operational-shift-label" data-context-shift>{{ $shiftName }}</span>
        <span class="operational-notch-count" data-context-total @if(!$notch['actions']['total']) hidden @endif>{{ $notch['actions']['total'] }}</span>
        <i class="ti ti-chevron-down" aria-hidden="true"></i>
    </button>
    <div class="operational-notch-panel" id="operationalNotchPanel" inert aria-hidden="true">
        <div class="operational-notch-inner">
            <div class="operational-notch-content">
                <div class="operational-notch-heading">
                    <div><h2>Kontrol shift</h2><p>Konteks kerja dan tindak lanjutmu</p></div>
                    <span class="operational-shift-live {{ $notch['shift'] ? '' : 'is-unavailable' }}" data-context-live>{{ $notch['shift'] ? 'Berjalan' : 'Belum diatur' }}</span>
                </div>
                <div class="operational-context-grid">
                    <div>
                        <label class="operational-field-label" @if(count($notch['origins']) > 1) for="operationalOrigin" @endif>Origin</label>
                        @if(count($notch['origins']) > 1)
                            <select class="form-select" id="operationalOrigin" data-context-select>
                                @foreach($notch['origins'] as $item)
                                    <option value="{{ $item['id'] }}" @selected($item['id'] === $notch['origin']['id'])>{{ $item['name'] }}</option>
                                @endforeach
                            </select>
                        @else
                            <div class="operational-static-origin">{{ $notch['origin']['name'] }}</div>
                        @endif
                    </div>
                    <div class="operational-shift-info">
                        <span class="operational-field-label">Shift berjalan</span>
                        <strong data-context-shift>{{ $shiftName }}</strong>
                        <small data-context-time>{{ $notch['shift'] ? $notch['shift']['start'].' – '.$notch['shift']['end'].' '.$notch['shift']['timezone'] : 'Jadwal shift belum tersedia' }}</small>
                    </div>
                </div>
                <div class="operational-pic-row">
                    <div><span class="operational-person-avatar" data-context-jp-avatar>{{ $initials($notch['jp_names'][0] ?? null, 'JP') }}</span><div><small>JP</small><strong data-context-jp>{{ implode(', ', $notch['jp_names']) ?: 'Belum dijadwalkan' }}</strong></div></div>
                    <div><span class="operational-person-avatar" data-context-supervisor-avatar>{{ $initials($notch['supervisor'], 'SP') }}</span><div><small>Supervisor</small><strong data-context-supervisor>{{ $notch['supervisor'] ?: 'Belum dipilih' }}</strong></div></div>
                </div>
                <div class="operational-action-heading"><h3>Tindakan saya</h3><span data-context-role>{{ $notch['role_label'] }}</span></div>
                <div data-context-actions @if(!$notch['actions']['total']) hidden @endif>
                    @foreach(['troubleshoot' => ['Menunggu troubleshoot', 'Belum ada penanganan', 'ti-tool'], 'approval' => ['Menunggu approval', 'Persetujuan sesuai peranmu', 'ti-clipboard-check'], 'quality' => ['Menunggu Quality', 'Quality Inspection & Approval', 'ti-shield-check']] as $key => [$label, $hint, $icon])
                        @continue($key === 'quality' && !isset($notch['actions']['quality']))
                        <a class="operational-action is-{{ $key }}" data-context-action="{{ $key }}" href="{{ $notch['actions'][$key]['url'] }}"
                            @if(!$notch['actions'][$key]['count']) aria-disabled="true" tabindex="-1" @endif>
                            <span class="operational-action-icon"><i class="ti {{ $icon }}" aria-hidden="true"></i></span>
                            <span class="operational-action-copy"><strong>{{ $label }}</strong><small>{{ $hint }}</small></span>
                            <b data-context-count="{{ $key }}">{{ $notch['actions'][$key]['count'] }}</b><i class="ti ti-chevron-right" aria-hidden="true"></i>
                        </a>
                    @endforeach
                </div>
                <div class="operational-action-empty" data-context-empty @if($notch['actions']['total']) hidden @endif><i class="ti ti-circle-check" aria-hidden="true"></i><span>Semua tindakan sudah ditangani.</span></div>
                <div class="operational-context-error" data-context-error role="status" hidden><span>Belum dapat memperbarui informasi.</span><button type="button" data-context-retry>Coba lagi</button></div>
                <div class="operational-notch-footer">
                    <small data-context-summary role="status" aria-live="polite">{{ $notch['actions']['total'] ? $notch['actions']['total'].' tindakan perlu ditindaklanjuti' : 'Tidak ada tindakan tertunda' }}</small>
                    <a class="btn btn-primary btn-sm" data-context-all href="{{ $notch['actions']['url'] }}">Lihat semua <i class="ti ti-arrow-up-right" aria-hidden="true"></i></a>
                </div>
            </div>
        </div>
    </div>
</aside>
<script type="application/json" id="operationalNotchData">@json($notch)</script>
