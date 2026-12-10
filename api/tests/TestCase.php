<?php

namespace Tests;

use App\Modules\Noyau\Models\ValeurReferentiel;
use Database\Seeders\SoclePlateformeSeeder;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    /** Référentiels, structures, rôles, permissions et nomenclature PIGRB chargés une fois, avant la première transaction. */
    protected bool $seed = true;

    protected string $seeder = SoclePlateformeSeeder::class;

    protected function setUp(): void
    {
        parent::setUp();
        ValeurReferentiel::viderCache();

        // Les requêtes de test passent pour celles du front Angular (session Sanctum en mode SPA).
        $this->withHeader('Referer', 'http://localhost:4200');
    }
}
