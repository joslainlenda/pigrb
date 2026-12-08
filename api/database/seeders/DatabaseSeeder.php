<?php

namespace Database\Seeders;

use App\Modules\Noyau\Database\Seeders\AccesSeeder;
use App\Modules\Noyau\Database\Seeders\AgentsFictifsSeeder;
use App\Modules\Noyau\Database\Seeders\ReferentielsSeeder;
use App\Modules\Noyau\Database\Seeders\StructuresSeeder;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call([
            ReferentielsSeeder::class,
            StructuresSeeder::class,
            AccesSeeder::class,
            // Agents inventés, hors production uniquement (aucune donnée réelle).
            AgentsFictifsSeeder::class,
        ]);
    }
}
