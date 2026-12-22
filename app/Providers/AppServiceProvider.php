<?php

namespace App\Providers;

use App\Models\User;
use App\Models\Line;
use App\Services\OperationalContext;
use App\Observers\LineStatusObserver;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Schema; // <-- Added
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     *
     * @return void
     */
    public function register()
    {
        //
    }

    /**
     * Bootstrap any application services.
     *
     * @return void
     */
    public function boot()
    {
        Schema::defaultStringLength(191); // <-- Added

        // Mencatat perpindahan status 4M. Dipasang di model, bukan di
        // LineStatusService: service-nya tidak menyimpan, dan penyimpanannya
        // tersebar di lima tempat.
        Line::observe(LineStatusObserver::class);

        View::composer('layouts.root.main', function ($view) {
            $user = auth()->user();
            if (! $user || $user->isTrial() || request()->routeIs('origins.index', 'planning-rotation.index')) {
                return;
            }
            $originId = $user->originAktif(request()->route('originId'));
            if ($originId) {
                $view->with('operationalNotch', app(OperationalContext::class)->forUser($user, $originId));
                // Routes without originId must retain the last selected origin, including HttpOnly cookies.
                Cookie::queue(cookie('origin', $originId, 60 * 24 * 30));
            }
        });
        
        Gate::define('JP', function(User $user){
            return $user->role === 'JP';
        });

        Gate::define('LDR', function(User $user){
            return $user->role === 'LDR';
        });
        
        Gate::define('SPV', function(User $user){
            return $user->role === 'SPV';
        });

        Gate::define('MGR', function(User $user){
            return $user->role === 'MGR';
        });
    }
}
