<?php

namespace Tests\Unit;

use App\Jobs\SendWhatsAppNotification;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Tests\TestCase;

/**
 * Konfigurasi WhatsApp yang belum lengkap tidak boleh melempar.
 *
 * Url/key kosong juga tidak akan membaik dengan dicoba ulang. Kegagalan yang
 * memang sementara tetap dilempar di worker supaya backoff & retry bekerja.
 */
class NotifikasiWaKonfigurasiTest extends TestCase
{
    public function test_konfigurasi_kosong_dicatat_bukan_dilempar(): void
    {
        config(['services.whatsapp.url' => '', 'services.whatsapp.api_key' => '']);
        Http::fake();
        Log::spy();

        (new SendWhatsAppNotification('pesan', '12345@g.us'))->handle();

        Log::shouldHaveReceived('warning')
            ->withArgs(fn ($pesan) => str_contains($pesan, 'konfigurasi belum lengkap'));

        Http::assertNothingSent();
    }

    public function test_nomor_tujuan_kosong_juga_tidak_dilempar(): void
    {
        config(['services.whatsapp.url' => 'https://contoh.test/kirim', 'services.whatsapp.api_key' => 'kunci']);
        Http::fake();

        (new SendWhatsAppNotification('pesan', ''))->handle();

        Http::assertNothingSent();
    }

    public function test_kegagalan_sementara_tetap_dilempar_agar_dicoba_ulang(): void
    {
        // gateway mati itu beda: dicoba ulang memang masuk akal, jadi harus melempar
        config(['services.whatsapp.url' => 'https://contoh.test/kirim', 'services.whatsapp.api_key' => 'kunci']);
        Http::fake(['*' => Http::response('', 500)]);

        $this->expectException(\Throwable::class);

        (new SendWhatsAppNotification('pesan', '12345@g.us'))->handle();
    }

    public function test_gateway_menolak_pesan_juga_dilempar(): void
    {
        config(['services.whatsapp.url' => 'https://contoh.test/kirim', 'services.whatsapp.api_key' => 'kunci']);
        Http::fake(['*' => Http::response(['status' => 'error', 'message' => 'nomor tidak dikenal'], 200)]);

        $this->expectExceptionMessage('Gateway WhatsApp menolak pesan.');

        (new SendWhatsAppNotification('pesan', '12345@g.us'))->handle();
    }
}
