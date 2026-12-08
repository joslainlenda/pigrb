<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Fiche agent simplifiée (module « Utilisateurs et accès ») et historique des affectations.
 * Le module 3 complétera la fiche (formation, position, famille, rémunération, comptes bancaires).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('noyau.agent', function (Blueprint $t) {
            $t->id();
            $t->uuid('uuid')->unique();
            $t->string('matricule', 7)->nullable()->comment('Chiffres seuls ; nul si N.U');
            $t->string('matricule_statut', 15);
            $t->string('nom', 100);
            $t->string('postnom', 100);
            $t->string('prenom', 100);
            $t->char('sexe', 1);
            $t->date('date_naissance')->nullable();
            $t->string('ville_naissance', 100)->nullable();
            $t->string('pays_naissance', 100)->nullable();
            $t->string('telephone', 13)->nullable()->comment('+243XXXXXXXXX');
            $t->string('email', 254)->nullable();
            $t->string('adresse', 500)->nullable();
            $t->foreignId('grade_id')->nullable()->constrained('reference.grade');
            $t->string('statut', 10)->default('ACTIF');
            $t->date('statut_date')->nullable();
            $t->string('id_ancien', 50)->nullable();
            $t->colonnesAudit();
        });

        DB::statement('CREATE UNIQUE INDEX agent_matricule_unique ON noyau.agent (matricule) WHERE matricule IS NOT NULL');
        DB::statement("ALTER TABLE noyau.agent ADD CONSTRAINT agent_matricule_format CHECK (
            (matricule_statut = 'ATTRIBUE' AND matricule ~ '^[0-9]{6,7}$')
            OR (matricule_statut = 'NON_ATTRIBUE' AND matricule IS NULL))");
        DB::statement("ALTER TABLE noyau.agent ADD CONSTRAINT agent_sexe CHECK (sexe IN ('M', 'F'))");
        DB::statement("ALTER TABLE noyau.agent ADD CONSTRAINT agent_statut CHECK (statut IN ('ACTIF', 'INACTIF', 'PARTI', 'RETRAITE', 'DECEDE'))");
        DB::statement('CREATE INDEX agent_nom_index ON noyau.agent (lower(nom), lower(postnom), lower(prenom))');

        Schema::create('noyau.agent_affectation', function (Blueprint $t) {
            $t->id();
            $t->foreignId('agent_id')->constrained('noyau.agent');
            $t->foreignId('structure_id')->constrained('noyau.structure');
            $t->string('reference_commission', 255)->nullable();
            $t->date('date_commission')->nullable();
            $t->date('date_debut');
            $t->date('date_fin')->nullable();
            $t->colonnesAudit();
            $t->index('structure_id');
        });

        DB::statement('CREATE UNIQUE INDEX agent_affectation_en_cours ON noyau.agent_affectation (agent_id) WHERE date_fin IS NULL');
        DB::statement('ALTER TABLE noyau.agent_affectation ADD CONSTRAINT agent_affectation_periode CHECK (date_fin IS NULL OR date_fin >= date_debut)');
    }

    public function down(): void
    {
        Schema::dropIfExists('noyau.agent_affectation');
        Schema::dropIfExists('noyau.agent');
    }
};
