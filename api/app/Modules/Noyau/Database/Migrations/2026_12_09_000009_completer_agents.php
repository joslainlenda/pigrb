<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Module 3 : fiche agent complète. Colonnes administratives, formation, position et famille sur
 * noyau.agent ; tables des transferts, enfants, éléments de rémunération (historisés) et comptes
 * bancaires (numéros chiffrés). Le grade actuel reste grade_id.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('noyau.agent', function (Blueprint $t) {
            $t->date('date_arrete_admission')->nullable();
            $t->foreignId('grade_engagement_id')->nullable()->constrained('reference.grade');
            $t->string('reference_arrete_admission', 255)->nullable();
            $t->string('reference_avancement_grade', 255)->nullable();
            $t->foreignId('niveau_etudes_id')->nullable()->constrained('reference.niveau_etudes');
            $t->string('domaine_etudes', 255)->nullable();
            $t->string('formation_complementaire', 500)->nullable();
            $t->boolean('besoin_formation')->default(false);
            $t->string('domaine_formation_souhaite', 255)->nullable();
            $t->foreignId('position_administrative_id')->nullable()->constrained('reference.position_administrative');
            $t->foreignId('etat_civil_id')->nullable()->constrained('reference.etat_civil');
            $t->string('nom_conjoint', 200)->nullable();
            $t->string('contact_famille', 13)->nullable()->comment('+243XXXXXXXXX');
            $t->smallInteger('nombre_enfants')->default(0);
            $t->foreignId('photo_document_id')->nullable()->constrained('noyau.document');
        });
        DB::statement('ALTER TABLE noyau.agent ADD CONSTRAINT agent_nombre_enfants CHECK (nombre_enfants BETWEEN 0 AND 30)');

        Schema::create('noyau.agent_transfert', function (Blueprint $t) {
            $t->id();
            $t->uuid('uuid')->unique();
            $t->foreignId('agent_id')->constrained('noyau.agent');
            $t->string('reference_arrete', 255);
            $t->date('date_arrete')->nullable();
            $t->string('commentaire', 1000)->nullable();
            $t->colonnesAudit();
            $t->index('agent_id');
        });

        Schema::create('noyau.agent_enfant', function (Blueprint $t) {
            $t->id();
            $t->foreignId('agent_id')->constrained('noyau.agent')->cascadeOnDelete();
            $t->string('nom_complet', 200);
            $t->date('date_naissance')->nullable();
            $t->colonnesAudit();
            $t->index('agent_id');
        });

        // Une ligne par période : « perçu ou non » d'un type, à partir de date_debut.
        Schema::create('noyau.agent_element_remuneration', function (Blueprint $t) {
            $t->id();
            $t->foreignId('agent_id')->constrained('noyau.agent');
            $t->foreignId('type_id')->constrained('reference.type_element_remuneration');
            $t->boolean('percu');
            $t->date('date_debut');
            $t->date('date_fin')->nullable();
            $t->colonnesAudit();
        });
        DB::statement('CREATE UNIQUE INDEX agent_element_en_cours ON noyau.agent_element_remuneration (agent_id, type_id) WHERE date_fin IS NULL');
        DB::statement('ALTER TABLE noyau.agent_element_remuneration ADD CONSTRAINT agent_element_periode CHECK (date_fin IS NULL OR date_fin >= date_debut)');

        // Numéro chiffré (clé de l'application) ; empreinte HMAC pour repérer un numéro déjà rattaché ailleurs.
        Schema::create('noyau.agent_compte_bancaire', function (Blueprint $t) {
            $t->id();
            $t->uuid('uuid')->unique();
            $t->foreignId('agent_id')->constrained('noyau.agent');
            $t->foreignId('banque_id')->constrained('reference.banque');
            $t->text('numero_chiffre');
            $t->char('numero_fin', 4);
            $t->char('numero_empreinte', 64);
            $t->boolean('principal')->default(false);
            $t->date('date_debut');
            $t->date('date_fin')->nullable();
            $t->colonnesAudit();
            $t->index('agent_id');
            $t->index('numero_empreinte');
        });
        DB::statement('CREATE UNIQUE INDEX agent_compte_principal ON noyau.agent_compte_bancaire (agent_id) WHERE principal AND date_fin IS NULL');
        DB::statement('ALTER TABLE noyau.agent_compte_bancaire ADD CONSTRAINT agent_compte_periode CHECK (date_fin IS NULL OR date_fin >= date_debut)');
    }

    public function down(): void
    {
        Schema::dropIfExists('noyau.agent_compte_bancaire');
        Schema::dropIfExists('noyau.agent_element_remuneration');
        Schema::dropIfExists('noyau.agent_enfant');
        Schema::dropIfExists('noyau.agent_transfert');
        DB::statement('ALTER TABLE noyau.agent DROP CONSTRAINT IF EXISTS agent_nombre_enfants');
        Schema::table('noyau.agent', function (Blueprint $t) {
            $t->dropConstrainedForeignId('photo_document_id');
            $t->dropConstrainedForeignId('etat_civil_id');
            $t->dropConstrainedForeignId('position_administrative_id');
            $t->dropConstrainedForeignId('niveau_etudes_id');
            $t->dropConstrainedForeignId('grade_engagement_id');
            $t->dropColumn(['date_arrete_admission', 'reference_arrete_admission', 'reference_avancement_grade',
                'domaine_etudes', 'formation_complementaire', 'besoin_formation', 'domaine_formation_souhaite',
                'nom_conjoint', 'contact_famille', 'nombre_enfants']);
        });
    }
};
