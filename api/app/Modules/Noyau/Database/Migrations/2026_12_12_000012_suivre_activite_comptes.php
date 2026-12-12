<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Dernière activité d'une session authentifiée : sert à la liste des utilisateurs connectés.
 * Mise à jour par le middleware compte.actif au plus une fois par minute, sans toucher à la
 * version ni à modifie_le ; remise à vide à la déconnexion.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('noyau.compte_utilisateur', function (Blueprint $t) {
            $t->timestampTz('derniere_activite_le')->nullable()->after('derniere_connexion_le');
            $t->index('derniere_activite_le');
        });
    }

    public function down(): void
    {
        Schema::table('noyau.compte_utilisateur', function (Blueprint $t) {
            $t->dropIndex(['derniere_activite_le']);
            $t->dropColumn('derniere_activite_le');
        });
    }
};
