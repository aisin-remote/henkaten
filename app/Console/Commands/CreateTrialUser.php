<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

class CreateTrialUser extends Command
{
    protected $signature = 'trial:create-user {npk=999900} {--name=Trial Sister Company}';
    protected $description = 'Create a trial login whose transactions stay in the browser';

    public function handle(): int
    {
        $npk = (string) $this->argument('npk');
        if (! preg_match('/\A[0-9]{6}\z/', $npk) || $npk === User::SYSTEM_ADMIN_NPK) {
            $this->error('Gunakan NPK enam digit selain NPK admin.');

            return self::FAILURE;
        }
        if (! Schema::hasColumn('users', 'is_trial')) {
            $this->error('Jalankan migration is_trial terlebih dahulu.');

            return self::FAILURE;
        }
        if (User::where('npk', $npk)->exists()) {
            $this->error('NPK sudah digunakan. Akun yang ada tidak diubah.');

            return self::FAILURE;
        }

        $password = Str::random(20);
        User::create([
            'name' => mb_substr(trim($this->option('name')) ?: 'Trial Sister Company', 0, 100),
            'npk' => $npk,
            'role' => 'MGR',
            'origin_id' => '[]',
            'password' => bcrypt($password),
            'is_trial' => true,
        ]);

        $this->info('Akun trial berhasil dibuat. Simpan password ini sebelum menutup terminal.');
        $this->line("NPK: {$npk}");
        $this->line("Password: {$password}");

        return self::SUCCESS;
    }
}
