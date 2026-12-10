# Pengiriman WhatsApp di server

Notifikasi Henkaten dan rangkuman harian dikirim lewat worker. Jika default queue
masih `sync`, job WhatsApp memakai koneksi `database` agar error gateway tidak
membatalkan input Henkaten. Koneksi antrean lain seperti Redis tetap dihormati.

## Saat deploy

1. Pastikan tabel `jobs` dan `failed_jobs` tersedia. Jalankan migration baru
   pencatatan status sebelum menjalankan worker versi terbaru:

   ```sh
   php81 artisan migrate --path=database/migrations/2026_10_26_000001_create_whatsapp_deliveries_table.php
   ```
2. Gunakan satu deklarasi `QUEUE_CONNECTION=database` di `.env` server.
3. Jalankan `php81 artisan config:cache` dan `php81 artisan queue:restart`.
4. Jalankan worker berikut sebagai service melalui Supervisor atau pengelola
   proses server. Ganti path project dan PHP sesuai instalasi server:

   ```sh
   cd /path/project/henkaten
   php81 artisan queue:work database --sleep=3 --tries=3 --timeout=30
   ```

Worker harus terus berjalan dan dinyalakan kembali otomatis setelah deploy
atau restart server. Cron `schedule:run` tetap dipakai untuk menjadwalkan
rangkuman pukul 07.30 WIB; worker memproses pesan yang masuk ke antrean.

Setiap origin aktif dengan grup WA terpasang mendapat satu rekap per hari,
termasuk saat total kasus kemarin nol. Bagian pengingat hanya muncul jika ada
kasus yang sudah menunggu lebih dari 24 jam.

Untuk menjalankan rekap hari ini secara manual setelah deploy:

```sh
php81 artisan send:whatsapp
```

Command ini memasukkan pesan ke antrean. Origin yang sudah masuk antrean hari
ini dilewati selama cache yang sama masih berlaku.

Jika migration pencatatan WA sebelumnya gagal saat membuat foreign key
(`errno: 150`), pasang versi migration terbaru lalu jalankan ulang perintah
`migrate --path` di atas. Migration mengikuti charset/collation `henkatens.id`
dan melengkapi foreign key pada tabel yang sudah terbuat sebagian, tanpa
menghapus isinya. Tidak perlu drop tabel atau konversi database lama.

## Monitor terbatas untuk NPK 111100

Di modal detail abnormality halaman Line/Dashboard, tab Abnormality menampilkan
status alert awal; tab Penanganan menampilkan notifikasi penanganan/approval.
Tombol Segarkan mengambil status terbaru. User lain tidak melihat bagian ini
dan endpoint-nya menolak akses mereka. Hak akses origin tetap berlaku.

Status Diterima gateway hanya muncul jika respons FastWA memberi konfirmasi
positif; ini bukan bukti pesan dibaca atau masuk ke grup WhatsApp. Respons yang
tidak dikenal ditandai belum terkonfirmasi dan tidak ditawari kirim ulang.
Pengiriman gagal dapat dimasukkan kembali ke antrean lewat tombol Kirim ulang.
Pesan dan tujuan memakai catatan asli, bukan data dari browser.

Catatan dimulai setelah fitur ini dipasang. Pesan lama dan job yang sudah
mengantre sebelum deploy tidak otomatis memiliki catatan pengiriman. Rangkuman
harian tidak ditampilkan di monitor per abnormality ini.

## Jika gateway berkata "Perangkat tidak ditemukan"

Periksa perangkat pengirim di dashboard gateway: perangkat harus terdaftar,
terhubung, dan cocok dengan API key yang digunakan. Periksa `WHATSAPP_API_URL`
dan `WHATSAPP_API_KEY` di server. Setelah mengubah `.env`, jalankan
`php81 artisan config:cache` dan `php81 artisan queue:restart` lagi.

Kegagalan pengiriman dicoba hingga 3 kali, dengan jeda 60 lalu 300 detik.
Henkaten yang sudah tersimpan tetap ada. Setelah perangkat diperbaiki, lihat
`php81 artisan queue:failed`, lalu ulangi job WA yang diperlukan dengan
`php81 artisan queue:retry <id-job>` tanpa menginput Henkaten lagi.
