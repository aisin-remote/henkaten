@extends('layouts.root.kiosk')

@section('kiosk-actions')
    @if (auth()->user()->canCreateOrigin())
        <button type="button" class="btn btn-primary btn-sm text-nowrap" data-bs-toggle="modal"
            data-bs-target="#originCreateModal">
            <i class="ti ti-plus" aria-hidden="true"></i> Tambah origin
        </button>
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

    @if (session('originCreated'))
        <div class="alert alert-success" role="status">{{ session('originCreated') }}</div>
    @endif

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

    @if (auth()->user()->canCreateOrigin())
        <div class="modal fade" id="originCreateModal" tabindex="-1" aria-labelledby="originCreateTitle" aria-hidden="true">
            <div class="modal-dialog modal-dialog-centered">
                <form class="modal-content" method="POST" action="{{ route('origins.store') }}">
                    @csrf
                    <div class="modal-header">
                        <h2 class="modal-title" id="originCreateTitle">Tambah origin</h2>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
                    </div>
                    <div class="modal-body">
                        <label for="originName" class="form-label">Nama origin</label>
                        <input type="text" class="form-control @error('name', 'originCreation') is-invalid @enderror"
                            id="originName" name="name" value="{{ old('name') }}" maxlength="100" required
                            @error('name', 'originCreation') aria-invalid="true" aria-describedby="originNameError" @enderror>
                        @error('name', 'originCreation')
                            <div class="invalid-feedback" id="originNameError">{{ $message }}</div>
                        @enderror
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-light" data-bs-dismiss="modal">Batal</button>
                        <button type="submit" class="btn btn-primary">Simpan</button>
                    </div>
                </form>
            </div>
        </div>
    @endif
@endsection

@push('scripts')
    <script>
        const originModal = document.getElementById('originCreateModal');
        if (originModal) {
            originModal.addEventListener('shown.bs.modal', () => document.getElementById('originName').focus());
            if (originModal.querySelector('[aria-invalid="true"]')) {
                bootstrap.Modal.getOrCreateInstance(originModal).show();
            }
        }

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
