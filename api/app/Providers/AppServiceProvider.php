<?php

namespace App\Providers;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        /*
         * Colonnes communes à toutes les tables métier (dossier de conception, principe 3) :
         * qui a créé ou modifié la ligne, quand, et un numéro de version pour le verrou optimiste.
         */
        Blueprint::macro('colonnesAudit', function (): void {
            /** @var Blueprint $this */
            $this->timestampTz('cree_le')->useCurrent();
            $this->unsignedBigInteger('cree_par')->nullable();
            $this->timestampTz('modifie_le')->nullable();
            $this->unsignedBigInteger('modifie_par')->nullable();
            $this->unsignedInteger('version')->default(1);
        });
    }
}
