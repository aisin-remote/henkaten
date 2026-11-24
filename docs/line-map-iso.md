# Denah ISO halaman Line

## Hubungkan Master Mesin

Pada Master Mesin, tambah atau ubah mesin, pilih line, lalu pilih **Objek pada map**
dari denah atau daftar objek. Pengaitan ini opsional. Satu objek pada satu line
hanya boleh dikaitkan ke satu mesin. Setelah itu pilih mesin tersebut saat
melaporkan Henkaten MACHINE.

Objek yang punya kasus terbuka berkedip kuning untuk Henkaten atau merah untuk
Stop, baik di Denah maupun Iso. Beberapa kasus pada mesin yang sama digabung,
dengan Stop sebagai prioritas. Kasus menunggu approval masih berkedip; kedip
berhenti setelah troubleshoot dan approval yang diwajibkan lengkap. Status
overall line yang ditahan sampai akhir shift tidak menahan alarm per mesin.
Kasus tanpa pilihan mesin tidak menyalakan semua objek di map.

Pembaruan indikator memakai sinyal SSE yang sama dengan dashboard, lalu mengambil
status mesin line saja. Tidak memuat ulang form atau halaman. Ada sinkronisasi
cadangan setiap menit ketika tab terlihat. Tombol **Jeda kedip** menghentikan
animasi dengan warna peringatan tetap terlihat; preferensi reduced motion juga
dihormati.

Tautan menyimpan identitas gambar dan tapak objek. Mesin yang pindah line perlu
dipilihkan objek baru. Jika gambar atau tapak berubah, tautan lama diabaikan agar
tidak menandai objek yang salah. Denah tanpa model objek tetap bisa dipakai
seperti semula; mesin bisa didaftarkan tanpa tautan map.

Migration tambahan hanya membuat `machine_map_positions` dan tidak mengubah
tabel lama atau charset database:

```sh
php81 artisan migrate --path=database/migrations/2026_11_24_000002_create_machine_map_positions.php
php81 artisan route:clear
```

## Sumber denah

Tapak mesin, chute, meja, dan conveyor ditelusuri dari gambar denah di
`public/assets/images`. Posisi operator tetap berasal dari koordinat pos yang
dipakai tampilan Denah. Kode dan tulisan asli diproyeksikan ke permukaan objek.
Tinggi objek adalah ilustrasi; denah tidak menyediakan ukuran tinggi mesin.

Model mengikuti 28 gambar denah yang tersedia. Gambar yang belum dimodelkan,
hilang, atau berubah setelah build memakai tampilan Denah. Hash gambar diperiksa
agar model lama tidak ditampilkan untuk gambar baru dengan nama yang sama.

## Model mesin

Denah hanya menyimpan tapak dan nama. Tiap tapak dibangun menjadi model khas
jenisnya (`tools/anatomy/mesin.mjs`): chute = rak alir miring berroller dan
tote, press = rangka C dengan ram dan tombol dua tangan, CNC = kabin berpintu
jendela dengan panel kontrol, mesin = sel otomasi berkaca dengan HMI, tester =
kabinet dengan fixture dan monitor, meja/meja assy/meja inspeksi, conveyor,
bin/troli, panel listrik, robot. Ukurannya mengikuti tapak; rupa persis tiap
unit tidak tersedia di denah. Lampu menara mengikuti status mesin line.

Peta bisa di-zoom dan diputar langsung dengan cursor: scroll = zoom, seret
kiri/kanan = putar 90 derajat tiap ~80 px, seret saat diperbesar = geser, klik
kanan atau Shift + seret = putar saat diperbesar, cubit dua jari = zoom, klik
dua kali = kembali. Klik patung operator memunculkan kartu namanya (foto,
pos, NPK, hadir); klik lagi, klik di luar, atau Esc menutupnya. Operator yang
ada di peta terlihat bekerja: lengan mengayun, kaki melangkah, badan
naik-turun, dan sesekali berjalan ke tapak terdekat lalu KEMBALI ke posnya.
Titik diamnya tetap pos aslinya, jadi peta tidak berbohong soal siapa di pos
mana. Urutan gambar dikunci di pos itu, jadi tujuannya dibatasi: berdiri 40 cm
di LUAR tepi tapak (bukan di tengahnya), jalan 60 cm - 2,5 m, jalurnya tidak
memotong tapak lain, dan hanya ke arah penonton atau menyamping -- kalau
menjauh, patungnya tetap tergambar di atas mesin yang dilewatinya dan terlihat
seperti naik ke atas mesin. Operator yang tidak punya tujuan bersih tetap
bekerja di posnya. Semua murni CSS;
yang diam cuma kalau line stop/off. Yang belum scan ikut bergerak, tandanya
tetap dari patungnya yang redup. Mesin ikut hidup selama `status_machine` jalan: ram press
menekan lalu naik, lengan robot mengayun, layar HMI berkedip. Lampu menara
berdenyut mengikuti statusnya, henkaten/stop lebih cepat. Tote di conveyor
hanyut mengikuti sabuk: arah layarnya beda tiap sudut pandang, jadi
pergeserannya dihitung saat build dan ditaruh di `--dx`/`--dy` tiap tote.
Tombol di pojok peta tetap ada untuk papan ketik. Keempat
arah dibangun offline: `AS1.json` (arah 0), `AS1@1.json` .. `AS1@3.json`, dan
`worker@N.svg`. Halaman memuat arah `?arah=N`; tombol putar mengambil halaman
yang sama dengan arah lain sekali, lalu menyimpannya di memori.

Operator memakai model manusia berproporsi ramping, seragam navy, sepatu kerja,
dan helm biru. Bayangan permukaannya dihitung dari mesh saat build, lalu disimpan
sebagai SVG untuk empat sudut pandang. Tinggi model 16,5 unit dunia, sedikit
lebih kecil dari model sebelumnya (17 unit). Warna status MAN ditampilkan pada
cincin di kaki, tanpa mengganti warna helm atau seragam. Posisi, kartu identitas,
kehadiran, dan animasi memakai data serta handler yang sama seperti sebelumnya.

Jenis dan nama tiap tapak ada di `tools/anatomy/jenis.json`, dibaca dari
denahnya (bukan OCR) dan dikunci ke sha256 gambar. Tapak tanpa bacaan, atau
yang bentuknya bukan persegi (conveyor U, chute miring), tetap digambar sebagai
balok bertekstur denah.

Jika gambar denah diperbarui, jalankan di komputer pengembangan:

```sh
python tools/anatomy/extract_layouts.py
node tools/anatomy/line-floor.mjs
```

Lalu perbarui entri gambar itu di `jenis.json` (urutan sesuai `objects` di
`layouts.json`; lembar bernomor bisa dibuat dengan menggambar `bounds` tiap
objek di atas denahnya). Selama belum diperbarui, denah itu tampil sebagai balok.

Extractor memerlukan Pillow (`python -m pip install Pillow`). Node memakai kit
Anatomy lokal dan modul bawaan, tanpa paket npm tambahan. Commit hasil di
`tools/anatomy/layouts.json`, `resources/maps/`, dan `public/css/anatomy-iso.css`.
Server Laravel membaca model satu gambar per request; tidak menjalankan Python
atau Node. Untuk gambar dengan nama baru, tambahkan namanya ke pemilihan input
extractor dan tinjau hasil terhadap sumber sebelum deploy.

Pemeriksaan:

```sh
python tools/anatomy/test_layouts.py
node --test tests/Browser/line-map-worker.test.mjs
php81 artisan test --filter=LineMapIso
```

Preview lokal memakai Blade/CSS produksi dan operator contoh, tanpa database:

```sh
php81 tests/Browser/render-line-map.php
php81 tests/Browser/render-line-map.php --dark
node tests/Browser/serve-line-map.cjs
```

Buka `http://127.0.0.1:8019/` atau `http://127.0.0.1:8019/?dark`.
