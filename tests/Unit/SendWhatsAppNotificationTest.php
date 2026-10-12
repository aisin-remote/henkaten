<?php

namespace Tests\Unit;

use App\Jobs\SendWhatsAppNotification;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Tests\TestCase;

class SendWhatsAppNotificationTest extends TestCase
{
    public function test_it_posts_an_encoded_form_and_waits_for_commit(): void
    {
        config()->set('services.whatsapp.url', 'https://wa.test/send');
        config()->set('services.whatsapp.api_key', 'secret');
        Http::fake(['https://wa.test/send' => Http::response(['success' => true])]);

        $message = 'Motor A&B + sensor #1';
        $job = new SendWhatsAppNotification($message, '120000@g.us');
        $job->handle();

        $this->assertTrue($job->afterCommit);
        Http::assertSent(fn (Request $request) =>
            $request->url() === 'https://wa.test/send'
            && $request['api_key'] === 'secret'
            && $request['phone'] === '120000@g.us'
            && $request['message'] === $message
            && str_contains($request->body(), 'message=Motor+A%26B+%2B+sensor+%231')
        );
    }

    public function test_it_fails_when_gateway_reports_an_application_error(): void
    {
        config()->set('services.whatsapp.url', 'https://wa.test/send');
        config()->set('services.whatsapp.api_key', 'secret');
        Http::fake(['https://wa.test/send' => Http::response(['success' => false])]);

        $this->expectException(RuntimeException::class);

        (new SendWhatsAppNotification('Pesan', '120000@g.us'))->handle();
    }
}
