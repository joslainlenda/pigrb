<?php

namespace App\Modules\Noyau;

use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

/**
 * Module « noyau commun » : structures, référentiels, agents, demandes, comptes, rôles et audit.
 * Chaque module charge ses propres migrations et routes, pour pouvoir être isolé plus tard.
 */
class NoyauServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        $this->loadMigrationsFrom(__DIR__.'/Database/Migrations');

        Route::middleware('api')
            ->prefix('api/v1/noyau')
            ->name('noyau.')
            ->group(__DIR__.'/Routes/api.php');
    }
}
