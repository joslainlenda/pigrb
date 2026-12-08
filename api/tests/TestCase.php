<?php

namespace Tests;

use App\Modules\Noyau\Database\Seeders\SocleSeeder;
use App\Modules\Noyau\Models\ValeurReferentiel;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    /** Référentiels, structures, rôles et permissions chargés une fois, avant la première transaction. */
    protected bool $seed = true;

    protected string $seeder = SocleSeeder::class;

    protected function setUp(): void
    {
        parent::setUp();
        ValeurReferentiel::viderCache();

        // Les requêtes de test passent pour celles du front Angular (session Sanctum en mode SPA).
        $this->withHeader('Referer', 'http://localhost:4200');
    }
}
