<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Module PIGRB, étape 5b : paramètres méthodologiques versionnés et évaluations versionnées
 * (brute et résiduelle) des risques du registre. Voir docs/pigrb-proposition.md, sections 3 et 4.
 */
return new class extends Migration
{
    public function up(): void
    {
        // Une version par jeu de règles ; une version n'est jamais modifiée : on en crée une autre.
        Schema::create('pigrb.parametre_methode', function (Blueprint $t) {
            $t->id();
            $t->uuid('uuid')->unique();
            $t->string('code', 30)->unique();
            $t->string('libelle', 200);
            $t->string('statut', 10);
            $t->date('date_effet');
            $t->jsonb('regles');
            $t->text('commentaire')->nullable();
            $t->colonnesAudit();
            $t->index('date_effet');
        });
        DB::statement("ALTER TABLE pigrb.parametre_methode ADD CONSTRAINT methode_statut CHECK (statut IN ('PROVISOIRE', 'VALIDE'))");

        Schema::create('pigrb.evaluation', function (Blueprint $t) {
            $t->id();
            $t->uuid('uuid')->unique();
            $t->foreignId('fiche_id')->constrained('pigrb.fiche_risque');
            $t->smallInteger('numero')->comment('Version de l\'évaluation pour la fiche : 1, 2…');
            $t->string('type', 20);
            $t->string('periode', 20);
            $t->date('date_evaluation');
            $t->text('evenement_declencheur')->nullable();
            $t->foreignId('methode_id')->constrained('pigrb.parametre_methode');

            // Brut
            $t->decimal('probabilite', 5, 2)->nullable()->comment('%');
            $t->string('methode_estimation', 255)->nullable();
            $t->string('source_probabilite', 255)->nullable();
            $t->string('niveau_confiance', 10)->nullable();
            $t->text('justification')->nullable();
            $t->smallInteger('niveau_probabilite')->nullable();
            $t->smallInteger('niveau_impact')->nullable();
            $t->smallInteger('score')->nullable();
            $t->string('classe', 30)->nullable();
            $t->boolean('alerte_exceptionnelle')->default(false);
            $t->decimal('perte_potentielle', 18, 3)->nullable();
            $t->decimal('perte_attendue', 18, 3)->nullable();

            // Résiduel
            $t->decimal('probabilite_residuelle', 5, 2)->nullable();
            $t->text('justification_probabilite_residuelle')->nullable();
            $t->decimal('montant_residuel', 18, 3)->nullable();
            $t->text('justification_impact_residuel')->nullable();
            $t->decimal('impact_pib_residuel', 9, 4)->nullable();
            $t->smallInteger('niveau_probabilite_residuel')->nullable();
            $t->smallInteger('niveau_impact_residuel')->nullable();
            $t->smallInteger('score_residuel')->nullable();
            $t->string('classe_residuelle', 30)->nullable();
            $t->decimal('perte_attendue_residuelle', 18, 3)->nullable();
            $t->decimal('variation_criticite', 7, 2)->nullable()->comment('%');

            $t->string('unite_montant', 10)->default('MDS_CDF');
            $t->jsonb('calculs')->comment('Trace du service de calcul : valeur, statut, raison, formule');
            $t->string('statut', 20)->default('BROUILLON');
            $t->foreignId('validee_par')->nullable()->constrained('noyau.compte_utilisateur');
            $t->timestampTz('validee_le')->nullable();
            $t->colonnesAudit();
            $t->unique(['fiche_id', 'numero']);
            $t->index(['statut', 'periode']);
        });
        DB::statement("ALTER TABLE pigrb.evaluation ADD CONSTRAINT evaluation_type CHECK (type IN ('INITIALE', 'ANNUELLE', 'EVENEMENTIELLE'))");
        DB::statement("ALTER TABLE pigrb.evaluation ADD CONSTRAINT evaluation_statut CHECK (statut IN ('BROUILLON', 'SOUMISE', 'A_CORRIGER', 'VALIDEE'))");
        DB::statement("ALTER TABLE pigrb.evaluation ADD CONSTRAINT evaluation_confiance CHECK (niveau_confiance IS NULL OR niveau_confiance IN ('FAIBLE', 'MOYEN', 'ELEVE'))");
        DB::statement('ALTER TABLE pigrb.evaluation ADD CONSTRAINT evaluation_probabilites CHECK ((probabilite IS NULL OR probabilite BETWEEN 0 AND 100) AND (probabilite_residuelle IS NULL OR probabilite_residuelle BETWEEN 0 AND 100))');
        // Une seule évaluation en cours (non validée) par fiche.
        DB::statement("CREATE UNIQUE INDEX evaluation_une_en_cours ON pigrb.evaluation (fiche_id) WHERE statut <> 'VALIDEE'");

        Schema::create('pigrb.evaluation_impact', function (Blueprint $t) {
            $t->id();
            $t->foreignId('evaluation_id')->constrained('pigrb.evaluation')->cascadeOnDelete();
            $t->smallInteger('ordre');
            $t->string('nature', 20);
            $t->string('secteur', 100)->nullable();
            $t->string('variable', 100)->nullable();
            $t->decimal('montant', 18, 3)->nullable()->comment('Milliards de CDF');
            $t->decimal('pib', 18, 3)->nullable()->comment('Milliards de CDF');
            $t->string('periode_pib', 20)->nullable();
            $t->decimal('impact_pib', 9, 4)->nullable()->comment('% du PIB, calculé');
            $t->smallInteger('niveau')->nullable();
            $t->string('sens', 15);
            $t->string('delai', 50)->nullable();
            $t->text('transmission')->nullable();
            $t->text('hypotheses')->nullable();
            $t->colonnesAudit();
            $t->index('evaluation_id');
        });
        DB::statement("ALTER TABLE pigrb.evaluation_impact ADD CONSTRAINT impact_nature CHECK (nature IN ('RECETTES', 'DEPENSES', 'SOLDE', 'DETTE', 'TRESORERIE'))");
        DB::statement("ALTER TABLE pigrb.evaluation_impact ADD CONSTRAINT impact_sens CHECK (sens IN ('DEFAVORABLE', 'FAVORABLE', 'MIXTE'))");
        DB::statement('ALTER TABLE pigrb.evaluation_impact ADD CONSTRAINT impact_montants CHECK ((montant IS NULL OR montant >= 0) AND (pib IS NULL OR pib > 0))');

        // Sources de la fiche sur lesquelles l'évaluation s'appuie.
        Schema::create('pigrb.evaluation_source', function (Blueprint $t) {
            $t->foreignId('evaluation_id')->constrained('pigrb.evaluation')->cascadeOnDelete();
            $t->foreignId('fiche_source_id')->constrained('pigrb.fiche_source');
            $t->primary(['evaluation_id', 'fiche_source_id']);
        });

        // Historique du circuit et des modifications : on n'y ajoute que des lignes.
        Schema::create('pigrb.evaluation_historique', function (Blueprint $t) {
            $t->id();
            $t->foreignId('evaluation_id')->constrained('pigrb.evaluation')->cascadeOnDelete();
            $t->string('action', 30);
            $t->string('statut_avant', 20)->nullable();
            $t->string('statut_apres', 20);
            $t->text('commentaire')->nullable();
            $t->jsonb('modifications')->nullable();
            $t->colonnesAudit();
            $t->index('evaluation_id');
        });
    }

    public function down(): void
    {
        foreach (['evaluation_historique', 'evaluation_source', 'evaluation_impact', 'evaluation', 'parametre_methode'] as $table) {
            Schema::dropIfExists('pigrb.'.$table);
        }
    }
};
