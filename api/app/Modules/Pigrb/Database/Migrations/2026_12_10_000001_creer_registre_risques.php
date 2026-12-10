<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Module PIGRB, étape 5a : registre des risques budgétaires (RRB).
 * Nomenclature à trois niveaux (famille → catégorie → sous-catégorie), natures du risque
 * sur trois axes distincts, fiche de risque, sources, commentaires et historique du circuit.
 * Voir docs/pigrb-proposition.md.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement('CREATE SCHEMA IF NOT EXISTS pigrb');

        Schema::create('pigrb.famille_risque', function (Blueprint $t) {
            $t->id();
            $t->string('code', 30)->unique();
            $t->string('libelle', 200);
            $t->smallInteger('ordre')->default(0);
            $t->boolean('actif')->default(true);
            $t->colonnesAudit();
        });

        Schema::create('pigrb.categorie_risque', function (Blueprint $t) {
            $t->id();
            $t->foreignId('famille_id')->constrained('pigrb.famille_risque');
            $t->string('code', 30)->unique();
            $t->string('libelle', 200);
            $t->smallInteger('ordre')->default(0);
            $t->boolean('actif')->default(true);
            $t->string('id_ancien', 50)->nullable()->comment('sub_categories.id de l\'ancienne base');
            $t->colonnesAudit();
            $t->index('famille_id');
        });

        Schema::create('pigrb.sous_categorie_risque', function (Blueprint $t) {
            $t->id();
            $t->foreignId('categorie_id')->constrained('pigrb.categorie_risque');
            $t->string('code', 30)->unique();
            $t->string('libelle', 200);
            $t->smallInteger('ordre')->default(0);
            $t->boolean('actif')->default(true);
            $t->colonnesAudit();
            $t->index('categorie_id');
        });

        // Trois axes qu'on ne confond pas : origine (endogène / exogène), mode (direct / indirect),
        // caractère (explicite / éventuel ou contingent). Référence, section 3.3.
        Schema::create('pigrb.nature_risque', function (Blueprint $t) {
            $t->id();
            $t->string('axe', 10);
            $t->string('code', 30)->unique();
            $t->string('libelle', 200);
            $t->smallInteger('ordre')->default(0);
            $t->boolean('actif')->default(true);
            $t->colonnesAudit();
        });
        DB::statement("ALTER TABLE pigrb.nature_risque ADD CONSTRAINT nature_axe CHECK (axe IN ('ORIGINE', 'MODE', 'CARACTERE'))");

        Schema::create('pigrb.fiche_risque', function (Blueprint $t) {
            $t->id();
            $t->uuid('uuid')->unique();
            $t->string('reference', 20)->unique()->comment('RB-AAAA-NNNN');
            $t->string('intitule', 255);
            $t->text('description');
            $t->date('date_identification');
            $t->foreignId('responsable_agent_id')->nullable()->constrained('noyau.agent');
            $t->foreignId('structure_id')->constrained('noyau.structure')->comment('Direction, division ou bureau concerné');
            $t->string('origine_identification', 255)->nullable();
            $t->foreignId('famille_id')->constrained('pigrb.famille_risque');
            $t->foreignId('categorie_id')->constrained('pigrb.categorie_risque');
            $t->foreignId('sous_categorie_id')->nullable()->constrained('pigrb.sous_categorie_risque');
            $t->foreignId('nature_origine_id')->constrained('pigrb.nature_risque');
            $t->foreignId('nature_mode_id')->nullable()->constrained('pigrb.nature_risque');
            $t->foreignId('nature_caractere_id')->nullable()->constrained('pigrb.nature_risque');
            $t->smallInteger('horizon_temporel')->comment('Années : 1, 3 ou 5');
            $t->date('date_debut_exposition')->nullable();
            $t->date('date_fin_exposition')->nullable();
            $t->string('periode_reference', 20)->nullable();
            $t->string('tendance', 10)->nullable();
            $t->string('statut_risque', 10)->default('ACTIF');
            $t->string('statut_circuit', 20)->default('BROUILLON');
            $t->text('facteurs_declencheurs')->nullable();
            $t->text('canaux_transmission')->nullable();
            $t->foreignId('valide_technique_par')->nullable()->constrained('noyau.compte_utilisateur');
            $t->foreignId('valide_par')->nullable()->constrained('noyau.compte_utilisateur');
            $t->string('id_ancien', 50)->nullable();
            $t->colonnesAudit();
            $t->index(['statut_circuit', 'statut_risque']);
            $t->index('structure_id');
            $t->index(['famille_id', 'categorie_id']);
        });
        DB::statement('ALTER TABLE pigrb.fiche_risque ADD CONSTRAINT fiche_horizon CHECK (horizon_temporel IN (1, 3, 5))');
        DB::statement("ALTER TABLE pigrb.fiche_risque ADD CONSTRAINT fiche_tendance CHECK (tendance IS NULL OR tendance IN ('HAUSSE', 'STABLE', 'BAISSE'))");
        DB::statement("ALTER TABLE pigrb.fiche_risque ADD CONSTRAINT fiche_statut_risque CHECK (statut_risque IN ('ACTIF', 'INACTIF', 'CLOTURE'))");
        DB::statement("ALTER TABLE pigrb.fiche_risque ADD CONSTRAINT fiche_statut_circuit CHECK (statut_circuit IN ('BROUILLON', 'SOUMIS', 'A_CORRIGER', 'VALIDE_TECHNIQUE', 'VALIDE', 'CLOTURE'))");
        DB::statement('ALTER TABLE pigrb.fiche_risque ADD CONSTRAINT fiche_exposition CHECK (date_fin_exposition IS NULL OR date_debut_exposition IS NULL OR date_fin_exposition >= date_debut_exposition)');
        DB::statement('CREATE INDEX fiche_risque_texte ON pigrb.fiche_risque (lower(intitule))');

        // Sources : en ligne, document téléversé ou import de données (référence, section 3.5).
        Schema::create('pigrb.fiche_source', function (Blueprint $t) {
            $t->id();
            $t->uuid('uuid')->unique();
            $t->foreignId('fiche_id')->constrained('pigrb.fiche_risque')->cascadeOnDelete();
            $t->string('type', 10);
            $t->string('institution', 200)->nullable();
            $t->string('url', 2048)->nullable();
            $t->date('date_consultation')->nullable();
            $t->date('date_document')->nullable();
            $t->string('version_document', 50)->nullable();
            $t->foreignId('document_id')->nullable()->constrained('noyau.document');
            $t->unsignedInteger('lignes_lues')->nullable();
            $t->unsignedInteger('lignes_acceptees')->nullable();
            $t->unsignedInteger('lignes_rejetees')->nullable();
            $t->text('rapport_erreurs')->nullable();
            $t->text('commentaire')->nullable();
            $t->colonnesAudit();
            $t->index('fiche_id');
        });
        DB::statement("ALTER TABLE pigrb.fiche_source ADD CONSTRAINT source_type CHECK (type IN ('EN_LIGNE', 'DOCUMENT', 'IMPORT'))");
        DB::statement("ALTER TABLE pigrb.fiche_source ADD CONSTRAINT source_complete CHECK ((type = 'EN_LIGNE' AND url IS NOT NULL) OR (type <> 'EN_LIGNE' AND document_id IS NOT NULL))");

        Schema::create('pigrb.fiche_commentaire', function (Blueprint $t) {
            $t->id();
            $t->uuid('uuid')->unique();
            $t->foreignId('fiche_id')->constrained('pigrb.fiche_risque')->cascadeOnDelete();
            $t->string('type', 20);
            $t->text('texte');
            $t->colonnesAudit();
            $t->index('fiche_id');
        });
        DB::statement("ALTER TABLE pigrb.fiche_commentaire ADD CONSTRAINT commentaire_type CHECK (type IN ('OBSERVATION', 'DEMANDE_CORRECTION', 'REPONSE', 'VALIDATION', 'CLOTURE'))");

        // Historique du circuit et des modifications : on n'y ajoute que des lignes.
        Schema::create('pigrb.fiche_historique', function (Blueprint $t) {
            $t->id();
            $t->foreignId('fiche_id')->constrained('pigrb.fiche_risque')->cascadeOnDelete();
            $t->string('action', 30);
            $t->string('statut_avant', 20)->nullable();
            $t->string('statut_apres', 20);
            $t->text('commentaire')->nullable();
            $t->jsonb('modifications')->nullable()->comment('Champ : ancienne et nouvelle valeur');
            $t->colonnesAudit();
            $t->index('fiche_id');
        });
    }

    public function down(): void
    {
        DB::statement('DROP SCHEMA IF EXISTS pigrb CASCADE');
    }
};
