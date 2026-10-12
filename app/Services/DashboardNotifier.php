<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Pusher\Pusher;

class DashboardNotifier
{
    public function afterCommit(bool $updated = true): void
    {
        $callback = fn () => app()->terminating(fn () => $this->send($updated));

        if (DB::transactionLevel() > 0) {
            DB::afterCommit($callback);

            return;
        }

        $callback();
    }

    public function send(bool $updated = true): void
    {
        if (config('broadcasting.default') !== 'pusher') {
            return;
        }

        $connection = config('broadcasting.connections.pusher');

        if (empty($connection['key']) || empty($connection['secret']) || empty($connection['app_id'])) {
            Log::warning('Dashboard update was not broadcast because Pusher is not configured.');

            return;
        }

        try {
            $pusher = new Pusher(
                $connection['key'],
                $connection['secret'],
                $connection['app_id'],
                $connection['options'] ?? []
            );

            $pusher->trigger('henkaten', 'DashboardUpdated', $updated);
        } catch (\Throwable $exception) {
            Log::warning('Dashboard update broadcast failed.', [
                'message' => $exception->getMessage(),
            ]);
        }
    }
}
