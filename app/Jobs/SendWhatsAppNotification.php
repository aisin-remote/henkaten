<?php

namespace App\Jobs;

use App\Models\WhatsAppDelivery;
use Illuminate\Bus\Queueable;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Queue\SerializesModels;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use RuntimeException;
use Throwable;

class SendWhatsAppNotification implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public $tries = 3;

    // Nilai default menjaga kompatibilitas dengan job lama yang sudah mengantre.
    private ?string $deliveryId = null;

    public function __construct(
        private string $message,
        private string $phone,
        ?string $deliveryId = null
    ) {
        $this->deliveryId = $deliveryId;
        // SyncQueue Laravel 9 menjalankan job langsung, meski afterCommit=true.
        // WA harus lewat worker agar kegagalan gateway tidak membatalkan input.
        $connection = config('queue.default');
        $this->onConnection($connection === 'sync' ? 'database' : $connection);
        $this->afterCommit = true;
    }

    public function backoff(): array
    {
        return [60, 300];
    }

    /**
     * Execute the job.
     *
     * @return void
     */
    public function handle(): void
    {
        $delivery = $this->deliveryId ? WhatsAppDelivery::find($this->deliveryId) : null;
        if ($this->deliveryId && (!$delivery || in_array($delivery->status, ['accepted', 'unconfirmed'], true))) {
            return;
        }
        $delivery?->increment('attempts', 1, ['status' => 'sending', 'last_attempt_at' => now(), 'last_error' => null, 'failed_at' => null]);

        $url = (string) config('services.whatsapp.url');
        $apiKey = (string) config('services.whatsapp.api_key');

        // Konfigurasi kosong tidak membaik dengan retry. Kegagalan gateway
        // tetap dilempar di worker agar backoff dan pencatatan failed_jobs bekerja.
        if ($url === '' || $apiKey === '' || $this->phone === '') {
            Log::warning('Notifikasi WhatsApp dilewati: konfigurasi belum lengkap.', [
                'url' => $url !== '' ? 'terisi' : 'KOSONG',
                'api_key' => $apiKey !== '' ? 'terisi' : 'KOSONG',
                'phone' => $this->phone !== '' ? 'terisi' : 'KOSONG',
            ]);

            $delivery?->update(['status' => 'failed', 'failed_at' => now(), 'last_error' => 'Konfigurasi gateway WhatsApp belum lengkap.']);

            return;
        }

        try {
            $response = Http::asForm()
                ->connectTimeout(5)
                ->timeout(20)
                ->post($url, [
                    'api_key' => $apiKey,
                    'phone' => $this->phone,
                    'message' => $this->message,
                ])
                ->throw();

            $payload = $response->json();
            $status = is_array($payload) ? data_get($payload, 'status') : null;
            $statusText = is_scalar($status) ? strtolower((string) $status) : '';

            if (is_array($payload) && (
                data_get($payload, 'success') === false
                || $status === false
                || (is_numeric($status) && (int) $status >= 400)
                || in_array($statusText, ['error', 'failed', 'failure'], true)
            )) {
                throw new RuntimeException('Gateway WhatsApp menolak pesan.');
            }

            $confirmed = is_array($payload) && (data_get($payload, 'success') === true || $status === true
                || in_array($statusText, ['success', 'sent', 'ok', '200', '201'], true));
            $delivery?->update([
                'status' => $confirmed ? 'accepted' : 'unconfirmed',
                'accepted_at' => $confirmed ? now() : null,
                'last_error' => null,
            ]);
        } catch (Throwable $exception) {
            $errorResponse = $exception instanceof RequestException ? $exception->response : ($response ?? null);
            $detail = $errorResponse?->json('message');
            $detail = is_string($detail) ? $detail : 'Gateway WhatsApp belum berhasil memproses pesan.';
            $detail = str_replace(array_filter([$apiKey, $url]), '[disembunyikan]', strip_tags($detail));
            $detail = preg_replace(['/https?:\/\/\S+/i', '/\b[a-f0-9]{24,}\b/i', '/\s+/'], ['[alamat gateway]', '[disembunyikan]', ' '], $detail);
            $delivery?->update(['status' => 'retrying', 'last_error' => mb_substr(trim($detail), 0, 300)]);
            throw $exception;
        }
    }

    public function failed(Throwable $exception): void
    {
        if ($this->deliveryId) {
            WhatsAppDelivery::whereKey($this->deliveryId)->whereNotIn('status', ['accepted', 'unconfirmed'])
                ->update(['status' => 'failed', 'failed_at' => now()]);
        }
        Log::error('Pengiriman WhatsApp gagal setelah seluruh percobaan.', [
            'phone_suffix' => substr($this->phone, -6),
            'error' => $exception->getMessage(),
        ]);
    }
}
