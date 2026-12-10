# SSE Dashboard

Dashboard dan peta mesin berbagi endpoint SSE. Dashboard hanya memuat ulang data setelah event `DashboardUpdated`. Heartbeat tidak memicu refresh. Saat tab dashboard disembunyikan, koneksi ditutup; saat dibuka lagi, browser mengirim ID event terakhir agar perubahan yang terlewat bisa dimuat.

Endpoint membaca versi ringan dari cache, bukan query data dashboard. Gunakan cache yang dapat dibaca semua worker; untuk beberapa server aplikasi, gunakan cache bersama. Pada PHP-FPM, satu koneksi SSE tetap menggunakan satu worker selama terbuka. Batas bawaan 25 detik, dengan heartbeat setiap 10 detik dan sambung ulang setelah 3 detik. Uji bersama navigasi normal sebelum mengaktifkan banyak layar; proxy perlu meneruskan stream tanpa buffering atau kompresi untuk rute ini.

Jika pool PHP kecil, pendekkan `DASHBOARD_SSE_SECONDS`. Nilai `0` mengembalikan respons singkat. Setelah mengganti nilai di server dengan config cache, jalankan `php artisan config:cache`.
