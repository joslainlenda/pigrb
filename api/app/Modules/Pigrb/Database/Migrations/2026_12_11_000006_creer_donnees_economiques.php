<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Étape 5e : données économiques. Catalogue des variables et des sources, jeux de données
 * (saisis ou importés) soumis à validation, observations, et donnée retenue par arbitrage
 * quand plusieurs sources validées divergent pour une variable et une période.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pigrb.variable_economique', function (Blueprint $t) {
            $t->id();
            $t->string('code', 30)->unique();
            $t->string('libelle', 150);
            $t->string('unite', 20)->comment('Code d\'unité : MDS_CDF, POURCENT, INDICE, CDF_PAR_USD…');
            $t->string('domaine', 30);
            $t->string('description', 1000)->nullable();
            $t->boolean('actif')->default(true);
            $t->smallInteger('ordre')->default(0);
            $t->colonnesAudit();
        });
        DB::statement("ALTER TABLE pigrb.variable_economique ADD CONSTRAINT variable_code_format CHECK (code ~ '^[A-Z0-9_]{1,30}$')");
        DB::statement("ALTER TABLE pigrb.variable_economique ADD CONSTRAINT variable_domaine CHECK (domaine IN ('SECTEUR_REEL', 'PRIX', 'FINANCES_PUBLIQUES', 'EXTERIEUR', 'MONETAIRE'))");

        Schema::create('pigrb.source_donnees', function (Blueprint $t) {
            $t->id();
            $t->string('code', 30)->unique();
            $t->string('libelle', 200);
            $t->string('type', 20);
            $t->string('url', 2048)->nullable();
            $t->boolean('actif')->default(true);
            $t->smallInteger('ordre')->default(0);
            $t->colonnesAudit();
        });
        DB::statement("ALTER TABLE pigrb.source_donnees ADD CONSTRAINT source_donnees_code_format CHECK (code ~ '^[A-Z0-9_]{1,30}$')");
        DB::statement("ALTER TABLE pigrb.source_donnees ADD CONSTRAINT source_donnees_type CHECK (type IN ('NATIONALE', 'INTERNATIONALE', 'INTERNE'))");

        Schema::create('pigrb.jeu_donnees', function (Blueprint $t) {
            $t->id();
            $t->uuid('uuid')->unique();
            $t->string('reference', 20)->unique()->comment('JD-AAAA-NNNN');
            $t->foreignId('source_id')->constrained('pigrb.source_donnees');
            $t->string('libelle', 200);
            $t->text('description')->nullable();
            $t->date('date_publication')->nullable();
            $t->string('mode', 10)->comment('SAISIE ou IMPORT (dernier import)');
            $t->string('nom_fichier', 255)->nullable();
            $t->integer('lignes_lues')->nullable();
            $t->integer('lignes_acceptees')->nullable();
            $t->integer('lignes_rejetees')->nullable();
            $t->jsonb('erreurs')->nullable()->comment('Rapport du dernier import : [{ligne, message}]');
            $t->string('statut', 15)->default('BROUILLON');
            $t->timestampTz('soumis_le')->nullable();
            $t->foreignId('decide_par')->nullable()->constrained('noyau.compte_utilisateur');
            $t->timestampTz('decide_le')->nullable();
            $t->string('motif', 2000)->nullable()->comment('Motif du dernier rejet');
            $t->colonnesAudit();
        });
        DB::statement("ALTER TABLE pigrb.jeu_donnees ADD CONSTRAINT jeu_donnees_statut CHECK (statut IN ('BROUILLON', 'SOUMIS', 'VALIDE', 'REJETE'))");
        DB::statement("ALTER TABLE pigrb.jeu_donnees ADD CONSTRAINT jeu_donnees_mode CHECK (mode IN ('SAISIE', 'IMPORT'))");

        Schema::create('pigrb.observation', function (Blueprint $t) {
            $t->id();
            $t->uuid('uuid')->unique();
            $t->foreignId('jeu_id')->constrained('pigrb.jeu_donnees')->cascadeOnDelete();
            $t->foreignId('variable_id')->constrained('pigrb.variable_economique');
            $t->string('periode', 10)->comment('2026, 2026-S1, 2026-T1 ou 2026-M01');
            $t->decimal('valeur', 20, 4);
            $t->string('nature', 15);
            $t->string('commentaire', 1000)->nullable();
            $t->colonnesAudit();
            $t->unique(['jeu_id', 'variable_id', 'periode']);
            $t->index(['variable_id', 'periode']);
        });
        DB::statement("ALTER TABLE pigrb.observation ADD CONSTRAINT observation_nature CHECK (nature IN ('REALISATION', 'ESTIMATION', 'PREVISION'))");
        DB::statement("ALTER TABLE pigrb.observation ADD CONSTRAINT observation_periode CHECK (periode ~ '^[0-9]{4}(-(T[1-4]|S[12]|M(0[1-9]|1[0-2])))?$')");

        Schema::create('pigrb.donnee_retenue', function (Blueprint $t) {
            $t->id();
            $t->uuid('uuid')->unique();
            $t->foreignId('variable_id')->constrained('pigrb.variable_economique');
            $t->string('periode', 10);
            $t->foreignId('observation_id')->constrained('pigrb.observation');
            $t->string('justification', 2000);
            $t->colonnesAudit();
            $t->unique(['variable_id', 'periode']);
        });

        Schema::create('pigrb.jeu_historique', function (Blueprint $t) {
            $t->id();
            $t->foreignId('jeu_id')->constrained('pigrb.jeu_donnees')->cascadeOnDelete();
            $t->string('action', 30);
            $t->string('statut_avant', 15)->nullable();
            $t->string('statut_apres', 15);
            $t->string('commentaire', 2000)->nullable();
            $t->timestampTz('cree_le')->useCurrent();
            $t->foreignId('cree_par')->nullable()->constrained('noyau.compte_utilisateur');
        });
    }

    public function down(): void
    {
        foreach (['jeu_historique', 'donnee_retenue', 'observation', 'jeu_donnees', 'source_donnees', 'variable_economique'] as $table) {
            Schema::dropIfExists('pigrb.'.$table);
        }
    }
};
