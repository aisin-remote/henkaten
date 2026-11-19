@extends('layouts.root.main')

@section('main')
    <div class="toolbar">
        <div>
            <h1>Pengaturan</h1>
            <div class="sub">Atur perilaku sistem untuk plant {{ $origin->name }}</div>
        </div>
    </div>

    <section class="card settings-card">
        <div class="card-header">
            <div class="d-flex align-items-center gap-3">
                <span class="ibadge"><i class="ti ti-layout-navbar" aria-hidden="true"></i></span>
                <div><h2 class="card-title">Tampilan</h2><p class="card-subtitle">Preferensi akunmu di browser ini.</p></div>
            </div>
        </div>
        <div class="card-body">
            <div class="setting-row">
                <label for="showNotch" class="setting-copy">
                    <b>Tampilkan notch</b>
                    <span>Kontrol di bagian atas halaman. Otomatis tersembunyi saat layar penuh.</span>
                </label>
                <div class="form-check form-switch m-0">
                    <input class="form-check-input" type="checkbox" role="switch" id="showNotch" data-notch-visibility checked>
                </div>
            </div>
        </div>
    </section>

    <form action="{{ route('settings.update', $origin->id) }}" method="POST">
        @csrf
        @method('PUT')

        <div class="card settings-card">
            <div class="card-header">
                <div class="d-flex align-items-center gap-3">
                    <span class="ibadge"><i class="ti ti-map-pin"></i></span>
                    <div>
                        <h2 class="card-title">Peta area</h2>
                        <p class="card-subtitle">Atur siapa yang ditampilkan pada mapping posisi line.</p>
                    </div>
                </div>
            </div>
            <div class="card-body">
                <div class="setting-row">
                    <label for="showUnscannedEmployeesOnMap" class="setting-copy">
                        <b>Tampilkan operator yang belum scan attendance</b>
                        <span>Operator dari planning tetap muncul pada posnya di peta area meskipun belum melakukan scan attendance.</span>
                    </label>
                    <div class="form-check form-switch m-0">
                        <input type="hidden" name="show_unscanned_employees_on_map" value="0">
                        <input class="form-check-input" type="checkbox" role="switch"
                            id="showUnscannedEmployeesOnMap" name="show_unscanned_employees_on_map" value="1"
                            @checked(old('show_unscanned_employees_on_map', $showUnscannedEmployeesOnMap))>
                    </div>
                </div>
            </div>
            <div class="card-footer settings-actions">
                <span class="text-muted">Berlaku untuk seluruh line di {{ $origin->name }}.</span>
                <button type="submit" class="btn btn-primary">
                    <i class="ti ti-check"></i> Simpan pengaturan
                </button>
            </div>
        </div>
    </form>
@endsection
