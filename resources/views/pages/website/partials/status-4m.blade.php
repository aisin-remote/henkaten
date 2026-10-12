{{--
    Tanda status 4M, dipakai bersama oleh halaman andon (portal, lineDashboard,
    dashboard, line).

    Bentuk WAJIB ikut warna — lingkaran running, segitiga henkaten, silang stop,
    ZZ off. Mapping ini berasal dari line.blade.php lama; papan andon fisik
    memakai bentuk, dan warna saja tidak terbaca oleh mata buta warna.

    Dipakai:
      @include('pages.website.partials.status-4m', ['status' => $line->status_man])
      @include('pages.website.partials.status-4m', ['status' => ..., 'size' => 22])
--}}
@php
    $peta = [
        'running' => ['sh-circle', 'RUNNING', 'text-success', 'ok'],
        'henkaten' => ['sh-triangle', 'HENKATEN', 'text-warning', 'ng'],
        'stop' => ['sh-x', 'STOP', 'text-danger', 'st'],
        'off' => ['sh-zzz', 'OFF', 'text-muted', 'of'],
    ];
    $kunci = strtolower((string) ($status ?? 'off'));
    [$bentuk, $label, $warna, $nada] = $peta[$kunci] ?? $peta['off'];
@endphp

<i class="sh {{ $bentuk }}" @if (isset($size)) style="--s:{{ $size }}px" @endif
    title="{{ $label }}" aria-label="{{ $label }}"></i>
