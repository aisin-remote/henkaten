<?php

namespace App\Console\Commands;

use App\Jobs\SendWhatsAppNotification;
use App\Models\Henkaten;
use App\Models\Origin;
use App\Services\WhatsAppMessage;
use App\Services\WhatsAppGroups;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;

class SendWhatsapp extends Command
{
    protected $signature = 'send:whatsapp';

    protected $description = 'Kirim ringkasan harian dan pengingat Henkaten yang menunggu lebih dari 24 jam';

    public function handle(): int
    {
        if (!config('services.whatsapp.url') || !config('services.whatsapp.api_key')) {
            $this->warn('Konfigurasi gateway WhatsApp belum lengkap; pengingat dilewati.');

            return self::SUCCESS;
        }

        $now = Carbon::now('Asia/Jakarta');
        $date = $now->copy()->subDay()->startOfDay();
        $groups = WhatsAppGroups::all();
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

            $pending = Henkaten::with(['line', 'troubleshoot', 'approval', 'qualityInspection', 'reference'])
                ->whereHas('line', fn ($query) => $query->where('origin_id', $originId))
                ->where(function ($q) {
                    $q->whereDoesntHave('approval', fn ($approval) => $approval->lengkap())
                        ->orWhere(fn ($new) => $new->needsQualityAction());
                })
                ->get()
                ->map(function ($incident) {
                    // Ada kolom lama bernama approval juga; ambil relasinya secara eksplisit.
                    $approval = $incident->getRelation('approval');
                    $isLegacy = (bool) $approval?->is_legacy;
                    $qi = $incident->qualityInspection;
                    $stage = 'Waiting Troubleshoot';
                    $since = $incident->created_at ?? $incident->date;

                    if (! $incident->troubleshoot) {
                        $stage = 'Waiting Troubleshoot';
                        $since = $incident->created_at ?? $incident->date;
                    } elseif ($isLegacy) {
                        $stage = 'Waiting Approval LDR';
                        $since = $incident->troubleshoot->created_at;
                        if (filled($approval?->ldr)) {
                            $stage = filled($approval->spv) ? 'Waiting Approval MGR' : 'Waiting Approval SPV';
                            // shortcut: data lama hanya menyimpan updated_at approval,
                            // bukan timestamp per tanda tangan. Gunakan perubahan terakhir.
                            $since = $approval->updated_at;
                        }
                    } elseif (! filled($approval?->jp)) {
                        $stage = 'Waiting Approval JP';
                        $since = $incident->troubleshoot->created_at;
                    } elseif (! $qi || $qi->status === 'pending') {
                        $stage = 'Pending Quality Approval';
                        $since = $qi?->inspected_at ?? $approval?->jp_approved_at ?? $incident->troubleshoot->created_at;
                    }

                    return [
                        'incident' => $incident,
                        'stage' => $stage,
                        'since' => $since ? Carbon::parse($since, config('app.timezone'))->timezone('Asia/Jakarta') : null,
                    ];
                })
                ->filter(fn ($item) => $item['since'] && $item['since']->lt($now->copy()->subHours(24)))
                ->sortBy(fn ($item) => $item['since']->timestamp)
                ->values();

            // Satu rangkuman per origin per hari, termasuk saat command dipanggil ulang.
            $key = 'whatsapp:daily:'.$originId.':'.$now->toDateString();
            $lock = Cache::lock($key.':lock', 120);
            if (!$lock->get()) {
                continue;
            }

            try {
                if (Cache::has($key)) {
                    continue;
                }

                SendWhatsAppNotification::dispatch(
                    WhatsAppMessage::dailySummary(
                        $origin->name,
                        $date,
                        $daily->count(),
                        $daily->where('is_done', '1')->count(),
                        $daily->where('is_done', '0')->count(),
                        $pending,
                        $now
                    ),
                    $phone
                );
                Cache::put($key, true, $now->copy()->addDays(2));
                $sent++;
            } finally {
                $lock->release();
            }
        }

        $this->info("{$sent} ringkasan WhatsApp dimasukkan ke antrean.");

        return self::SUCCESS;
    }
}
