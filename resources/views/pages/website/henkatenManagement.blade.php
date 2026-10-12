@extends('layouts.root.main')

@section('main')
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

    @php
        $total = $henkatenManagements->count();
        $perTabel = $henkatenManagements->groupBy('table_no');
        $per4M = $henkatenManagements->groupBy('4M');
    @endphp

    <div class="toolbar">
        <div class="me-auto">
            <h1>Henkaten Management</h1>
            <div class="sub">Daftar item henkaten per tabel</div>
        </div>

        <div class="search">
            <i class="ti ti-search"></i>
            <input type="search" class="form-control form-control-sm" id="cariItem" placeholder="Cari item..."
                aria-label="Cari item henkaten">
        </div>

        <a class="btn btn-light" href="{{ asset('template/henkaten_management_template.xlsx') }}" download>
            <i class="ti ti-download"></i> Template
        </a>

        <button type="button" class="btn btn-light" data-bs-toggle="modal" data-bs-target="#modalImport">
            <i class="ti ti-file-import"></i> Import
        </button>

        <button type="button" class="btn btn-primary" data-drawer>
            <i class="ti ti-plus"></i> Tambah item
        </button>
    </div>

    <div class="kpis">
        <div class="kpi">
            <div class="k">Total item</div>
            <div class="v">{{ $total }}</div>
            <div class="d">terdaftar di origin ini</div>
        </div>
        <div class="kpi">
            <div class="k">Tabel</div>
            <div class="v">{{ $perTabel->count() }}</div>
            <div class="d">nomor tabel dipakai</div>
        </div>
        <div class="kpi">
            <div class="k">Kategori 4M</div>
            <div class="v">{{ $per4M->count() }}<span
                    style="font-size:16px;font-weight:700;color:var(--c-ink-muted)">/4</span></div>
            <div class="d">
                @php $kosong = collect(['man', 'method', 'machine', 'material'])->diff($per4M->keys()); @endphp
                {{ $kosong->isEmpty() ? 'semua terisi' : $kosong->implode(', ') . ' belum ada' }}
            </div>
        </div>
        <div class="kpi">
            <div class="k">Terbanyak</div>
            <div class="v" style="font-size:24px">
                {{ $per4M->isEmpty() ? '—' : strtoupper($per4M->sortByDesc(fn($g) => count($g))->keys()->first()) }}
            </div>
            <div class="d">kategori paling sering</div>
        </div>
    </div>

    <div class="card">
        <div class="table-responsive">
            <table class="table" id="tabelItem">
                <thead>
                    <tr>
                        <th>Tabel</th>
                        <th>4M</th>
                        <th>Item henkaten</th>
                        <th class="text-end">Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($henkatenManagements as $master)
                        @php
                            $warna4M = [
                                'man' => 'bg-light-info',
                                'method' => 'bg-light-warning',
                                'machine' => 'bg-light-danger',
                                'material' => 'bg-light-success',
                            ][$master->{'4M'}] ?? 'bg-light-secondary';
                        @endphp
                        <tr>
                            <td>
                                <span class="actualTable" data-table-id="{{ $master->table_no }}">
                                    <b>{{ $master->table_no }}</b>
                                </span>
                                <input type="text" class="form-control form-control-sm editTable" style="display:none"
                                    aria-label="Nomor tabel">
                            </td>
                            <td>
                                <span class="actual4M" data-type-id="{{ $master->{'4M'} }}">
                                    <span class="badge {{ $warna4M }}">{{ strtoupper($master->{'4M'}) }}</span>
                                </span>
                                <select class="form-select form-select-sm edit4M" style="display:none"
                                    aria-label="Kategori 4M">
                                    @foreach (['man', 'method', 'machine', 'material'] as $opsi)
                                        <option value="{{ $opsi }}" @selected($master->{'4M'} === $opsi)>
                                            {{ strtoupper($opsi) }}
                                        </option>
                                    @endforeach
                                </select>
                            </td>
                            <td>
                                <span class="actualItem"
                                    data-item-id="{{ $master->henkaten_item }}">{{ $master->henkaten_item }}</span>
                                <input type="text" class="form-control form-control-sm editItem" style="display:none"
                                    aria-label="Item henkaten">
                            </td>
                            <td class="text-end text-nowrap">
                                <span class="row-act">
                                    <button class="btn btn-sm btn-light-secondary edit" aria-label="Ubah">
                                        <i class="ti ti-pencil"></i>
                                    </button>
                                </span>
                                <button class="btn btn-sm btn-success save" style="display:none" aria-label="Simpan">
                                    <i class="ti ti-check"></i>
                                </button>
                                <button class="btn btn-sm btn-light cancel" style="display:none" aria-label="Batal">
                                    <i class="ti ti-x"></i>
                                </button>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="4">
                                <div class="empty">
                                    <i class="ti ti-clipboard-off"></i>
                                    <p>Belum ada item henkaten untuk origin ini.</p>
                                    <button type="button" class="btn btn-primary" data-drawer>
                                        <i class="ti ti-plus"></i> Tambah item pertama
                                    </button>
                                </div>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if ($total)
            <div class="card-header" style="border-bottom:0;border-top:1px solid var(--c-line)">
                <small class="text-muted"><span id="jumlahTampil">{{ $total }}</span> item</small>
                <form action="{{ route('henkatenManagement.remove') }}" method="POST"
                    onsubmit="return confirm('Hapus SELURUH item henkaten untuk origin ini? Tindakan ini tidak bisa dibatalkan.')">
                    @csrf
                    @method('DELETE')
                    <input type="hidden" name="origin_id" value="{{ $origin }}">
                    <button class="btn btn-sm btn-light-danger">
                        <i class="ti ti-trash"></i> Hapus semua
                    </button>
                </form>
            </div>
        @endif
    </div>

    {{-- panel tambah: menggantikan kartu form raksasa di atas tabel --}}
    <div class="drawer" data-form>
        <form action="{{ route('henkatenManagement.store') }}" method="POST" class="d-flex flex-column h-100">
            @csrf
            <input type="hidden" name="origin_id" value="{{ $origin }}">

            <div class="drawer-head">
                <div>
                    <h5 class="mb-0">Tambah item henkaten</h5>
                    <small class="text-muted">Bisa menambah beberapa baris sekaligus</small>
                </div>
                <button type="button" class="btn btn-light btn-sm" data-close aria-label="Tutup">
                    <i class="ti ti-x"></i>
                </button>
            </div>

            <div class="drawer-body">
                <div class="email-repeater">
                    <div data-repeater-list="repeater-group">
                        <div data-repeater-item>
                            <div class="mb-3">
                                <label class="form-label">Nomor tabel</label>
                                <input type="text" class="form-control" name="table_no" placeholder="Mis. 1" required>
                            </div>
                            <div class="mb-3">
                                <label class="form-label">Kategori 4M</label>
                                <select class="form-select" name="4M" required>
                                    <option value="">Pilih 4M</option>
                                    <option value="man">MAN</option>
                                    <option value="method">METHOD</option>
                                    <option value="machine">MACHINE</option>
                                    <option value="material">MATERIAL</option>
                                </select>
                            </div>
                            <div class="mb-3">
                                <label class="form-label">Item henkaten</label>
                                <input type="text" class="form-control" name="henkaten_item"
                                    placeholder="Mis. Operator baru" required>
                            </div>
                            <button type="button" data-repeater-delete class="btn btn-sm btn-light-danger mb-4">
                                <i class="ti ti-trash"></i> Hapus baris
                            </button>
                        </div>
                    </div>
                    <button type="button" data-repeater-create class="btn btn-light">
                        <i class="ti ti-plus"></i> Tambah baris
                    </button>
                </div>
            </div>

            <div class="drawer-foot">
                <button type="submit" class="btn btn-primary flex-fill">
                    <i class="ti ti-check"></i> Simpan
                </button>
                <button type="button" class="btn btn-light" data-close>Batal</button>
            </div>
        </form>
    </div>

    {{-- panel import --}}
    <div class="drawer" data-import>
        <form action="{{ route('henkaten.import') }}" method="POST" enctype="multipart/form-data"
            class="d-flex flex-column h-100">
            @csrf
            <input type="hidden" name="origin" value="{{ $origin }}">

            <div class="drawer-head">
                <div>
                    <h5 class="mb-0">Import item henkaten</h5>
                    <small class="text-muted">Berkas .xlsx atau .csv</small>
                </div>
                <button type="button" class="btn btn-light btn-sm" data-close aria-label="Tutup">
                    <i class="ti ti-x"></i>
                </button>
            </div>

            <div class="drawer-body">
                <div class="mb-3">
                    <label class="form-label">Berkas</label>
                    <input class="form-control" type="file" name="file" accept=".xlsx,.csv" required>
                </div>
                <p class="text-muted" style="font-size:13.5px">
                    Kolom yang dibaca: <b>Table No</b>, <b>Type</b>, <b>Henkaten Item</b>.
                    Baris dengan tabel &amp; item yang sama akan diperbarui, bukan diduplikasi.
                </p>
                <a class="btn btn-light" href="{{ asset('template/henkaten_management_template.xlsx') }}" download>
                    <i class="ti ti-download"></i> Unduh template
                </a>
            </div>

            <div class="drawer-foot">
                <button type="submit" class="btn btn-primary flex-fill">
                    <i class="ti ti-file-import"></i> Import
                </button>
                <button type="button" class="btn btn-light" data-close>Batal</button>
            </div>
        </form>
    </div>

    <div class="drawer-bd" id="bdHalaman"></div>

    {{-- modal import lama dipertahankan id-nya supaya tautan luar tidak mati --}}
    <div class="modal fade" id="modalImport" tabindex="-1" aria-hidden="true"></div>
@endsection

@push('scripts')
    <script>
        (function() {
            const bd = document.getElementById('bdHalaman');

            function tutupPanel() {
                document.querySelectorAll('.drawer').forEach(d => d.classList.remove('open'));
                bd.classList.remove('open');
            }

            function bukaPanel(sel) {
                const d = document.querySelector(sel);
                if (!d) return;
                d.classList.add('open');
                bd.classList.add('open');
            }

            document.addEventListener('click', e => {
                if (e.target.closest('[data-drawer]')) bukaPanel('[data-form]');
                // tombol Import memakai modal bawaan Bootstrap di markup lama;
                // di sini diarahkan ke panel geser yang sama bentuknya
                if (e.target.closest('[data-bs-target="#modalImport"]')) {
                    e.preventDefault();
                    bukaPanel('[data-import]');
                }
                if (e.target.closest('[data-close]')) tutupPanel();
            });
            bd.onclick = tutupPanel;
            document.addEventListener('keydown', e => {
                if (e.key === 'Escape') tutupPanel();
            });

            // Pencarian di sisi klien: datanya satu origin saja, jadi tidak perlu
            // DataTables hanya untuk menyaring beberapa puluh baris.
            const cari = document.getElementById('cariItem');
            const badan = document.querySelector('#tabelItem tbody');
            const jumlah = document.getElementById('jumlahTampil');

            if (cari && badan) {
                cari.addEventListener('input', () => {
                    const q = cari.value.trim().toLowerCase();
                    let tampil = 0;
                    badan.querySelectorAll('tr').forEach(tr => {
                        if (!tr.querySelector('.actualItem')) return; // baris kosong
                        const cocok = tr.innerText.toLowerCase().includes(q);
                        tr.hidden = !cocok;
                        if (cocok) tampil++;
                    });
                    if (jumlah) jumlah.textContent = tampil;
                });
            }
        })();

        function notif(type, message) {
            if (type === 'error') {
                iziToast.error({
                    title: 'Gagal',
                    message: message,
                    position: 'bottomRight'
                });
            } else {
                iziToast.success({
                    title: 'Berhasil',
                    message: message,
                    position: 'bottomRight'
                });
            }
        }

        $(function() {
            $(document).on('click', '#tabelItem .edit', function() {
                const $row = $(this).closest('tr');
                $row.find('.actualTable, .actual4M, .actualItem').hide();
                $row.find('.editTable').val($row.find('.actualTable').data('table-id')).show();
                $row.find('.edit4M').val($row.find('.actual4M').data('type-id')).show();
                $row.find('.editItem').val($row.find('.actualItem').data('item-id')).show();
                $row.find('.save, .cancel').show();
                $row.find('.row-act').hide();
            });

            $(document).on('click', '#tabelItem .cancel', function() {
                const $row = $(this).closest('tr');
                $row.find('.actualTable, .actual4M, .actualItem').show();
                $row.find('.editTable, .edit4M, .editItem, .save, .cancel').hide();
                $row.find('.row-act').show();
            });

            $(document).on('click', '#tabelItem .save', function() {
                const $row = $(this).closest('tr');
                const table = $row.find('.actualTable').data('table-id');
                const type = $row.find('.actual4M').data('type-id');
                const item = $row.find('.actualItem').data('item-id');
                const newTable = $row.find('.editTable').val();
                const newType = $row.find('.edit4M').val();
                const newItem = $row.find('.editItem').val();

                fetch(
                        `/henkatenManagement/edit/{{ $origin }}/${table}/${type}/${item}/${newTable}/${newType}/${newItem}`, {
                            headers: {
                                'Content-Type': 'application/json',
                                'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content')
                            }
                        })
                    .then(r => r.json())
                    .then(data => {
                        if (data.status !== 'success') return notif('error', data.message);

                        notif('success', data.message);
                        $row.find('.actualTable').attr('data-table-id', data.table).html('<b>' + data.table +
                            '</b>').show();
                        $row.find('.actual4M').attr('data-type-id', data.type)
                            .html('<span class="badge bg-light-secondary">' + String(data.type).toUpperCase() +
                                '</span>').show();
                        $row.find('.actualItem').attr('data-item-id', data.item).html(data.item).show();
                        $row.find('.editTable, .edit4M, .editItem, .save, .cancel').hide();
                        $row.find('.row-act').show();
                    })
                    .catch(e => notif('error', e.message));
            });
        });
    </script>
@endpush
