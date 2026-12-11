<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * PIGRB, étape 5d : règles d'alerte paramétrables (un type fixe, des paramètres réglables) et
 * alertes produites par le contrôle quotidien, à prendre en charge. Une même règle ne produit
 * qu'une alerte par situation (clé), même une fois l'alerte close.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pigrb.regle_alerte', function (Blueprint $t) {
            $t->id();
            $t->uuid('uuid')->unique();
            $t->string('code', 30)->unique();
            $t->string('type', 30);
            $t->string('libelle', 150);
            $t->string('description', 1000)->nullable();
            $t->string('classe_code', 30)->nullable()->comment('CLASSE_CRITICITE : classe de la méthode visée');
            $t->decimal('seuil', 8, 2)->nullable()->comment('HAUSSE_CRITICITE : hausse minimale du score');
            $t->integer('delai_jours')->nullable()->comment('Délai en jours, selon le type');
            $t->string('niveau', 15);
            $t->boolean('actif')->default(true);
            $t->smallInteger('ordre')->default(0);
            $t->colonnesAudit();
        });
        DB::statement("ALTER TABLE pigrb.regle_alerte ADD CONSTRAINT regle_alerte_code CHECK (code ~ '^[A-Z0-9_]{1,30}$')");
        DB::statement("ALTER TABLE pigrb.regle_alerte ADD CONSTRAINT regle_alerte_type CHECK (type IN ('CLASSE_CRITICITE', 'ALERTE_EXCEPTIONNELLE', 'HAUSSE_CRITICITE', 'EVALUATION_ANCIENNE', 'MESURE_EN_RETARD', 'FICHE_EN_ATTENTE'))");
        DB::statement("ALTER TABLE pigrb.regle_alerte ADD CONSTRAINT regle_alerte_niveau CHECK (niveau IN ('INFORMATION', 'ATTENTION', 'CRITIQUE'))");
        DB::statement('ALTER TABLE pigrb.regle_alerte ADD CONSTRAINT regle_alerte_parametres CHECK ((seuil IS NULL OR seuil > 0) AND (delai_jours IS NULL OR delai_jours >= 0))');

        Schema::create('pigrb.alerte', function (Blueprint $t) {
            $t->id();
            $t->uuid('uuid')->unique();
            $t->foreignId('regle_id')->constrained('pigrb.regle_alerte');
            $t->string('cle', 150)->comment('Situation détectée : une seule alerte par règle et par clé');
            $t->foreignId('fiche_id')->constrained('pigrb.fiche_risque');
            $t->foreignId('evaluation_id')->nullable()->constrained('pigrb.evaluation');
            $t->foreignId('mesure_id')->nullable()->constrained('pigrb.mesure_attenuation');
            $t->string('niveau', 15)->comment('Niveau de la règle au moment de la détection');
            $t->string('titre', 255);
            $t->text('message');
            $t->decimal('valeur_observee', 18, 3)->nullable();
            $t->decimal('valeur_seuil', 18, 3)->nullable();
            $t->string('unite', 30)->nullable();
            $t->string('statut', 20);
            $t->timestampTz('detectee_le');
            $t->foreignId('prise_en_charge_par')->nullable()->constrained('noyau.compte_utilisateur');
            $t->timestampTz('prise_en_charge_le')->nullable();
            $t->foreignId('cloturee_par')->nullable()->constrained('noyau.compte_utilisateur');
            $t->timestampTz('cloturee_le')->nullable();
            $t->text('commentaire')->nullable()->comment('Dernier commentaire de traitement');
            $t->colonnesAudit();
            $t->unique(['regle_id', 'cle']);
            $t->index(['statut', 'niveau']);
            $t->index('fiche_id');
        });
        DB::statement("ALTER TABLE pigrb.alerte ADD CONSTRAINT alerte_statut CHECK (statut IN ('NOUVELLE', 'PRISE_EN_CHARGE', 'RESOLUE', 'IGNOREE', 'LEVEE'))");
        DB::statement("ALTER TABLE pigrb.alerte ADD CONSTRAINT alerte_niveau CHECK (niveau IN ('INFORMATION', 'ATTENTION', 'CRITIQUE'))");

        // Historique du traitement : on n'y ajoute que des lignes.
        Schema::create('pigrb.alerte_historique', function (Blueprint $t) {
            $t->id();
            $t->foreignId('alerte_id')->constrained('pigrb.alerte')->cascadeOnDelete();
            $t->string('action', 30);
            $t->string('statut_avant', 20)->nullable();
            $t->string('statut_apres', 20);
            $t->text('commentaire')->nullable();
            $t->timestampTz('cree_le')->useCurrent();
            $t->foreignId('cree_par')->nullable()->constrained('noyau.compte_utilisateur')->comment('null : contrôle automatique');
            $t->index('alerte_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pigrb.alerte_historique');
        Schema::dropIfExists('pigrb.alerte');
        Schema::dropIfExists('pigrb.regle_alerte');
    }
};
