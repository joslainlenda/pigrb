<?php

namespace Database\Seeders;

use App\Modules\Noyau\Database\Seeders\SocleSeeder;
use App\Modules\Pigrb\Database\Seeders\PigrbSeeder;
use Illuminate\Database\Seeder;

/**
 * Données de référence de tous les modules, sans aucun agent. Utilisé par les tests.
 */
class SoclePlateformeSeeder extends Seeder
{
    public function run(): void
    {
        $this->call([SocleSeeder::class, PigrbSeeder::class]);
    }
}
