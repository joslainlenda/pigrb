<?php

namespace App\Modules\Messagerie;

use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

/**
 * Module Messagerie (12/12/2026) : messagerie interne entre comptes de la plateforme. S'appuie
 * sur le noyau pour les comptes, les agents et les documents (antivirus, liens signés).
 */
class MessagerieServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        $this->loadMigrationsFrom(__DIR__.'/Database/Migrations');

        Route::middleware('api')
            ->prefix('api/v1/messagerie')
            ->name('messagerie.')
            ->group(__DIR__.'/Routes/api.php');
    }
}
