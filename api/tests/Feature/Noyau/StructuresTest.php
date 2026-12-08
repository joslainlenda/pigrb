<?php

use App\Modules\Noyau\Models\Structure;

it('exige une session', function () {
    $this->getJson('/api/v1/noyau/structures')
        ->assertUnauthorized()
        ->assertHeader('Content-Type', 'application/problem+json');
});

it('renvoie l\'arbre des 29 structures : DEAMB, 7 divisions, 21 bureaux', function () {
    $this->actingAs(creerCompte());

    $arbre = $this->getJson('/api/v1/noyau/structures')->assertOk()->json();

    expect($arbre['code'])->toBe('DEAMB')
        ->and($arbre['type'])->toBe('DIRECTION')
        ->and($arbre['enfants'])->toHaveCount(7)
        ->and(collect($arbre['enfants'])->sum(fn ($d) => count($d['enfants'])))->toBe(21);

    $rb = collect($arbre['enfants'])->firstWhere('code', 'DIV-RB');
    expect(collect($rb['enfants'])->pluck('code')->all())
        ->toBe(['BUR-RB-INST', 'BUR-RB-MACRO', 'BUR-RB-MODEL', 'BUR-RB-SPEC']);
});

it('désigne comme responsable l\'agent affecté avec le grade correspondant', function () {
    $this->actingAs(creerCompte());
    $chef = creerAgent('DIV-RB', 'CD');
    creerAgent('DIV-RB', 'ATA1');
    $directeur = creerAgent('DEAMB', 'DIRECTEUR');

    $arbre = $this->getJson('/api/v1/noyau/structures')->json();
    $rb = collect($arbre['enfants'])->firstWhere('code', 'DIV-RB');

    expect($arbre['responsable']['uuid'])->toBe($directeur->uuid)
        ->and($rb['responsable']['uuid'])->toBe($chef->uuid)
        ->and($rb['responsable']['grade'])->toBe('CD')
        ->and(collect($rb['enfants'])->firstWhere('code', 'BUR-RB-MACRO')['responsable'])->toBeNull();
});

it('masque les structures fermées sauf demande explicite', function () {
    $this->actingAs(creerCompte());
    Structure::query()->where('code', 'BUR-SD-SEC')->update(['valide_au' => '2026-06-30']);

    $sd = fn (array $arbre) => collect($arbre['enfants'])->firstWhere('code', 'DIV-SD');

    expect($sd($this->getJson('/api/v1/noyau/structures')->json())['enfants'])->toBeEmpty();

    $ferme = $sd($this->getJson('/api/v1/noyau/structures?inclure_inactives=true')->json())['enfants'][0];
    expect($ferme['actif'])->toBeFalse()->and($ferme['valide_au'])->toBe('2026-06-30');
});
