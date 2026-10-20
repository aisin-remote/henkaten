<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class ErrorPagesTest extends TestCase
{
    public function test_common_and_fallback_http_errors_render_branded_pages_with_original_status(): void
    {
        Route::get('/__error-page-test/{status}', function ($status) {
            abort((int) $status);
        });

        foreach ([401, 403, 404, 405, 410, 419, 422, 429, 500, 502, 503] as $status) {
            $this->get('/__error-page-test/' . $status)
                ->assertStatus($status)
                ->assertSee('Error ' . $status);
        }
    }

    public function test_unexpected_server_error_uses_the_safe_500_page_when_debug_is_disabled(): void
    {
        config(['app.debug' => false]);

        Route::get('/__error-page-test/failure', function () {
            throw new \RuntimeException('internal diagnostic detail');
        });

        $this->get('/__error-page-test/failure')
            ->assertStatus(500)
            ->assertSee('Terjadi gangguan pada sistem')
            ->assertDontSee('internal diagnostic detail');
    }
}
