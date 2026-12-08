<?php

use App\Modules\Noyau\Database\Seeders\ReferentielsSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

beforeEach(fn () => $this->actingAs(creerCompte()));

it('exige une session', function () {
    auth()->guard('web')->logout();

    $this->getJson('/api/v1/noyau/referentiels/grade')->assertUnauthorized();
});

it('renvoie les 10 grades dans l\'ordre, avec le marqueur de responsable', function () {
    $reponse = $this->getJson('/api/v1/noyau/referentiels/grade')->assertOk();

    expect($reponse->json())->toHaveCount(10)
        ->and($reponse->json('0'))->toMatchArray([
            'code' => 'DIRECTEUR',
            'libelle' => 'Directeur',
            'actif' => true,
            'attributs' => ['responsable_structure' => true],
        ])
        ->and($reponse->json('3.code'))->toBe('ATA1')
        ->and($reponse->json('3.attributs.responsable_structure'))->toBeFalse();
});

it('expose les trois primes et le salaire de base validés', function () {
    $codes = collect($this->getJson('/api/v1/noyau/referentiels/type_element_remuneration')->json())->pluck('code');

    expect($codes->all())->toBe(['SALAIRE_BASE', 'PRIME_DIRECTION', 'PRIME_ETAT', 'PRIME_ANALYSE_MACRO', 'FRAP']);
});

it('répond par une erreur problem+json pour un référentiel inconnu', function () {
    $this->getJson('/api/v1/noyau/referentiels/fonction')
        ->assertNotFound()
        ->assertHeader('Content-Type', 'application/problem+json')
        ->assertJsonPath('status', 404);
});

it('refuse un code qui ne respecte pas le format', function () {
    DB::table('reference.grade')->insert(['code' => 'ata3', 'libelle' => 'Code invalide']);
})->throws(QueryException::class);

it('ne duplique rien quand les référentiels sont rechargés', function () {
    $this->seed(ReferentielsSeeder::class);

    expect(DB::table('reference.grade')->count())->toBe(10);
});
