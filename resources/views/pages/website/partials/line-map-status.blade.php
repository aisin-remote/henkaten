@foreach ($modals as $modal)
    @php
        $target = '#'.$modal['modalId'];
        $shapeClass = 'sh-'.$modal['shape'];
        $nada = $modal['tone'];
        $issues = $histories->filter(fn($history) => strtolower(optional($history->henkaten)->{'4M'} ?? '') === strtolower($modal['title']));
        $issue = $issues->first(fn($history) => $history->henkaten->is_done === '0' || !$history->henkaten->approval_lengkap) ?? $issues->first();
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
            @if ($issue && $issue->henkaten->troubleshoot && !$issue->henkaten->approval_lengkap)
                <small class="d-block">Menunggu approval</small>
            @elseif ($issue?->henkaten->is_done === '1' && $issue->henkaten->troubleshoot && !$issue->henkaten->manPeriod)
                <small class="d-block">Selesai · tetap ditampilkan sampai akhir shift</small>
            @endif
        </td>
    </tr>
@endforeach
