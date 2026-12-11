<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Formulaire d'évaluation en sept rubriques (11/12/2026) : textes de cadrage, de perte et de
 * résiduel, et mesures d'atténuation rattachées à l'évaluation (figées avec elle une fois validée).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pigrb.evaluation', function (Blueprint $t) {
            $t->text('commentaire')->nullable()->comment('Contexte de l\'évaluation');
            $t->text('evenement_attendu')->nullable();
            $t->string('periode_historique', 50)->nullable()->comment('Période des données utilisées, ex. 2015-2025');
            $t->text('justification_perte')->nullable();
            $t->text('limites_calcul')->nullable();
            $t->text('commentaire_residuel')->nullable();
        });

        Schema::create('pigrb.evaluation_mesure', function (Blueprint $t) {
            $t->id();
            $t->foreignId('evaluation_id')->constrained('pigrb.evaluation')->cascadeOnDelete();
            $t->smallInteger('ordre');
            $t->string('intitule', 255);
            $t->string('objectif', 500)->nullable();
            $t->text('description');
            $t->string('responsable', 255)->nullable();
            $t->string('institution', 255)->nullable();
            $t->decimal('cout_estime', 18, 3)->nullable()->comment('Milliards de CDF');
            $t->decimal('cout_reel', 18, 3)->nullable()->comment('Milliards de CDF');
            $t->string('statut', 15);
            $t->date('date_debut')->nullable();
            $t->date('date_fin_prevue')->nullable();
            $t->text('resultat')->nullable();
            $t->text('indicateur')->nullable();
            $t->colonnesAudit();
            $t->index('evaluation_id');
        });
        DB::statement("ALTER TABLE pigrb.evaluation_mesure ADD CONSTRAINT mesure_statut CHECK (statut IN ('PLANIFIEE', 'EN_COURS', 'REALISEE', 'SUSPENDUE'))");
        DB::statement('ALTER TABLE pigrb.evaluation_mesure ADD CONSTRAINT mesure_couts CHECK ((cout_estime IS NULL OR cout_estime >= 0) AND (cout_reel IS NULL OR cout_reel >= 0))');
        DB::statement('ALTER TABLE pigrb.evaluation_mesure ADD CONSTRAINT mesure_dates CHECK (date_fin_prevue IS NULL OR date_debut IS NULL OR date_fin_prevue >= date_debut)');
    }

    public function down(): void
    {
        Schema::dropIfExists('pigrb.evaluation_mesure');
        Schema::table('pigrb.evaluation', function (Blueprint $t) {
            $t->dropColumn(['commentaire', 'evenement_attendu', 'periode_historique', 'justification_perte', 'limites_calcul', 'commentaire_residuel']);
        });
    }
};
