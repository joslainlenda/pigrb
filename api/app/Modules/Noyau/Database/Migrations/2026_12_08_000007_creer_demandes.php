<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Demandes publiques d'enregistrement (module 2) : la demande, ses pièces (photo),
 * son historique de statuts et les documents stockés (S3 / MinIO).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('noyau.document', function (Blueprint $t) {
            $t->id();
            $t->uuid('uuid')->unique();
            $t->string('disque', 30);
            $t->string('chemin', 255)->unique();
            $t->string('nom_original', 255)->nullable();
            $t->string('type_mime', 100);
            $t->unsignedInteger('taille');
            $t->char('empreinte_sha256', 64);
            $t->string('statut_analyse', 10)->default('EN_ATTENTE')->comment('Analyse antivirus');
            $t->colonnesAudit();
        });
        DB::statement("ALTER TABLE noyau.document ADD CONSTRAINT document_statut_analyse CHECK (statut_analyse IN ('EN_ATTENTE', 'SAIN', 'INFECTE'))");

        Schema::create('noyau.demande_enregistrement', function (Blueprint $t) {
            $t->id();
            $t->uuid('uuid')->unique();
            $t->string('numero_suivi', 20)->unique();
            $t->string('statut', 15)->default('EN_ATTENTE');
            $t->jsonb('donnees')->comment('DemandeSaisie normalisée ; numéros de compte chiffrés');
            // Copies indexées des données utiles à la recherche et aux doublons.
            $t->string('nom', 100);
            $t->string('postnom', 100);
            $t->string('prenom', 100);
            $t->date('date_naissance');
            $t->string('matricule', 7)->nullable();
            $t->string('telephone', 13);
            $t->string('email', 254);
            $t->foreignId('bureau_id')->constrained('noyau.structure');
            $t->uuid('cle_idempotence')->unique();
            $t->timestampTz('soumise_le')->useCurrent();
            $t->char('jeton_complement', 64)->nullable()->unique()->comment('Empreinte SHA-256 du jeton');
            $t->timestampTz('jeton_complement_expire_le')->nullable();
            $t->text('motif_decision')->nullable();
            $t->string('decision', 10)->nullable();
            $t->foreignId('agent_id')->nullable()->constrained('noyau.agent');
            $t->foreignId('traitee_par')->nullable()->constrained('noyau.compte_utilisateur');
            $t->timestampTz('traitee_le')->nullable();
            $t->string('id_ancien', 50)->nullable();
            $t->colonnesAudit();
            $t->index(['statut', 'soumise_le']);
            $t->index('matricule');
            $t->index('telephone');
        });
        DB::statement("ALTER TABLE noyau.demande_enregistrement ADD CONSTRAINT demande_statut CHECK (statut IN ('EN_ATTENTE', 'EN_VERIFICATION', 'A_COMPLETER', 'ACCEPTEE', 'REJETEE'))");
        DB::statement("ALTER TABLE noyau.demande_enregistrement ADD CONSTRAINT demande_decision CHECK (decision IS NULL OR decision IN ('CREATION', 'FUSION'))");
        DB::statement('CREATE INDEX demande_nom_index ON noyau.demande_enregistrement (lower(nom), lower(postnom), lower(prenom))');

        Schema::create('noyau.demande_piece', function (Blueprint $t) {
            $t->id();
            $t->foreignId('demande_id')->constrained('noyau.demande_enregistrement')->cascadeOnDelete();
            $t->foreignId('document_id')->constrained('noyau.document');
            $t->string('nature', 20)->default('PHOTO');
            $t->colonnesAudit();
            $t->index('demande_id');
        });

        // Historique des statuts et des corrections : on n'y ajoute que des lignes.
        Schema::create('noyau.demande_historique', function (Blueprint $t) {
            $t->id();
            $t->foreignId('demande_id')->constrained('noyau.demande_enregistrement')->cascadeOnDelete();
            $t->string('statut_avant', 15)->nullable();
            $t->string('statut_apres', 15);
            $t->text('commentaire')->nullable();
            $t->jsonb('corrections')->nullable()->comment('Valeurs soumises et corrigées');
            $t->colonnesAudit();
            $t->index('demande_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('noyau.demande_historique');
        Schema::dropIfExists('noyau.demande_piece');
        Schema::dropIfExists('noyau.demande_enregistrement');
        Schema::dropIfExists('noyau.document');
    }
};
