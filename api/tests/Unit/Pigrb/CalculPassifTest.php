<?php

use App\Modules\Pigrb\Evaluation\Resultat;
use App\Modules\Pigrb\Passifs\CalculPassif;

/* Calculs des passifs éventuels (étape 5g) : jamais de zéro à la place d'une valeur absente. */

it('calcule l\'encours exposé et l\'exposition attendue', function () {
    expect(CalculPassif::encours(500, 100))->toBe(400.0);
    $exposition = CalculPassif::exposition('ACTIF', 500, 100, 20);
    expect($exposition->calcule())->toBeTrue()
        ->and($exposition->nombre())->toBe(80.0)
        ->and($exposition->formule)->toBe(CalculPassif::FORMULE_EXPOSITION);
});

it('rend l\'exposition non calculable sans probabilité, et nulle pour un passif éteint', function () {
    $sans = CalculPassif::exposition('ACTIF', 500, 0, null);
    expect($sans->calcule())->toBeFalse()
        ->and($sans->valeur)->toBeNull()
        ->and($sans->raison)->toContain('Probabilité');

    expect(CalculPassif::exposition('ETEINT', 500, 0, null)->nombre())->toBe(0.0);
});

it('rapporte l\'exposition au PIB, ou dit pourquoi elle ne l\'est pas', function () {
    $exposition = Resultat::valeur(500.0, CalculPassif::FORMULE_EXPOSITION);
    expect(CalculPassif::expositionPib($exposition, '2026', 100000, null)->nombre())->toBe(0.5);
    expect(CalculPassif::expositionPib($exposition, null, 100000, null)->raison)->toContain('Année');
    expect(CalculPassif::expositionPib($exposition, '2026', null, 'PIB nominal 2026 : aucune donnée validée.')->raison)->toContain('aucune donnée');
    expect(CalculPassif::expositionPib($exposition, '2026', 0.0, null)->calcule())->toBeFalse();
    $impossible = Resultat::impossible('Probabilité d\'appel non renseignée.', CalculPassif::FORMULE_EXPOSITION);
    expect(CalculPassif::expositionPib($impossible, '2026', 100000, null)->raison)->toContain('Probabilité');
});
