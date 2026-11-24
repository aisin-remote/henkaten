<?php

namespace App\Console\Commands;

use App\Models\Henkaten;
use App\Services\HenkatenNumber;
use Illuminate\Console\Command;

class AssignHenkatenNumbers extends Command
{
    protected $signature = 'henkaten:assign-numbers';

    protected $description = 'Isi nomor kasus untuk Henkaten lama tanpa mengubah isi dan tanggal kejadian';

    public function handle(): int
    {
        $count = 0;
        while (($batch = Henkaten::whereDoesntHave('reference')->with('line:id,name')
            ->orderBy('created_at')->orderBy('id')->limit(100)->get())->isNotEmpty()) {
            foreach ($batch as $incident) {
                HenkatenNumber::assign($incident);
                $count++;
            }
        }
        $this->info("{$count} nomor kasus berhasil diisi.");

        return self::SUCCESS;
    }
}
