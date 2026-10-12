<?php

namespace App\Console\Commands;

use App\Jobs\SendWhatsAppNotification;
use App\Models\Henkaten;
use App\Models\Origin;
use App\Services\WhatsAppMessage;
use Carbon\Carbon;
use Illuminate\Console\Command;

class SendWhatsapp extends Command
{
    protected $signature = 'send:whatsapp';

    protected $description = 'Kirim ringkasan Henkaten harian melalui WhatsApp';

    public function handle(): int
    {
        $date = Carbon::yesterday();
        $groups = collect(config('services.whatsapp.groups', []))->filter();
        $sent = 0;

        foreach ($groups as $originId => $phone) {
            $origin = Origin::find($originId);

            if (!$origin) {
                $this->warn("Origin {$originId} tidak ditemukan; ringkasan dilewati.");
                continue;
            }

            $daily = Henkaten::with(['line', 'troubleshoot'])
                ->whereDate('date', $date->toDateString())
                ->whereHas('line', fn ($query) => $query->where('origin_id', $originId))
                ->get();

            $pending = Henkaten::with(['line', 'troubleshoot'])
                ->where('is_done', '0')
                ->whereHas('line', fn ($query) => $query->where('origin_id', $originId))
                ->oldest('date')
                ->get();

            SendWhatsAppNotification::dispatch(
                WhatsAppMessage::dailySummary(
                    $origin->name,
                    $date,
                    $daily->count(),
                    $daily->where('is_done', '1')->count(),
                    $daily->where('is_done', '0')->count(),
                    $pending
                ),
                $phone
            );

            $sent++;
        }

        $this->info("{$sent} ringkasan WhatsApp dimasukkan ke antrean.");

        return self::SUCCESS;
    }
}
