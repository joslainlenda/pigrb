<?php

namespace App\Modules\Pigrb;

use App\Modules\Pigrb\Console\AttribuerRolePigrb;
use App\Modules\Pigrb\Console\ChargerDemonstration;
use App\Modules\Pigrb\Console\ControlerAlertes;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

/**
 * Module PIGRB (lot 2) : gestion des risques budgétaires. S'appuie sur le noyau pour les comptes,
 * les rôles, les structures, les documents et le journal d'audit. Voir docs/pigrb-proposition.md.
 */
class PigrbServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        $this->loadMigrationsFrom(__DIR__.'/Database/Migrations');

        Route::middleware('api')
            ->prefix('api/v1/pigrb')
            ->name('pigrb.')
            ->group(__DIR__.'/Routes/api.php');

        if ($this->app->runningInConsole()) {
            $this->commands([AttribuerRolePigrb::class, ControlerAlertes::class, ChargerDemonstration::class]);
        }
    }
}
