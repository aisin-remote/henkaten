# Rotasi planning mingguan

Cron yang sudah terpasang tetap dapat digunakan:

```cron
* * * * * /usr/bin/php81 /var/www/html/live/henkaten/artisan schedule:run >> /var/www/html/live/henkaten/storage/logs/scheduler.log 2>&1
0 3 * * 1 /usr/bin/php81 /var/www/html/live/henkaten/artisan employee:update-shifts-elc >> /dev/null 2>&1
0 3 * * 1 /usr/bin/php81 /var/www/html/live/henkaten/artisan employee:update-shifts >> /dev/null 2>&1
```

`schedule:run` tidak mendaftarkan rotasi planning; dua baris Senin memanggilnya langsung. `ORIGIN_ELC` memisahkan line ELC dari line lainnya. Tidak ada migrasi database untuk perbaikan ini.

Setelah deploy, jalankan `php81 artisan config:clear` agar konfigurasi baru `planning.elc_origin_id` terbaca. Jika server menggunakan config cache, buat ulang dengan `php81 artisan config:cache`. Nilainya tetap mengambil `ORIGIN_ELC` yang sudah ada, melalui config agar tidak hilang saat `.env` tidak dimuat pada runtime dengan config cache.

Command dan endpoint lama `/auto-update` memakai `WeeklyPlanningRotation` yang sama:

- Sumber adalah planning yang masih berlaku pada Minggu terakhir, bukan semua baris yang pernah berlaku minggu tersebut.
- Non-ELC: Shift 1 → Shift 3, Shift 2 → Shift 1, Shift 3 → Shift 2. ELC: Non Shift ↔ Shift 3.
- Operator, JP, dan MH disalin untuk Senin–Minggu berikutnya. Shift yang tidak termasuk rotasi dilewati tanpa menghapus riwayat.
- Planning tujuan yang sudah ada dipertahankan. Pos terisi pada shift yang sama atau bertumpang tindih tidak ditambah lagi. Operator yang sudah memiliki planning minggu tujuan tidak didaftarkan ulang.
- Pengulangan command tidak menambah duplikat. Lock pada baris line dipakai juga oleh proses buat, ubah, dan pindah planning.
- Jika sumber memiliki dua operator berbeda di pos dan shift yang sama, pos itu dilewati. Periksa peringatan `Planning rotation skipped positions with conflicting operators` di `storage/logs/laravel.log`, benarkan sumbernya, lalu jalankan ulang bila diperlukan.

## Memeriksa data live

Query berikut hanya membaca penempatan yang bertabrakan untuk DCAA02 pada minggu yang dilaporkan:

```sql
SELECT ea.id, ea.employee_id, e.npk, e.name, p.pos, s.name AS shift,
       ea.active_from, ea.expired_at, ea.created_at, ea.updated_at
FROM employee_active ea
JOIN lines l ON l.id = ea.line_id
JOIN positions p ON p.id = ea.pos_id
JOIN shifts s ON s.id = ea.shift_id
JOIN employees e ON e.id = ea.employee_id
WHERE l.name = 'DCAA02'
  AND ea.active_from <= '2026-11-15'
  AND ea.expired_at >= '2026-11-02'
ORDER BY ea.active_from, s.name, p.pos, ea.created_at, ea.id;
```

Tanggal pembuatan dan data minggu sebelumnya membantu membedakan salinan berulang, konflik sumber, dan perubahan manual. Cron saja tidak membuktikan penyebab baris yang sudah ada.

## Memperbaiki duplikat yang sudah tersimpan

Di Planning, buka line dan shift terkait, klik **Ubah**, pilih satu operator yang benar untuk setiap pos, lalu simpan. Form perbaikan menampilkan satu pilihan per pos dan peringatan bila ada duplikat; daftar baca tetap menampilkan semua baris agar masalah tidak disembunyikan. Pemilik planning menentukan operator mana yang dipertahankan.

Perbaikan kode tidak menghapus data live secara otomatis. Baris operator yang tetap dipilih dipertahankan beserta attendance-nya. Attendance pada duplikat identik (orang dan pos sama) dipindahkan ke baris yang dipertahankan. Jika operator berbeda yang hendak dihapus sudah memiliki attendance, penyimpanan ditolak agar data kehadirannya tidak terhapus melalui cascade; kasus tersebut membutuhkan koreksi data terarah oleh admin setelah memastikan penempatan yang benar.
