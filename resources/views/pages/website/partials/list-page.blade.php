{{--
    Pola "daftar master" — dipakai ulang oleh belasan halaman.

    Sebelum ini tiap halaman menulis sendiri kartu, tabel, modal, dan skrip
    pencariannya, sehingga 25 halaman tidak ada dua yang sama bentuknya.
    Di sini bentuknya ditetapkan sekali; halaman hanya mengirim isinya.

    Kontrak (semua opsional kecuali title & rows):
      title, subtitle   string
      rows              Collection
      columns           [ [label, fn($row) => string|html, align?] ]
      kpis              [ [label, nilai, kelasWarna?, keterangan?] ]
      addLabel          string  — tombol utama; tanpa ini tombol tidak muncul
      formAction        string  — action panel tambah
      formMultipart     bool
      fields            [ [label, name, type?, options?] ]
      formRepeater      bool    — bungkus field sebagai repeater-group[0][...]
      hiddenFields      [name => value]
      rowActions        fn($row) => html
      emptyText         string
      searchable        bool (default true)
      tableId           string
--}}
@php
    $tableId = $tableId ?? 'tabelDaftar';
    $searchable = $searchable ?? true;
    $columns = $columns ?? [];
    $kpis = $kpis ?? [];
    $fields = $fields ?? [];
    $formRepeater = $formRepeater ?? false;
    $hiddenFields = $hiddenFields ?? [];
    $jumlah = $rows instanceof \Countable || is_array($rows) ? count($rows) : $rows->count();
@endphp

@if (session()->has('success'))
    <div class="alert alert-success alert-dismissible fade show" role="alert">
        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Tutup"></button>
        {{ session('success') }}
    </div>
@endif

@if (session()->has('error'))
    <div class="alert alert-danger alert-dismissible fade show" role="alert">
        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Tutup"></button>
        {{ session('error') }}
    </div>
@endif

<div class="toolbar">
    <div class="me-auto">
        <h1>{{ $title }}</h1>
        @isset($subtitle)
            <div class="sub">{{ $subtitle }}</div>
        @endisset
    </div>

    @if ($searchable && $jumlah)
        <div class="search">
            <i class="ti ti-search"></i>
            <input type="search" class="form-control form-control-sm" data-cari="{{ $tableId }}"
                placeholder="{{ $searchPlaceholder ?? 'Cari...' }}" aria-label="Cari di {{ $title }}">
        </div>
    @endif

    {{ $toolbarExtra ?? '' }}

    @isset($addLabel)
        <button type="button" class="btn btn-primary" data-drawer>
            <i class="ti ti-plus"></i> {{ $addLabel }}
        </button>
    @endisset
</div>

@if ($kpis)
    <div class="kpis">
        @foreach ($kpis as $kpi)
            <div class="kpi">
                <div class="k">{{ $kpi[0] }}</div>
                <div class="v {{ $kpi[2] ?? '' }}">{!! $kpi[1] !!}</div>
                @isset($kpi[3])
                    <div class="d">{{ $kpi[3] }}</div>
                @endisset
            </div>
        @endforeach
    </div>
@endif

<div class="card">
    <div class="table-responsive">
        <table class="table" id="{{ $tableId }}">
            <thead>
                <tr>
                    @foreach ($columns as $col)
                        <th @class(['text-end' => ($col[2] ?? '') === 'end'])>{{ $col[0] }}</th>
                    @endforeach
                    @isset($rowActions)
                        <th class="text-end">Aksi</th>
                    @endisset
                </tr>
            </thead>
            <tbody>
                @forelse ($rows as $row)
                    <tr>
                        @foreach ($columns as $col)
                            <td @class(['text-end' => ($col[2] ?? '') === 'end'])>{!! $col[1]($row, $loop->parent ?? null) !!}</td>
                        @endforeach
                        @isset($rowActions)
                            <td class="text-end text-nowrap"><span class="row-act">{!! $rowActions($row) !!}</span></td>
                        @endisset
                    </tr>
                @empty
                    <tr>
                        <td colspan="{{ count($columns) + (isset($rowActions) ? 1 : 0) }}">
                            <div class="empty">
                                <i class="ti ti-inbox"></i>
                                <p>{{ $emptyText ?? 'Belum ada data.' }}</p>
                                @isset($addLabel)
                                    <button type="button" class="btn btn-primary" data-drawer>
                                        <i class="ti ti-plus"></i> {{ $addLabel }}
                                    </button>
                                @endisset
                            </div>
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    @if ($jumlah)
        <div class="card-header" style="border-bottom:0;border-top:1px solid var(--c-line)">
            <small class="text-muted"><span data-jumlah="{{ $tableId }}">{{ $jumlah }}</span> data</small>
            {{ $footerExtra ?? '' }}
        </div>
    @endif
</div>

@isset($formAction)
    <div class="drawer" data-form>
        <form action="{{ $formAction }}" method="POST" class="d-flex flex-column h-100"
            @if ($formMultipart ?? false) enctype="multipart/form-data" @endif>
            @csrf

            @foreach ($hiddenFields as $name => $value)
                <input type="hidden" name="{{ $name }}" value="{{ $value }}">
            @endforeach

            <div class="drawer-head">
                <div>
                    <h5 class="mb-0">{{ $addLabel ?? 'Tambah data' }}</h5>
                    <small class="text-muted">Isi data lalu simpan</small>
                </div>
                <button type="button" class="btn btn-light btn-sm" data-close aria-label="Tutup">
                    <i class="ti ti-x"></i>
                </button>
            </div>

            <div class="drawer-body">
                @foreach ($fields as $f)
                    @php
                        [$label, $name] = $f;
                        $type = $f[2] ?? 'text';
                        $opsi = $f[3] ?? [];
                        $inputName = $formRepeater ? 'repeater-group[0][' . $name . ']' : $name;
                        $errorName = $formRepeater ? 'repeater-group.0.' . $name : str_replace('[]', '', $name);
                        $fieldId = 'f-' . trim(preg_replace('/[^a-zA-Z0-9_-]+/', '-', $name), '-');
                        $oldValue = old($errorName);
                    @endphp
                    <div class="mb-3">
                        <label class="form-label" for="{{ $fieldId }}">{{ $label }}</label>
                        @if ($type === 'select')
                            <select @class(['form-select', 'is-invalid' => $errors->has($errorName)]) id="{{ $fieldId }}" name="{{ $inputName }}" required>
                                <option value="">Pilih {{ strtolower($label) }}</option>
                                @foreach ($opsi as $nilai => $teks)
                                    <option value="{{ $nilai }}" @selected((string) $oldValue === (string) $nilai)>{{ $teks }}</option>
                                @endforeach
                            </select>
                        @elseif ($type === 'textarea')
                            <textarea @class(['form-control', 'is-invalid' => $errors->has($errorName)]) id="{{ $fieldId }}" name="{{ $inputName }}" rows="3" required>{{ $oldValue }}</textarea>
                        @else
                            <input @class(['form-control', 'is-invalid' => $errors->has($errorName)]) type="{{ $type }}" id="{{ $fieldId }}"
                                name="{{ $inputName }}" placeholder="{{ $label }}"
                                @if ($type !== 'file') value="{{ $oldValue }}" @endif
                                @if ($type === 'file') accept="{{ $opsi['accept'] ?? '' }}" @endif required>
                        @endif
                        @if ($errors->has($errorName))
                            <div class="invalid-feedback">{{ $errors->first($errorName) }}</div>
                        @endif
                    </div>
                @endforeach

                {{ $formExtra ?? '' }}
            </div>

            <div class="drawer-foot">
                <button type="submit" class="btn btn-primary flex-fill">
                    <i class="ti ti-check"></i> Simpan
                </button>
                <button type="button" class="btn btn-light" data-close>Batal</button>
            </div>
        </form>
    </div>
@endisset

<div class="drawer-bd" data-bd></div>

@once
    @push('scripts')
        <script>
            // Panel geser + pencarian tabel. Satu skrip untuk semua halaman daftar;
            // sebelumnya tiap halaman menyalin versinya sendiri.
            (function() {
                function bd() {
                    return document.querySelector('[data-bd]');
                }

                function tutup() {
                    document.querySelectorAll('.drawer').forEach(d => d.classList.remove('open'));
                    if (bd()) bd().classList.remove('open');
                }

                document.addEventListener('click', e => {
                    const buka = e.target.closest('[data-drawer]');
                    if (buka) {
                        const sel = buka.dataset.drawer || '[data-form]';
                        const d = document.querySelector(sel);
                        if (d) {
                            d.classList.add('open');
                            if (bd()) bd().classList.add('open');
                        }
                        return;
                    }
                    if (e.target.closest('[data-close]')) tutup();
                    if (e.target.matches('[data-bd]')) tutup();
                });

                document.addEventListener('keydown', e => {
                    if (e.key === 'Escape') tutup();
                });

                document.querySelectorAll('[data-cari]').forEach(input => {
                    const tabel = document.getElementById(input.dataset.cari);
                    const hitung = document.querySelector('[data-jumlah="' + input.dataset.cari + '"]');
                    if (!tabel) return;

                    input.addEventListener('input', () => {
                        const q = input.value.trim().toLowerCase();
                        let n = 0;
                        tabel.querySelectorAll('tbody tr').forEach(tr => {
                            if (tr.querySelector('.empty')) return;
                            const cocok = tr.innerText.toLowerCase().includes(q);
                            tr.hidden = !cocok;
                            if (cocok) n++;
                        });
                        if (hitung) hitung.textContent = n;
                    });
                });

                @if ($errors->any() && isset($formAction))
                    const invalidDrawer = document.querySelector('[data-form]');
                    if (invalidDrawer) {
                        invalidDrawer.classList.add('open');
                        if (bd()) bd().classList.add('open');
                    }
                @endif
            })();
        </script>
    @endpush
@endonce
