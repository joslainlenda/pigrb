<?php

namespace App\Modules\Noyau\Database\Seeders;

use Illuminate\Database\Seeder;

/**
 * Données de référence sans aucun agent : référentiels, structures, rôles et permissions.
 * Utilisé par les tests, qui créent eux-mêmes leurs agents fictifs.
 */
class SocleSeeder extends Seeder
{
    public function run(): void
    {
        $this->call([ReferentielsSeeder::class, StructuresSeeder::class, AccesSeeder::class]);
    }
}
