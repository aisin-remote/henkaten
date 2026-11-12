<?php

namespace App\Providers;

use Carbon\Carbon;
use App\Models\User;
use App\Models\Line;
use App\Models\Origin;
use App\Models\Henkaten;
use App\Observers\LineStatusObserver;
use Illuminate\Support\Facades\Gate;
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
        // Mencatat perpindahan status 4M. Dipasang di model, bukan di
        // LineStatusService: service-nya tidak menyimpan, dan penyimpanannya
        // tersebar di lima tempat.
        Line::observe(LineStatusObserver::class);

        View::composer('layouts.partials.header', function ($view) {
            if (request()->routeIs('origins.index')) {
                return;
            }

            $currentDate = Carbon::now()->format('Y-m-d');

            /*
             * Origin yang sedang dipilih — SATU sumber kebenaran untuk seluruh
             * tata letak.
             *
             * Sebelumnya topbar menampilkan `$origin->name ?? 'BODY'`, padahal
             * hanya 4 dari 22 halaman yang mengirim $origin. Di halaman lain
             * nilainya jatuh ke literal 'BODY', sehingga nama plant terlihat
             * berganti-ganti sendiri saat berpindah menu — DC, lalu BODY, lalu
             * DC lagi.
             *
             * Urutannya: parameter route (menu memang membawa /{originId}) ->
             * cookie -> origin tunggal milik pengguna. Cookie dipakai karena
             * localStorage tidak bisa dibaca server.
             */
            $empOrigin = request()->route('originId')
                ?? request()->cookie('origin')
                ?? null;

            if (!$empOrigin) {
                $userOrigin = json_decode(auth()->user()->origin_id);

                $empOrigin = is_array($userOrigin) && count($userOrigin) === 1
                    ? $userOrigin[0]
                    : auth()->user()->origin_id;
            }

            $originAktif = is_string($empOrigin) ? Origin::find($empOrigin) : null;
                        
            // get all data from henaktens table that dont have troubleshoot
            $henkatens = Henkaten::with('line.origin')
                        ->with('shift')
                        ->whereHas('line', function ($query) use ($empOrigin){
                                $query->where('origin_id', $empOrigin);
                            })
                        ->where('is_done', '0')
                        ->take(5)
                        ->latest()
                        ->get();

            $view->with([
                'originAktif' => $originAktif,
                'henkatens' => $henkatens,
                'newHenkatens' => count($henkatens->where('date', 'LIKE', $currentDate .'%')),
                'henkatenItems' => count($henkatens)
            ]);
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
