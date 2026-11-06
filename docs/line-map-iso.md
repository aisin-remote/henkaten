# Denah ISO halaman Line

Tapak mesin, chute, meja, dan conveyor ditelusuri dari gambar denah di
`public/assets/images`. Posisi operator tetap berasal dari koordinat pos yang
dipakai tampilan Denah. Kode dan tulisan asli diproyeksikan ke permukaan objek.
Tinggi objek adalah ilustrasi; denah tidak menyediakan ukuran tinggi mesin.

Model mengikuti 28 gambar denah yang tersedia. Gambar yang belum dimodelkan,
hilang, atau berubah setelah build memakai tampilan Denah. Hash gambar diperiksa
agar model lama tidak ditampilkan untuk gambar baru dengan nama yang sama.

Jika gambar denah diperbarui, jalankan di komputer pengembangan:

```sh
python tools/anatomy/extract_layouts.py
node tools/anatomy/line-floor.mjs
```

Extractor memerlukan Pillow (`python -m pip install Pillow`). Node memakai kit
Anatomy lokal dan modul bawaan, tanpa paket npm tambahan. Commit hasil di
`tools/anatomy/layouts.json`, `resources/maps/`, dan `public/css/anatomy-iso.css`.
Server Laravel membaca model satu gambar per request; tidak menjalankan Python
atau Node. Untuk gambar dengan nama baru, tambahkan namanya ke pemilihan input
extractor dan tinjau hasil terhadap sumber sebelum deploy.

Pemeriksaan:

```sh
python tools/anatomy/test_layouts.py
php81 artisan test --filter=LineMapIso
```

Preview lokal memakai Blade/CSS produksi dan operator contoh, tanpa database:

```sh
php81 tests/Browser/render-line-map.php
php81 tests/Browser/render-line-map.php --dark
node tests/Browser/serve-line-map.cjs
```

Buka `http://127.0.0.1:8019/` atau `http://127.0.0.1:8019/?dark`.
