<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Étape 5f : transmissions, simulations et tests de résistance (moteur paramétrique).
 * Un modèle regroupe des coefficients de transmission entre variables économiques ; une
 * simulation applique des chocs à des valeurs de référence (données retenues ou hypothèses) ;
 * chaque exécution fige une version (paramètres et résultats) ; la simulation suit un circuit
 * de validation.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pigrb.modele_simulation', function (Blueprint $t) {
            $t->id();
            $t->uuid('uuid')->unique();
            $t->string('code', 30)->unique();
            $t->string('libelle', 200);
            $t->text('description')->nullable();
            $t->string('agregation', 15)->comment('ADDITIF ou MULTIPLICATIF : combinaison des effets sur une même variable');
            $t->string('statut', 10)->default('ACTIF');
            $t->colonnesAudit();
        });
        DB::statement("ALTER TABLE pigrb.modele_simulation ADD CONSTRAINT modele_code_format CHECK (code ~ '^[A-Z0-9_]{1,30}$')");
        DB::statement("ALTER TABLE pigrb.modele_simulation ADD CONSTRAINT modele_agregation CHECK (agregation IN ('ADDITIF', 'MULTIPLICATIF'))");
        DB::statement("ALTER TABLE pigrb.modele_simulation ADD CONSTRAINT modele_statut CHECK (statut IN ('ACTIF', 'ARCHIVE'))");

        Schema::create('pigrb.coefficient', function (Blueprint $t) {
            $t->id();
            $t->uuid('uuid')->unique();
            $t->foreignId('modele_id')->constrained('pigrb.modele_simulation')->cascadeOnDelete();
            $t->foreignId('variable_source_id')->constrained('pigrb.variable_economique');
            $t->foreignId('variable_cible_id')->constrained('pigrb.variable_economique');
            $t->string('type', 15);
            $t->decimal('valeur', 20, 6);
            $t->smallInteger('retard')->default(0)->comment('En années');
            $t->string('justification', 2000)->nullable();
            $t->string('source', 500)->nullable()->comment('Étude, estimation ou document d\'origine');
            $t->string('statut', 12)->default('PROVISOIRE');
            $t->colonnesAudit();
            $t->unique(['modele_id', 'variable_source_id', 'variable_cible_id']);
        });
        DB::statement("ALTER TABLE pigrb.coefficient ADD CONSTRAINT coefficient_type CHECK (type IN ('ELASTICITE', 'SENSIBILITE', 'MULTIPLICATEUR', 'DIRECT'))");
        DB::statement("ALTER TABLE pigrb.coefficient ADD CONSTRAINT coefficient_statut CHECK (statut IN ('PROVISOIRE', 'VALIDE'))");
        DB::statement('ALTER TABLE pigrb.coefficient ADD CONSTRAINT coefficient_retard CHECK (retard BETWEEN 0 AND 10)');
        DB::statement('ALTER TABLE pigrb.coefficient ADD CONSTRAINT coefficient_boucle CHECK (variable_source_id <> variable_cible_id)');

        Schema::create('pigrb.simulation', function (Blueprint $t) {
            $t->id();
            $t->uuid('uuid')->unique();
            $t->string('reference', 20)->unique()->comment('SIM-AAAA-NNNN');
            $t->string('intitule', 255);
            $t->text('description')->nullable();
            $t->string('type', 20);
            $t->foreignId('modele_id')->constrained('pigrb.modele_simulation');
            $t->smallInteger('annee_debut');
            $t->smallInteger('annee_fin');
            $t->string('statut', 12)->default('BROUILLON');
            $t->boolean('a_executer')->default(true)->comment('Paramètres modifiés depuis la dernière exécution');
            $t->timestampTz('soumise_le')->nullable();
            $t->foreignId('decide_par')->nullable()->constrained('noyau.compte_utilisateur');
            $t->timestampTz('decide_le')->nullable();
            $t->string('motif', 2000)->nullable()->comment('Motif du dernier rejet');
            $t->colonnesAudit();
        });
        DB::statement("ALTER TABLE pigrb.simulation ADD CONSTRAINT simulation_type CHECK (type IN ('SCENARIO', 'TEST_RESISTANCE'))");
        DB::statement("ALTER TABLE pigrb.simulation ADD CONSTRAINT simulation_statut CHECK (statut IN ('BROUILLON', 'SOUMISE', 'VALIDEE', 'REJETEE'))");
        DB::statement('ALTER TABLE pigrb.simulation ADD CONSTRAINT simulation_annees CHECK (annee_fin >= annee_debut AND annee_fin - annee_debut <= 15)');

        Schema::create('pigrb.simulation_risque', function (Blueprint $t) {
            $t->id();
            $t->foreignId('simulation_id')->constrained('pigrb.simulation')->cascadeOnDelete();
            $t->foreignId('fiche_id')->constrained('pigrb.fiche_risque');
            $t->unique(['simulation_id', 'fiche_id']);
        });

        Schema::create('pigrb.simulation_choc', function (Blueprint $t) {
            $t->id();
            $t->uuid('uuid')->unique();
            $t->foreignId('simulation_id')->constrained('pigrb.simulation')->cascadeOnDelete();
            $t->foreignId('variable_id')->constrained('pigrb.variable_economique');
            $t->string('mode', 10);
            $t->decimal('valeur', 20, 6);
            $t->string('profil', 12);
            $t->smallInteger('annee_debut');
            $t->smallInteger('annee_fin')->nullable();
            $t->string('commentaire', 1000)->nullable();
            $t->colonnesAudit();
        });
        DB::statement("ALTER TABLE pigrb.simulation_choc ADD CONSTRAINT choc_mode CHECK (mode IN ('ABSOLU', 'RELATIF'))");
        DB::statement("ALTER TABLE pigrb.simulation_choc ADD CONSTRAINT choc_profil CHECK (profil IN ('PONCTUEL', 'PERMANENT', 'PROGRESSIF'))");

        Schema::create('pigrb.simulation_hypothese', function (Blueprint $t) {
            $t->id();
            $t->uuid('uuid')->unique();
            $t->foreignId('simulation_id')->constrained('pigrb.simulation')->cascadeOnDelete();
            $t->foreignId('variable_id')->constrained('pigrb.variable_economique');
            $t->smallInteger('annee');
            $t->decimal('valeur', 20, 4);
            $t->string('justification', 1000)->nullable();
            $t->colonnesAudit();
            $t->unique(['simulation_id', 'variable_id', 'annee']);
        });

        Schema::create('pigrb.simulation_version', function (Blueprint $t) {
            $t->id();
            $t->uuid('uuid')->unique();
            $t->foreignId('simulation_id')->constrained('pigrb.simulation')->cascadeOnDelete();
            $t->smallInteger('numero');
            $t->jsonb('parametres')->comment('Copie figée : modèle, coefficients, chocs, hypothèses, valeurs de référence et leur origine');
            $t->jsonb('indicateurs')->comment('Ratios au PIB de référence et simulés, par année');
            $t->integer('non_calculables')->default(0);
            $t->timestampTz('executee_le');
            $t->foreignId('executee_par')->nullable()->constrained('noyau.compte_utilisateur');
            $t->unique(['simulation_id', 'numero']);
        });

        Schema::table('pigrb.simulation', function (Blueprint $t) {
            $t->foreignId('version_validee_id')->nullable()->constrained('pigrb.simulation_version');
        });

        Schema::create('pigrb.simulation_resultat', function (Blueprint $t) {
            $t->id();
            $t->foreignId('version_id')->constrained('pigrb.simulation_version')->cascadeOnDelete();
            $t->foreignId('variable_id')->constrained('pigrb.variable_economique');
            $t->smallInteger('annee');
            $t->decimal('valeur_reference', 24, 6)->nullable();
            $t->decimal('valeur_simulee', 24, 6)->nullable();
            $t->decimal('ecart', 24, 6)->nullable();
            $t->decimal('ecart_pourcent', 14, 4)->nullable();
            $t->string('statut', 15);
            $t->string('raison', 1000)->nullable();
            $t->jsonb('contributions')->comment('Effets reçus : [{source, type, retard, effet}]');
            $t->unique(['version_id', 'variable_id', 'annee']);
        });
        DB::statement("ALTER TABLE pigrb.simulation_resultat ADD CONSTRAINT resultat_statut CHECK (statut IN ('CALCULE', 'NON_CALCULABLE'))");

        Schema::create('pigrb.simulation_historique', function (Blueprint $t) {
            $t->id();
            $t->foreignId('simulation_id')->constrained('pigrb.simulation')->cascadeOnDelete();
            $t->string('action', 30);
            $t->string('statut_avant', 12)->nullable();
            $t->string('statut_apres', 12);
            $t->string('commentaire', 2000)->nullable();
            $t->timestampTz('cree_le')->useCurrent();
            $t->foreignId('cree_par')->nullable()->constrained('noyau.compte_utilisateur');
        });
    }

    public function down(): void
    {
        Schema::table('pigrb.simulation', fn (Blueprint $t) => $t->dropConstrainedForeignId('version_validee_id'));
        foreach (['simulation_historique', 'simulation_resultat', 'simulation_version', 'simulation_hypothese', 'simulation_choc', 'simulation_risque', 'simulation', 'coefficient', 'modele_simulation'] as $table) {
            Schema::dropIfExists('pigrb.'.$table);
        }
    }
};
