<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * PIGRB, étape 5h : déclaration sur les risques budgétaires (DRB). Critères de sélection
 * paramétrables (valeurs provisoires), DRB par exercice avec risques proposés par les critères
 * ou ajoutés à la main (motif), document produit et figé, validation humaine puis diffusion
 * explicite : rien n'est diffusé automatiquement.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pigrb.critere_drb', function (Blueprint $t) {
            $t->id();
            $t->uuid('uuid')->unique();
            $t->string('code', 30)->unique();
            $t->string('type', 30);
            $t->string('libelle', 150);
            $t->string('description', 1000)->nullable();
            $t->string('classe_code', 30)->nullable()->comment('CLASSE_MINIMALE : classe de la méthode à partir de laquelle un risque est retenu');
            $t->decimal('seuil', 18, 3)->nullable()->comment('PERTE_ATTENDUE_MINIMALE : seuil en milliards de CDF');
            $t->boolean('actif')->default(true);
            $t->smallInteger('ordre')->default(0);
            $t->colonnesAudit();
        });
        DB::statement("ALTER TABLE pigrb.critere_drb ADD CONSTRAINT critere_drb_code CHECK (code ~ '^[A-Z0-9_]{1,30}$')");
        DB::statement("ALTER TABLE pigrb.critere_drb ADD CONSTRAINT critere_drb_type CHECK (type IN ('CLASSE_MINIMALE', 'ALERTE_EXCEPTIONNELLE', 'PERTE_ATTENDUE_MINIMALE', 'PASSIF_LIE', 'TENDANCE_HAUSSE'))");
        DB::statement('ALTER TABLE pigrb.critere_drb ADD CONSTRAINT critere_drb_seuil CHECK (seuil IS NULL OR seuil > 0)');
        // Un critère de seuil ne peut être actif sans sa valeur : aucune borne n'est supposée.
        DB::statement("ALTER TABLE pigrb.critere_drb ADD CONSTRAINT critere_drb_parametre CHECK (NOT actif OR (type <> 'CLASSE_MINIMALE' OR classe_code IS NOT NULL) AND (type <> 'PERTE_ATTENDUE_MINIMALE' OR seuil IS NOT NULL))");

        Schema::create('pigrb.drb', function (Blueprint $t) {
            $t->id();
            $t->uuid('uuid')->unique();
            $t->string('reference', 20)->unique()->comment('DRB-AAAA-NN, AAAA = exercice');
            $t->smallInteger('exercice')->comment('Exercice budgétaire visé');
            $t->string('intitule', 255);
            $t->text('synthese')->nullable()->comment('Texte de synthèse rédigé par l\'analyste');
            $t->string('statut', 12);
            $t->string('motif', 2000)->nullable()->comment('Motif du dernier rejet');
            $t->jsonb('contenu')->nullable()->comment('Document produit, figé jusqu\'à la production suivante');
            $t->integer('numero_production')->default(0);
            $t->boolean('a_produire')->default(true)->comment('Sélection ou texte modifiés depuis la dernière production');
            $t->timestampTz('produite_le')->nullable();
            $t->foreignId('produite_par')->nullable()->constrained('noyau.compte_utilisateur');
            $t->timestampTz('soumise_le')->nullable();
            $t->foreignId('soumise_par')->nullable()->constrained('noyau.compte_utilisateur');
            $t->timestampTz('decidee_le')->nullable();
            $t->foreignId('decidee_par')->nullable()->constrained('noyau.compte_utilisateur');
            $t->timestampTz('diffusee_le')->nullable();
            $t->foreignId('diffusee_par')->nullable()->constrained('noyau.compte_utilisateur');
            $t->colonnesAudit();
            $t->index(['exercice', 'statut']);
        });
        DB::statement("ALTER TABLE pigrb.drb ADD CONSTRAINT drb_statut CHECK (statut IN ('BROUILLON', 'SOUMISE', 'VALIDEE', 'REJETEE', 'DIFFUSEE'))");
        DB::statement('ALTER TABLE pigrb.drb ADD CONSTRAINT drb_exercice CHECK (exercice BETWEEN 2000 AND 2100)');

        Schema::create('pigrb.drb_risque', function (Blueprint $t) {
            $t->id();
            $t->foreignId('drb_id')->constrained('pigrb.drb')->cascadeOnDelete();
            $t->foreignId('fiche_id')->constrained('pigrb.fiche_risque');
            $t->boolean('propose')->comment('Proposé par au moins un critère actif lors de la dernière sélection');
            $t->jsonb('criteres')->comment('Codes des critères satisfaits');
            $t->boolean('retenu');
            $t->string('motif', 2000)->nullable()->comment('Obligatoire pour retenir un risque non proposé ou écarter un risque proposé');
            $t->foreignId('decide_par')->nullable()->constrained('noyau.compte_utilisateur');
            $t->unique(['drb_id', 'fiche_id']);
        });

        Schema::create('pigrb.drb_historique', function (Blueprint $t) {
            $t->id();
            $t->foreignId('drb_id')->constrained('pigrb.drb')->cascadeOnDelete();
            $t->string('action', 30);
            $t->string('statut_avant', 12)->nullable();
            $t->string('statut_apres', 12);
            $t->string('commentaire', 2000)->nullable();
            $t->timestampTz('cree_le')->useCurrent();
            $t->foreignId('cree_par')->nullable()->constrained('noyau.compte_utilisateur');
            $t->index('drb_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pigrb.drb_historique');
        Schema::dropIfExists('pigrb.drb_risque');
        Schema::dropIfExists('pigrb.drb');
        Schema::dropIfExists('pigrb.critere_drb');
    }
};
