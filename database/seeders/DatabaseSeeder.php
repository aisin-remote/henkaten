<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * Seed the application's database.
     *
     * Jalankan master data saja:
     *   php artisan db:seed --class=OriginSeeder
     *   php artisan db:seed --class=ShiftSeeder
     *   php artisan db:seed --class=UserSeeder
     *   php artisan db:seed --class=ThemeSeeder
     *   php artisan db:seed --class=YellSeeder
     *   php artisan db:seed --class=ShopfloorSeeder
     *
     * Jalankan data operasional contoh untuk development:
     *   php artisan db:seed --class=DevOperationalSeeder
     */
    public function run(): void
    {
        $this->call([
            OriginSeeder::class,
            ShiftSeeder::class,
            UserSeeder::class,
            ThemeSeeder::class,
            YellSeeder::class,
            ShopfloorSeeder::class,
        ]);

        // Data sampel operasional (planning, absensi, briefing, kasus Henkaten)
        // hanya otomatis di-seed pada environment local/testing.
        if (app()->environment(['local', 'testing'])) {
            $this->call([
                DevOperationalSeeder::class,
            ]);
        }
    }
}
