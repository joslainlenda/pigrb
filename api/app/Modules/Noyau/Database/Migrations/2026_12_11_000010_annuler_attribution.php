<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Une attribution peut finir la veille de son début : elle n'a alors jamais été en vigueur.
 * C'est ainsi qu'on retire tout de suite un rôle attribué le jour même (la date de fin
 * étant incluse, une fin au jour du début le laissait actif jusqu'à minuit).
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement('ALTER TABLE noyau.attribution_role DROP CONSTRAINT attribution_periode');
        DB::statement("ALTER TABLE noyau.attribution_role ADD CONSTRAINT attribution_periode CHECK (date_fin IS NULL OR date_fin >= date_debut - INTERVAL '1 day')");
    }

    public function down(): void
    {
        DB::statement('UPDATE noyau.attribution_role SET date_fin = date_debut WHERE date_fin < date_debut');
        DB::statement('ALTER TABLE noyau.attribution_role DROP CONSTRAINT attribution_periode');
        DB::statement('ALTER TABLE noyau.attribution_role ADD CONSTRAINT attribution_periode CHECK (date_fin IS NULL OR date_fin >= date_debut)');
    }
};
