<?php

namespace Database\Seeders;

use App\Modules\Noyau\Database\Seeders\ReferentielsSeeder;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call([
            ReferentielsSeeder::class,
            // Itération 1 : StructuresSeeder (29 structures codées) et 482 agents fictifs.
        ]);
    }
}
