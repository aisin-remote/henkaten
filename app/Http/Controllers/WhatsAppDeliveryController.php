<?php

namespace App\Http\Controllers;

use App\Jobs\SendWhatsAppNotification;
use App\Models\Henkaten;
use App\Models\WhatsAppDelivery;
use Illuminate\Support\Facades\DB;

class WhatsAppDeliveryController extends Controller
{
    private function authorizeIncident(Henkaten $incident): void
    {
        $user = auth()->user();
        abort_unless($user->canInspectWhatsApp(), 403);
        $incident->loadMissing('line');
        abort_unless($incident->line && in_array((string) $incident->line->origin_id,
            array_map('strval', $user->activeOriginIds()), true), 403);
    }

    public function index(Henkaten $henkaten)
    {
        $this->authorizeIncident($henkaten);
        $labels = [
            'queued' => 'Mengantre', 'sending' => 'Sedang diproses',
            'retrying' => 'Menunggu percobaan ulang', 'accepted' => 'Diterima gateway',
            'failed' => 'Gagal', 'unconfirmed' => 'Respons gateway belum terkonfirmasi',
        ];
        $deliveries = WhatsAppDelivery::where('henkaten_id', $henkaten->id)->latest()->limit(20)->get();

        return response()->json(['deliveries' => $deliveries->map(fn ($delivery) => [
            'id' => $delivery->id, 'kind' => $delivery->kind, 'status' => $delivery->status,
            'label' => $labels[$delivery->status] ?? 'Belum diketahui',
            'attempts' => $delivery->attempts, 'error' => $delivery->last_error,
            'time' => ($delivery->accepted_at ?? $delivery->failed_at ?? $delivery->last_attempt_at ?? $delivery->created_at)
                ->timezone(config('app.timezone'))->format('d-m-Y H:i'),
            'retry_url' => $delivery->status === 'failed' ? route('whatsapp-deliveries.retry', $delivery->id) : null,
        ])]);
    }

    public function retry(WhatsAppDelivery $delivery)
    {
        $this->authorizeIncident($delivery->henkaten);

        return DB::transaction(function () use ($delivery) {
            $current = WhatsAppDelivery::whereKey($delivery->id)->lockForUpdate()->firstOrFail();
            if ($current->status !== 'failed') {
                return response()->json(['message' => 'Status pengiriman sudah berubah. Silakan segarkan.'], 409);
            }
            $current->update(['status' => 'queued', 'failed_at' => null, 'last_error' => null]);
            SendWhatsAppNotification::dispatch($current->message, $current->phone, $current->id)->afterCommit();

            return response()->json(['message' => 'Pesan dimasukkan kembali ke antrean.'], 202);
        });
    }
}
