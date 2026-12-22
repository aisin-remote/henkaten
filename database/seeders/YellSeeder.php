<?php

namespace Database\Seeders;

use App\Models\Yell;
use Carbon\Carbon;
use Illuminate\Database\Seeder;

class YellSeeder extends Seeder
{
    public function run(): void
    {
        $yells = [
            1 => ['Lakukan SCW bila terjadi abnormal.', 'Lakukan SCW bila terjadi abnormal.', 'Lakukan SCW bila terjadi abnormal.'],
            2 => ['Angkat benda berat dengan cara yang benar.', 'Jangan gunakan api di area dilarang api.', 'Lakukan "One Cycle Progress" sebelum berhenti bekerja.'],
            3 => ['Lakukan cek safety device dan emergency stop sebelum bekerja.', 'Kendaraan yang dipakai kerja sesuai dengan standart.', 'Selalu berkonsentrasi dalam bekerja.'],
            4 => ['Berjalan di jalur pejalan kaki.', 'Tempatkan Bahan B3 pada tempat yang sudah ditentukan.', 'Letakkan part sesuai dengan tempat dan name plate.'],
            5 => ['Kunci kedua roda trolley saat berhenti.', 'Matikan kipas angin dan lampu ketika tidak dipakai.', 'Beri tag atau marking merah pada part NG.'],
            6 => ['Lakukan pekerjaan sesuai dengan WI/S.', 'Jangan menutupi APAR dengan benda lain.', 'Tidak ngobrol saat melakukan proses produksi.'],
            7 => ['Pekerjaan abnormal hanya dilakukan oleh MP yang sudah ditunjuk.', 'Berdoa sebelum berkendara.', 'Masukan part/packing ke dalam box NG.'],
            8 => ['Tidak membawa part yang melebihi pandangan mata.', 'Lapor atasan ketika ada kabel terkelupas.', 'Tidak mencampur part NG dan OK dalam satu box.'],
            9 => ['Tengok kanan kiri sebelum menyeberang.', 'Bahan B3 harus ada MSDS, bila tidak ada segera SCW.', 'Update papan hentikan setiap awal shift.'],
            10 => ['Tidak menaiki kereta atau trolley.', 'Matikan mesin ketika tidak dipakai.', 'Gunakan lampu andon untuk memanggil atasan.'],
            11 => ['Tidak berlari di dalam pabrik.', 'Bersihkan tumpahan atau ceceran bahan B3.', 'Next proses adalah customer.'],
            12 => ['Menggunakan body harness ketika kerja di ketinggian.', 'Jangan meletakkan benda lain di depan box panel.', 'Lakukan pengecekan periodik sesuai standardnya.'],
            13 => ['Tidak menumpuk barang melebihi standart ketinggiannya.', 'Pastikan surat-surat kendaraan dan SIM masih berlaku.', 'Tidak ngobrol saat berproduksi.'],
            14 => ['Tidak memasuki area berpagar atau bahaya tanpa memasang LoTo.', 'Laporkan atasan jika melihat kebocoran oli atau coolant.', 'Beri marking pada part yang sudah dilakukan pengecekan.'],
            15 => ['Tidak mengoperasikan HP sambil berjalan.', 'Matikan laptop ketika tidak dipakai.', 'Lakukan preventive mesin dan mould sesuai standard waktunya.'],
            16 => ['Tidak duduk di chute atau kereta.', 'Teriak yang kencang ketika melihat api.', 'Lakukan pekerjaan sesuai dengan WI/S.'],
            17 => ['Lakukan 3F bila ada keluhan atau kecemasan dalam bekerja.', 'Hati-hati dalam berkendara saat hujan.', 'Pastikan part OK sebelum dikirim ke next proses.'],
            18 => ['Lakukan SCW bila terjadi abnormal.', 'Lakukan SCW bila terjadi abnormal.', 'Lakukan SCW bila terjadi abnormal.'],
            19 => ['Gunakan APD yang sesuai ketika masuk area kerja.', 'Segera lapor atasan jika terkena cipratan bahan B3 ke mata.', 'Tidak menggunakan tool yang rusak.'],
            20 => ['Jangan dibawah objek yang sedang loading atau tergantung.', 'Improve line stop untuk meningkatkan efisiensi (hemat waktu - hemat listrik).', 'Lakukan first quality check sebelum produksi dalam jumlah banyak.'],
            21 => ['Tidak memasukkan tangan ke saku celana ketika berjalan.', 'Bersihkan kipas angin sesuai standartnya.', 'Isi cek sheet parameter di awal shift.'],
            22 => ['Jangan menyentuh benda yang sedang bergerak.', 'Pastikan paham kondisi jalan saat berkendara.', 'Lakukan 3 point check sebelum mengambil atau melekatkan part.'],
            23 => ['Jangan menyentuh benda yang akan bergerak.', 'Tidak mencolok charger HP di sembarang tempat.', 'Lakukan cek mesin secara berkala sesuai ketentuannya.'],
            24 => ['Jangan palingkan mata dari tangan yang sedang bekerja.', 'Gunakan Helm yang sesuai standart.', 'Tidak menjalankan proses produksi yang bukan menjadi tugasnya.'],
            25 => ['Pegang hand rail ketika naik turun tangga.', 'Buang sampah sesuai dengan tempatnya.', 'Lakukan pengecekan part secara periodik saat bekerja.'],
            26 => ['Tidak berdiri atau berjalan di atas roller.', 'Matikan kipas ketika tidak dipakai.', 'Cuci muka bila mengantuk.'],
            27 => ['Lakukan pengecekan sling tiap awal shift.', 'Tidak meletakkan barang mudah terbakar di area panas.', 'Lakukan cek alat ukur sebelum dipakai.'],
            28 => ['Tidak mengoperasikan mesin yang bukan tugasnya.', 'Utamakan keselamatan bukan kecepatan.', 'Lakukan pekerjaan sesuai dengan WI/S.'],
            29 => ['Tidak masuk jalur merah, jalur forklift dan truck (selain PIC).', 'Tidak memakai bahan B3 bila belum mengerti MSDSnya.', 'Utamakan kualitas bukan kuantitas.'],
            30 => ['Irregular job harus mendapat pengarahan dari minimal leader.', 'Tidak men-setting kipas terlalu kencang.', 'Tidak mengoperasikan HP saat produksi.'],
            31 => ['Tidak menggunakan cutter yang tidak teregistrasi.', 'Membantu mencari APAR jika terjadi kebakaran di area kerja.', 'Tidak melakukan repair part tanpa perintah atasan.'],
        ];

        foreach ($yells as $day => [$item1, $item2, $item3]) {
            // Mengikuti konvensi YellController: bulan Januari tahun 2000 dipakai sebagai penyimpanan netral (1..31)
            $date = Carbon::create(2000, 1, $day)->toDateString();
            $existing = Yell::whereDay('date', $day)->first();

            $payload = [
                'item_no_1' => $item1,
                'item_no_2' => $item2,
                'item_no_3' => $item3,
                'name' => mb_substr($item1, 0, 100),
                'date' => $date,
            ];

            if ($existing) {
                $existing->update($payload);
            } else {
                Yell::create($payload);
            }
        }
    }
}
