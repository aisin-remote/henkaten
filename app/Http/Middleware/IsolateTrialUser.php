<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

class IsolateTrialUser
{
    public function handle(Request $request, Closure $next)
    {
        $user = $request->user();
        if (! $user?->isTrial() || $request->routeIs('trial.index', 'trial.render', 'logout.auth')) {
            return $next($request);
        }

        // Production also has GET endpoints that mutate data, so every other route is blocked.
        if (! $request->isMethod('GET') || $request->expectsJson()) {
            abort(403, 'Akun trial hanya dapat menggunakan transaksi lokal di halaman Trial.');
        }

        return redirect()->route('trial.index');
    }
}
