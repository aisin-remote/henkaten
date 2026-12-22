@extends('layouts.root.kiosk')

@section('kiosk-actions')
    @include('layouts.partials.global-search')
    @if (auth()->user()->canManageOrigins())
        <a class="btn btn-light btn-sm text-nowrap" href="{{ route('origins.index') }}">
            <i class="ti ti-database" aria-hidden="true"></i> Master Origin
        </a>
    @endif
@endsection

@section('main')
    @php
        $bobot = ['running' => 0, 'off' => 0, 'henkaten' => 1, 'stop' => 2];
        $peta = [
            'running' => ['RUNNING', 'text-success'],
            'henkaten' => ['HENKATEN', 'text-warning'],
            'stop' => ['STOP', 'text-danger'],
            'off' => ['OFF', 'text-muted'],
        ];

        // Status plant = status terburuk dari line-line miliknya.
        $statusOrigin = function ($origin) use ($bobot) {
            $terburuk = 'off';
            foreach ($origin->line ?? [] as $line) {
                foreach (['man', 'method', 'machine', 'material'] as $m) {
                    $s = strtolower((string) $line->{'status_' . $m});
                    if (($bobot[$s] ?? 0) > ($bobot[$terburuk] ?? 0)) {
                        $terburuk = $s;
                    }
                }
            }
            return $terburuk === 'off' && ($origin->line ?? collect())->isNotEmpty() ? 'running' : $terburuk;
        };
    @endphp

    <div class="text-center py-4 mb-2">
        <h1 style="font-size:32px;font-weight:800;letter-spacing:-.03em;margin:0">Digital Henkaten</h1>
        <p class="text-muted" style="font-size:15px;margin-top:8px">Pilih plant atau line group untuk mulai</p>

        <div class="d-flex justify-content-center mt-3">
            <div class="legend">
                @foreach (['running', 'henkaten', 'stop', 'off'] as $s)
                    <span>
                        @include('pages.website.partials.status-4m', ['status' => $s, 'size' => 13])
                        {{ $peta[$s][0] }}
                    </span>
                @endforeach
            </div>
        </div>
    </div>

    <div class="row g-3">
        @forelse ($origins as $origin)
            @php
                $s = $statusOrigin($origin);
                $jumlahLine = ($origin->line ?? collect())->count();
            @endphp
            <div class="col-6 col-md-4 col-xl-3">
                <a class="card is-interactive h-100 text-decoration-none mb-0"
                    href="{{ url('/dashboard/' . $origin->id) }}">
                    <div class="card-body text-center py-4">
                        <div style="font-size:26px;font-weight:800;letter-spacing:-.03em">{{ $origin->name }}</div>

                        <div class="d-flex align-items-center justify-content-center gap-2 mt-3">
                            @include('pages.website.partials.status-4m', ['status' => $s, 'size' => 14])
                            <span class="andon-state {{ $peta[$s][1] }}">{{ $peta[$s][0] }}</span>
                        </div>

                        <div class="text-muted mt-1" style="font-size:13px">
                            {{ $jumlahLine }} {{ Str::plural('line', $jumlahLine) }}
                        </div>
                    </div>
                </a>
            </div>
        @empty
            <div class="col-12">
                <div class="card">
                    <div class="empty">
                        <i class="ti ti-building-factory"></i>
                        <p>Tidak ada plant yang bisa kamu akses.</p>
                    </div>
                </div>
            </div>
        @endforelse
    </div>

@endsection

@push('scripts')
    <script>
        // Plant yang dipilih disimpan supaya seluruh menu mengikuti origin itu.
        document.addEventListener('click', function(e) {
            var kartu = e.target.closest('a[href*="/dashboard/"]');
            if (!kartu) return;
            var id = kartu.getAttribute('href').split('/').pop();
            if (!id) return;
            localStorage.setItem('origin_id', id);
            // cookie juga: localStorage tidak terbaca server, sedangkan topbar &
            // notifikasi memakai origin dari sisi server
            document.cookie = 'origin=' + id + ';path=/;max-age=' + (60 * 60 * 24 * 30) + ';SameSite=Lax';
        });
    </script>
@endpush
