<?php

namespace App\Modules\Noyau;

use App\Modules\Noyau\Acces\Autorisation;
use App\Modules\Noyau\Console\CreerCompteInitial;
use App\Modules\Noyau\Http\Middleware\CompteActif;
use App\Modules\Noyau\Http\Middleware\ExigePermission;
use App\Modules\Noyau\Structures\ArbreStructures;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Routing\Router;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

/**
 * Module « noyau commun » : structures, référentiels, agents, demandes, comptes, rôles et audit.
 * Chaque module charge ses propres migrations et routes, pour pouvoir être isolé plus tard.
 */
class NoyauServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // Calculés une fois par requête.
        $this->app->scoped(ArbreStructures::class);
        $this->app->scoped(Autorisation::class);
    }

    public function boot(Router $router): void
    {
        $this->loadMigrationsFrom(__DIR__.'/Database/Migrations');

        $router->aliasMiddleware('permission', ExigePermission::class);
        $router->aliasMiddleware('compte.actif', CompteActif::class);

        // Complète le verrouillage par compte : limite les essais par adresse IP.
        RateLimiter::for('noyau-auth', fn (Request $request) => Limit::perMinute(20)->by((string) $request->ip()));
        // Formulaire public : volume global par IP, et suivi limité contre l'énumération des numéros.
        RateLimiter::for('noyau-public', fn (Request $request) => Limit::perMinute(60)->by((string) $request->ip()));
        RateLimiter::for('noyau-suivi', fn (Request $request) => Limit::perMinute(10)->by((string) $request->ip()));

        Route::middleware('api')
            ->prefix('api/v1/noyau')
            ->name('noyau.')
            ->group(__DIR__.'/Routes/api.php');

        if ($this->app->runningInConsole()) {
            $this->commands([CreerCompteInitial::class]);
        }
    }
}
