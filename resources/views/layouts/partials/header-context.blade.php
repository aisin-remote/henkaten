<div class="header-context-fallback">
    <div class="dropdown">
        <button type="button" class="btn btn-light btn-sm topbar-icon-btn position-relative" data-header-notification-toggle
            data-bs-toggle="dropdown" aria-expanded="false" aria-controls="headerActionNotifications"
            aria-label="Notifikasi, {{ $headerContext['actions']['total'] }} tindakan perlu ditindaklanjuti">
            <i class="ti ti-bell" aria-hidden="true"></i>
            <span class="notification-dot" data-header-action-dot @if(!$headerContext['actions']['total']) hidden @endif></span>
        </button>
        <div class="dropdown-menu dropdown-menu-end notification-menu" id="headerActionNotifications" role="region" aria-label="Notifikasi tindakan saya">
            <div class="notification-menu-header"><div><strong>Notifikasi</strong><small>Tindakan saya · <span data-header-role>{{ $headerContext['role_label'] }}</span></small></div></div>
            <div class="notification-list" data-header-actions @if(!$headerContext['actions']['total']) hidden @endif>
                @foreach(['troubleshoot' => ['Menunggu troubleshoot', 'ti-tool'], 'approval' => ['Menunggu approval', 'ti-clipboard-check'], 'quality' => ['Menunggu Quality', 'ti-shield-check']] as $key => [$label, $icon])
                    @continue($key === 'quality' && !isset($headerContext['actions']['quality']))
                    <a class="notification-item" data-header-action="{{ $key }}" href="{{ $headerContext['actions'][$key]['url'] }}" @if(!$headerContext['actions'][$key]['count']) hidden @endif>
                        <span class="notification-item-icon is-warning"><i class="ti {{ $icon }}" aria-hidden="true"></i></span>
                        <span class="notification-item-copy"><b>{{ $label }}</b><small><span data-header-count="{{ $key }}">{{ $headerContext['actions'][$key]['count'] }}</span> tindakan</small></span>
                        <i class="ti ti-chevron-right ms-auto" aria-hidden="true"></i>
                    </a>
                @endforeach
            </div>
            <div class="notification-empty" data-header-empty @if($headerContext['actions']['total']) hidden @endif><i class="ti ti-circle-check" aria-hidden="true"></i><b>Semua aman</b><span>Tidak ada tindakan yang menunggu.</span></div>
            @isset($headerContext['refresh_url'])
                <div class="header-context-error" data-header-error role="status" hidden><span>Informasi belum dapat diperbarui.</span><button type="button" data-header-retry>Coba lagi</button></div>
            @endisset
            <div class="header-context-footer"><a class="btn btn-light btn-sm" data-header-all href="{{ $headerContext['actions']['url'] }}">Lihat semua tindakan <i class="ti ti-arrow-up-right" aria-hidden="true"></i></a></div>
        </div>
    </div>
    <div class="topbar-context">
        <span class="topbar-origin" data-header-origin title="{{ $headerContext['origin']['name'] }}">{{ $headerContext['origin']['name'] }}</span>
        <span class="badge bg-light-info topbar-shift" data-header-shift>{{ $headerContext['shift']['name'] ?? 'Tanpa shift' }}</span>
    </div>
</div>
