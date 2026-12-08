<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Un élément de rémunération versé sur un compte bancaire : s'il est perçu,
 * le formulaire public exige au moins un compte (contrat, DemandeSaisie.comptes_bancaires).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('reference.type_element_remuneration', function (Blueprint $t) {
            $t->boolean('exige_compte')->default(false);
        });
    }

    public function down(): void
    {
        Schema::table('reference.type_element_remuneration', function (Blueprint $t) {
            $t->dropColumn('exige_compte');
        });
    }
};
