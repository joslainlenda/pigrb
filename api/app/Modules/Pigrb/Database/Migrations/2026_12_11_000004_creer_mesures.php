<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * PIGRB, étape 5c : mesures d'atténuation rattachées au risque, avec leur suivi d'exécution
 * (points datés, en ajout seul) et leurs justificatifs (documents passés à l'antivirus).
 * Les évaluations gardent leur photo des mesures, reliée à la mesure du risque.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pigrb.mesure_attenuation', function (Blueprint $t) {
            $t->id();
            $t->uuid('uuid')->unique();
            $t->foreignId('fiche_id')->constrained('pigrb.fiche_risque');
            $t->smallInteger('numero')->comment('Rang de la mesure pour le risque : référence <fiche>-M01');
            $t->string('intitule', 255);
            $t->string('objectif', 500)->nullable();
            $t->text('description');
            $t->string('responsable', 255)->nullable();
            $t->string('institution', 255)->nullable();
            $t->date('date_debut')->nullable();
            $t->date('date_fin_prevue')->nullable();
            $t->date('date_fin_reelle')->nullable();
            $t->decimal('cout_estime', 18, 3)->nullable()->comment('Milliards de CDF');
            $t->decimal('cout_execute', 18, 3)->nullable()->comment('Milliards de CDF, cumulé');
            $t->string('unite_montant', 10)->default('MDS_CDF');
            $t->string('periode_cout', 20)->nullable();
            $t->string('source_cout', 255)->nullable();
            $t->text('indicateur')->nullable()->comment('Indicateur de résultat');
            $t->decimal('avancement', 5, 2)->nullable()->comment('% d\'avancement');
            $t->string('statut', 15);
            $t->text('resultats')->nullable();
            $t->text('commentaire')->nullable();
            $t->colonnesAudit();
            $t->unique(['fiche_id', 'numero']);
        });
        DB::statement("ALTER TABLE pigrb.mesure_attenuation ADD CONSTRAINT mesure_risque_statut CHECK (statut IN ('PLANIFIEE', 'EN_COURS', 'REALISEE', 'SUSPENDUE', 'ABANDONNEE'))");
        DB::statement('ALTER TABLE pigrb.mesure_attenuation ADD CONSTRAINT mesure_risque_couts CHECK ((cout_estime IS NULL OR cout_estime >= 0) AND (cout_execute IS NULL OR cout_execute >= 0))');
        DB::statement('ALTER TABLE pigrb.mesure_attenuation ADD CONSTRAINT mesure_risque_avancement CHECK (avancement IS NULL OR (avancement >= 0 AND avancement <= 100))');
        DB::statement('ALTER TABLE pigrb.mesure_attenuation ADD CONSTRAINT mesure_risque_dates CHECK ((date_fin_prevue IS NULL OR date_debut IS NULL OR date_fin_prevue >= date_debut) AND (date_fin_reelle IS NULL OR date_debut IS NULL OR date_fin_reelle >= date_debut))');

        // Points de suivi : on n'y ajoute que des lignes.
        Schema::create('pigrb.mesure_suivi', function (Blueprint $t) {
            $t->id();
            $t->foreignId('mesure_id')->constrained('pigrb.mesure_attenuation')->cascadeOnDelete();
            $t->date('date_suivi');
            $t->decimal('avancement', 5, 2)->nullable();
            $t->decimal('cout_execute', 18, 3)->nullable()->comment('Milliards de CDF, cumulé à la date');
            $t->string('statut', 15);
            $t->text('commentaire');
            $t->colonnesAudit();
            $t->index('mesure_id');
        });

        Schema::create('pigrb.mesure_justificatif', function (Blueprint $t) {
            $t->id();
            $t->uuid('uuid')->unique();
            $t->foreignId('mesure_id')->constrained('pigrb.mesure_attenuation')->cascadeOnDelete();
            $t->foreignId('document_id')->constrained('noyau.document');
            $t->string('libelle', 255);
            $t->colonnesAudit();
            $t->index('mesure_id');
        });

        Schema::table('pigrb.evaluation_mesure', function (Blueprint $t) {
            $t->foreignId('mesure_id')->nullable()->constrained('pigrb.mesure_attenuation')
                ->comment('Mesure du risque dont la ligne est la photo, s\'il y a lieu');
        });
    }

    public function down(): void
    {
        Schema::table('pigrb.evaluation_mesure', function (Blueprint $t) {
            $t->dropConstrainedForeignId('mesure_id');
        });
        Schema::dropIfExists('pigrb.mesure_justificatif');
        Schema::dropIfExists('pigrb.mesure_suivi');
        Schema::dropIfExists('pigrb.mesure_attenuation');
    }
};
