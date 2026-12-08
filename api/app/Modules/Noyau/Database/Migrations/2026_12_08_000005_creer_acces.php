<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Modules, permissions, rôles, comptes utilisateurs, jetons et attributions de rôles.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('noyau.module', function (Blueprint $t) {
            $t->smallIncrements('id');
            $t->string('code', 30)->unique();
            $t->string('libelle', 150);
            $t->boolean('actif')->default(true);
            $t->colonnesAudit();
        });

        Schema::create('noyau.permission', function (Blueprint $t) {
            $t->smallIncrements('id');
            $t->string('code', 100)->unique();
            $t->unsignedSmallInteger('module_id');
            $t->foreign('module_id')->references('id')->on('noyau.module');
            $t->string('libelle', 200);
            $t->boolean('sensible')->default(false);
            $t->boolean('limitee_au_perimetre')->default(true);
            $t->colonnesAudit();
        });

        Schema::create('noyau.role', function (Blueprint $t) {
            $t->smallIncrements('id');
            $t->string('code', 30)->unique();
            $t->string('libelle', 150);
            $t->unsignedSmallInteger('module_id')->nullable();
            $t->foreign('module_id')->references('id')->on('noyau.module');
            $t->text('description')->nullable();
            $t->boolean('systeme')->default(false);
            $t->boolean('actif')->default(true);
            $t->colonnesAudit();
        });

        DB::statement("ALTER TABLE noyau.role ADD CONSTRAINT role_code_format CHECK (code ~ '^[A-Z0-9_]{1,30}$')");

        Schema::create('noyau.role_permission', function (Blueprint $t) {
            $t->unsignedSmallInteger('role_id');
            $t->unsignedSmallInteger('permission_id');
            $t->foreign('role_id')->references('id')->on('noyau.role')->cascadeOnDelete();
            $t->foreign('permission_id')->references('id')->on('noyau.permission');
            $t->primary(['role_id', 'permission_id']);
        });

        Schema::create('noyau.compte_utilisateur', function (Blueprint $t) {
            $t->id();
            $t->uuid('uuid')->unique();
            $t->foreignId('agent_id')->constrained('noyau.agent');
            $t->string('identifiant', 30);
            $t->string('mot_de_passe')->nullable();
            $t->string('statut', 25)->default('EN_ATTENTE_ACTIVATION');
            $t->unsignedSmallInteger('echecs_consecutifs')->default(0);
            $t->timestampTz('verrouille_jusqu_au')->nullable();
            $t->text('mfa_secret')->nullable()->comment('Chiffré par l\'application');
            $t->boolean('mfa_active')->default(false);
            $t->timestampTz('derniere_connexion_le')->nullable();
            $t->timestampTz('mot_de_passe_change_le')->nullable();
            $t->string('id_ancien', 50)->nullable();
            $t->colonnesAudit();
        });

        // Un seul compte non révoqué par agent et par identifiant.
        DB::statement("CREATE UNIQUE INDEX compte_identifiant_unique ON noyau.compte_utilisateur (identifiant) WHERE statut <> 'REVOQUE'");
        DB::statement("CREATE UNIQUE INDEX compte_agent_unique ON noyau.compte_utilisateur (agent_id) WHERE statut <> 'REVOQUE'");
        DB::statement("ALTER TABLE noyau.compte_utilisateur ADD CONSTRAINT compte_statut CHECK (statut IN ('EN_ATTENTE_ACTIVATION', 'ACTIF', 'DESACTIVE', 'REVOQUE'))");

        Schema::create('noyau.jeton_compte', function (Blueprint $t) {
            $t->id();
            $t->foreignId('compte_id')->constrained('noyau.compte_utilisateur');
            $t->string('type', 20);
            $t->char('empreinte', 64)->unique()->comment('SHA-256 du jeton ; le jeton lui-même n\'est jamais stocké');
            $t->timestampTz('expire_le');
            $t->timestampTz('utilise_le')->nullable();
            $t->timestampTz('cree_le')->useCurrent();
            $t->unsignedBigInteger('cree_par')->nullable();
        });

        DB::statement("ALTER TABLE noyau.jeton_compte ADD CONSTRAINT jeton_type CHECK (type IN ('ACTIVATION', 'REINITIALISATION'))");

        Schema::create('noyau.attribution_role', function (Blueprint $t) {
            $t->id();
            $t->uuid('uuid')->unique();
            $t->foreignId('compte_id')->constrained('noyau.compte_utilisateur');
            $t->unsignedSmallInteger('role_id');
            $t->foreign('role_id')->references('id')->on('noyau.role');
            $t->foreignId('structure_id')->constrained('noyau.structure');
            $t->boolean('inclut_sous_structures')->default(true);
            $t->date('date_debut');
            $t->date('date_fin')->nullable();
            $t->text('motif')->nullable();
            $t->text('motif_fin')->nullable();
            $t->foreignId('attribue_par')->nullable()->constrained('noyau.compte_utilisateur');
            $t->colonnesAudit();
            $t->index(['compte_id', 'date_fin']);
        });

        DB::statement('ALTER TABLE noyau.attribution_role ADD CONSTRAINT attribution_periode CHECK (date_fin IS NULL OR date_fin >= date_debut)');
    }

    public function down(): void
    {
        foreach (['attribution_role', 'jeton_compte', 'compte_utilisateur', 'role_permission', 'role', 'permission', 'module'] as $table) {
            Schema::dropIfExists("noyau.{$table}");
        }
    }
};
