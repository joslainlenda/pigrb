<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Messagerie interne (12/12/2026) : conversations entre comptes, messages en ajout seul (ni
 * modification ni suppression), pièces jointes passées à l'antivirus. Chaque participant garde
 * son propre état : dernier message lu et archivage.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement('CREATE SCHEMA IF NOT EXISTS messagerie');

        Schema::create('messagerie.conversation', function (Blueprint $t) {
            $t->id();
            $t->uuid('uuid')->unique();
            $t->string('sujet', 200);
            $t->timestampTz('dernier_message_le')->useCurrent();
            $t->colonnesAudit();
            $t->index('dernier_message_le');
        });

        Schema::create('messagerie.message', function (Blueprint $t) {
            $t->id();
            $t->uuid('uuid')->unique();
            $t->foreignId('conversation_id')->constrained('messagerie.conversation');
            $t->foreignId('auteur_id')->constrained('noyau.compte_utilisateur');
            $t->text('corps');
            $t->colonnesAudit();
            $t->index(['conversation_id', 'id']);
        });
        DB::statement('ALTER TABLE messagerie.message ADD CONSTRAINT message_corps CHECK (length(btrim(corps)) > 0)');

        Schema::create('messagerie.participant', function (Blueprint $t) {
            $t->id();
            $t->foreignId('conversation_id')->constrained('messagerie.conversation');
            $t->foreignId('compte_id')->constrained('noyau.compte_utilisateur');
            $t->unsignedBigInteger('dernier_lu_id')->nullable()->comment('Dernier message lu (id de messagerie.message)');
            $t->timestampTz('archive_le')->nullable();
            $t->colonnesAudit();
            $t->unique(['conversation_id', 'compte_id']);
            $t->index('compte_id');
        });

        Schema::create('messagerie.piece_jointe', function (Blueprint $t) {
            $t->id();
            $t->uuid('uuid')->unique();
            $t->foreignId('message_id')->constrained('messagerie.message');
            $t->foreignId('document_id')->constrained('noyau.document');
            $t->colonnesAudit();
            $t->index('message_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('messagerie.piece_jointe');
        Schema::dropIfExists('messagerie.participant');
        Schema::dropIfExists('messagerie.message');
        Schema::dropIfExists('messagerie.conversation');
        DB::statement('DROP SCHEMA IF EXISTS messagerie');
    }
};
