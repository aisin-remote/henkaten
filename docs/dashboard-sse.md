# SSE Dashboard

Dashboard dan peta mesin berbagi endpoint SSE. Dashboard hanya memuat ulang data setelah event `DashboardUpdated`. Heartbeat tidak memicu refresh. Saat tab dashboard disembunyikan, koneksi ditutup; saat dibuka lagi, browser mengirim ID event terakhir agar perubahan yang terlewat bisa dimuat.

Endpoint membaca versi dari cache yang dibagikan semua worker. Secara bawaan `DASHBOARD_SSE_SECONDS=0` membuat endpoint memeriksa versi sekali lalu langsung melepas worker PHP. EventSource di browser menyambung ulang setelah 3 detik. Jika versi tetap sama, browser tidak perlu memuat ulang data.

Untuk instalasi lama, ubah nilai eksplisit `DASHBOARD_SSE_SECONDS=25` di `.env` menjadi `0` dan perbarui cache konfigurasi dengan `php artisan config:cache`. Cek di Network saat Dashboard terbuka. Request `dashboard/stream` seharusnya selesai singkat dan berulang, termasuk ketika data tidak berubah.

Durasi 1–25 detik tetap tersedia untuk server dengan kapasitas memadai. Setiap koneksi terbuka memakai satu worker PHP-FPM sehingga permintaan halaman bisa mengantre saat banyak layar aktif. Mode ini mengirim heartbeat setiap 10 detik dan membutuhkan proxy tanpa buffering atau kompresi pada endpoint stream.
