<?php

namespace Database\Seeders;

use App\Models\Theme;
use Illuminate\Database\Seeder;

class ThemeSeeder extends Seeder
{
    public const DEFAULT_THEMES = [
        'Zero Accident & Patuhi Prosedur LoTo',
        'Utamakan Kualitas, Stop-Call-Wait Saat Abnormal',
        'Disiplin 5R di Area Kerja Setiap Awal & Akhir Shift',
        'Cek APD & Safety Device Sebelum Menjalankan Mesin',
        'Kurangi Line Stop dengan Preventive Check Tepat Waktu',
        'Pastikan Part OK Sebelum Dikirim ke Proses Berikutnya',
    ];

    public function run(): void
    {
        foreach (self::DEFAULT_THEMES as $name) {
            Theme::firstOrCreate(['name' => $name]);
        }
    }
}
