@if (auth()->user()?->canInspectWhatsApp())
    <div class="line-detail-field is-wide" data-wa-monitor
        data-wa-url="{{ route('whatsapp-deliveries.index', $henkaten->id) }}" data-wa-kind="{{ $kind }}">
        <div class="d-flex align-items-center justify-content-between gap-2">
            <span>Notifikasi WhatsApp</span>
            <button type="button" class="btn btn-light btn-sm" data-wa-refresh>Segarkan</button>
        </div>
        <div data-wa-list role="status" aria-live="polite"><small class="text-muted">Status dimuat saat detail dibuka.</small></div>
        <small class="text-muted">Penerimaan gateway belum berarti pesan masuk atau dibaca di grup.</small>
    </div>
@endif
