<?php

namespace Database\Seeders;

use App\Modules\Noyau\Database\Seeders\AccesSeeder;
use App\Modules\Noyau\Database\Seeders\AgentsFictifsSeeder;
use App\Modules\Noyau\Database\Seeders\ReferentielsSeeder;
use App\Modules\Noyau\Database\Seeders\StructuresSeeder;
use App\Modules\Pigrb\Database\Seeders\PigrbSeeder;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call([
            ReferentielsSeeder::class,
            StructuresSeeder::class,
            AccesSeeder::class,
            PigrbSeeder::class,
            // Agents inventés, hors production uniquement (aucune donnée réelle).
            AgentsFictifsSeeder::class,
        ]);
    }
}
