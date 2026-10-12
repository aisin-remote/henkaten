<?php

namespace App\Jobs;

use Illuminate\Bus\Queueable;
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

    public function __construct(
        private string $message,
        private string $phone
    ) {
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
        $url = (string) config('services.whatsapp.url');
        $apiKey = (string) config('services.whatsapp.api_key');

        if ($url === '' || $apiKey === '' || $this->phone === '') {
            throw new RuntimeException('Konfigurasi WhatsApp belum lengkap.');
        }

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

        if (is_array($payload) && (
            data_get($payload, 'success') === false
            || $status === false
            || in_array(strtolower((string) $status), ['error', 'failed', 'failure'], true)
        )) {
            throw new RuntimeException('Gateway WhatsApp menolak pesan.');
        }
    }

    public function failed(Throwable $exception): void
    {
        Log::error('Pengiriman WhatsApp gagal setelah seluruh percobaan.', [
            'phone_suffix' => substr($this->phone, -6),
            'error' => $exception->getMessage(),
        ]);
    }
}
