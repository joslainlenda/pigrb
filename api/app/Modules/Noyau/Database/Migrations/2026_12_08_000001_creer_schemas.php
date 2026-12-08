<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Les trois schémas du modèle : « reference » (référentiels), « noyau » (données métier)
 * et « audit » (traces en ajout seul).
 */
return new class extends Migration
{
    public function up(): void
    {
        foreach (['reference', 'noyau', 'audit'] as $schema) {
            DB::statement("CREATE SCHEMA IF NOT EXISTS {$schema}");
        }
    }

    public function down(): void
    {
        foreach (['audit', 'noyau', 'reference'] as $schema) {
            DB::statement("DROP SCHEMA IF EXISTS {$schema} CASCADE");
        }
    }
};
