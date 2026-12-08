<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * noyau.structure : la DEAMB, ses divisions et ses bureaux.
 * Une structure ne se supprime pas : elle se ferme (valide_au).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('noyau.structure', function (Blueprint $t) {
            $t->id();
            $t->uuid('uuid')->unique();
            $t->string('type', 10);
            $t->string('code', 30)->unique();
            $t->string('libelle', 200);
            $t->foreignId('parent_id')->nullable()->constrained('noyau.structure');
            $t->date('valide_du')->useCurrent();
            $t->date('valide_au')->nullable();
            $t->string('id_ancien', 50)->nullable();
            $t->colonnesAudit();
        });

        DB::statement("ALTER TABLE noyau.structure ADD CONSTRAINT structure_type CHECK (type IN ('DIRECTION', 'DIVISION', 'BUREAU'))");
        DB::statement("ALTER TABLE noyau.structure ADD CONSTRAINT structure_code_format CHECK (code ~ '^[A-Z0-9-]{2,30}$')");
        DB::statement("ALTER TABLE noyau.structure ADD CONSTRAINT structure_racine CHECK ((type = 'DIRECTION') = (parent_id IS NULL))");
        DB::statement('ALTER TABLE noyau.structure ADD CONSTRAINT structure_periode CHECK (valide_au IS NULL OR valide_au >= valide_du)');
    }

    public function down(): void
    {
        Schema::dropIfExists('noyau.structure');
    }
};
