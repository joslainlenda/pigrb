<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * PIGRB, étape 5g : passifs éventuels (garanties, PPP, contentieux, engagements conditionnels),
 * avec l'historique de leurs changements de statut (en ajout seul). Montants en milliards de CDF.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pigrb.passif_eventuel', function (Blueprint $t) {
            $t->id();
            $t->uuid('uuid')->unique();
            $t->string('reference', 20)->unique()->comment('PE-AAAA-NNNN');
            $t->string('intitule', 255);
            $t->string('nature', 30);
            $t->text('description');
            $t->string('beneficiaire', 255)->comment('Bénéficiaire de l\'engagement (créancier, partenaire, demandeur)');
            $t->string('institution', 255)->nullable()->comment('Institution publique qui porte l\'engagement');
            $t->string('fondement', 500)->nullable()->comment('Acte juridique : convention, contrat, décision');
            $t->date('date_octroi')->nullable();
            $t->date('date_echeance')->nullable();
            $t->decimal('montant_maximal', 18, 3)->comment('Milliards de CDF : engagement maximal de l\'État');
            $t->decimal('montant_appele', 18, 3)->default(0)->comment('Milliards de CDF : montant déjà appelé, cumulé');
            $t->string('unite_montant', 10)->default('MDS_CDF');
            $t->decimal('probabilite_appel', 5, 2)->nullable()->comment('% : probabilité que l\'engagement soit appelé');
            $t->text('justification_probabilite')->nullable();
            $t->string('source', 500)->nullable();
            $t->string('periode_reference', 4)->nullable()->comment('Année du PIB de référence');
            $t->foreignId('fiche_id')->nullable()->constrained('pigrb.fiche_risque')->comment('Risque lié');
            $t->string('statut', 12);
            $t->colonnesAudit();
            $t->index('fiche_id');
            $t->index('statut');
        });
        DB::statement("ALTER TABLE pigrb.passif_eventuel ADD CONSTRAINT passif_nature CHECK (nature IN ('GARANTIE', 'PPP', 'CONTENTIEUX', 'ENGAGEMENT_CONDITIONNEL'))");
        DB::statement("ALTER TABLE pigrb.passif_eventuel ADD CONSTRAINT passif_statut CHECK (statut IN ('ACTIF', 'APPELE', 'ETEINT'))");
        DB::statement('ALTER TABLE pigrb.passif_eventuel ADD CONSTRAINT passif_montants CHECK (montant_maximal >= 0 AND montant_appele >= 0 AND montant_appele <= montant_maximal)');
        DB::statement('ALTER TABLE pigrb.passif_eventuel ADD CONSTRAINT passif_probabilite CHECK (probabilite_appel IS NULL OR (probabilite_appel >= 0 AND probabilite_appel <= 100))');
        DB::statement('ALTER TABLE pigrb.passif_eventuel ADD CONSTRAINT passif_dates CHECK (date_echeance IS NULL OR date_octroi IS NULL OR date_echeance >= date_octroi)');

        Schema::create('pigrb.passif_historique', function (Blueprint $t) {
            $t->id();
            $t->foreignId('passif_id')->constrained('pigrb.passif_eventuel')->cascadeOnDelete();
            $t->string('action', 30);
            $t->string('statut_avant', 12)->nullable();
            $t->string('statut_apres', 12);
            $t->string('commentaire', 2000)->nullable();
            $t->timestampTz('cree_le')->useCurrent();
            $t->foreignId('cree_par')->nullable()->constrained('noyau.compte_utilisateur');
            $t->index('passif_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pigrb.passif_historique');
        Schema::dropIfExists('pigrb.passif_eventuel');
    }
};
