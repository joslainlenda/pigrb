<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Les six référentiels partagent la même structure ; chacun ajoute ses colonnes propres.
 * Une valeur utilisée ne se supprime pas : elle se désactive (colonne « actif »).
 */
return new class extends Migration
{
    /** @var array<string, callable(Blueprint): mixed> */
    private array $colonnesPropres;

    public function __construct()
    {
        $this->colonnesPropres = [
            'grade' => fn (Blueprint $t) => $t->boolean('responsable_structure')->default(false),
            'niveau_etudes' => fn (Blueprint $t) => null,
            'position_administrative' => fn (Blueprint $t) => null,
            'etat_civil' => fn (Blueprint $t) => $t->boolean('exige_conjoint')->default(false),
            'banque' => fn (Blueprint $t) => $t->string('code_swift', 11)->nullable(),
            'type_element_remuneration' => fn (Blueprint $t) => $t->string('question', 255)->nullable(),
        ];
    }

    public function up(): void
    {
        foreach ($this->colonnesPropres as $table => $propres) {
            Schema::create("reference.{$table}", function (Blueprint $t) use ($propres) {
                $t->smallIncrements('id');
                $t->string('code', 30)->unique();
                $t->string('libelle', 150);
                $t->smallInteger('ordre')->default(0);
                $t->boolean('actif')->default(true);
                $propres($t);
                $t->colonnesAudit();
            });

            DB::statement("ALTER TABLE reference.{$table} ADD CONSTRAINT {$table}_code_format CHECK (code ~ '^[A-Z0-9_]{1,30}$')");
        }
    }

    public function down(): void
    {
        foreach (array_keys($this->colonnesPropres) as $table) {
            Schema::dropIfExists("reference.{$table}");
        }
    }
};
