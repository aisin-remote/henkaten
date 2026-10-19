<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class DashboardNotifier
{
    public function afterCommit(bool $updated = true): void
    {
        $callback = fn () => $this->send($updated);

        if (DB::transactionLevel() > 0) {
            DB::afterCommit($callback);

            return;
        }

        $callback();
    }

    public function send(bool $updated = true): void
    {
        try {
            Cache::forever('dashboard.version', (string) Str::uuid());
        } catch (\Throwable $exception) {
            Log::warning('Dashboard update signal failed.', [
                'message' => $exception->getMessage(),
            ]);
        }
    }

    public function version(): string
    {
        return Cache::get('dashboard.version', '0');
    }
}
