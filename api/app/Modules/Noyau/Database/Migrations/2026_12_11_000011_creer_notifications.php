<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Notifications adressées à un compte (cloche de la barre supérieure). Les modules en créent par
 * le service Notifications ; le compte les lit et les marque comme lues.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('noyau.notification', function (Blueprint $t) {
            $t->id();
            $t->uuid('uuid')->unique();
            $t->foreignId('compte_id')->constrained('noyau.compte_utilisateur')->cascadeOnDelete();
            $t->string('type', 60)->comment('Par exemple pigrb.alertes');
            $t->string('titre', 200);
            $t->text('contenu');
            $t->string('lien', 255)->nullable()->comment('Chemin de l\'écran à ouvrir, relatif au front');
            $t->timestampTz('lue_le')->nullable();
            $t->colonnesAudit();
            $t->index(['compte_id', 'lue_le']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('noyau.notification');
    }
};
