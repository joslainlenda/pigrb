<?php

use App\Modules\Pigrb\Evaluation\CalculRisque;
use App\Modules\Pigrb\Evaluation\Methode;
use App\Modules\Pigrb\Evaluation\Resultat;

/*
 * Service de calcul central (PIGRB, étape 5b), avec les exemples de la référence
 * (proposition, section 4.1) et les bornes provisoires de l'ancienne application.
 */

function calcul(): CalculRisque
{
    return new CalculRisque(Methode::provisoire());
}

/** @param list<array{montant: ?float, pib: ?float, sens: string}> $impacts */
function saisieCalcul(?float $probabilite, array $impacts, ?float $probabiliteResiduelle = null, ?float $montantResiduel = null): array
{
    return ['probabilite' => $probabilite, 'impacts' => $impacts,
        'probabilite_residuelle' => $probabiliteResiduelle, 'montant_residuel' => $montantResiduel];
}

it('calcule l\'impact en % du PIB : 500 / 100 000 → 0,5 %', function () {
    expect(calcul()->impactPib(500, 100000)->valeur)->toBe(0.5);
});

it('rend « non calculable » au lieu de zéro quand une donnée manque ou que le PIB est nul', function () {
    $sansMontant = calcul()->impactPib(null, 100000);
    $pibNul = calcul()->impactPib(500, 0);

    expect($sansMontant->statut)->toBe(Resultat::NON_CALCULABLE)
        ->and($sansMontant->valeur)->toBeNull()
        ->and($sansMontant->raison)->toBe('Montant de l\'impact non renseigné.')
        ->and($pibNul->statut)->toBe(Resultat::NON_CALCULABLE)
        ->and(calcul()->impactPib(500, null)->raison)->toBe('PIB de référence non renseigné.');
});

it('classe la probabilité selon les bornes provisoires 10 / 30 / 50 / 70 %', function (float $p, int $niveau) {
    expect(calcul()->niveau('probabilite', $p)->valeur)->toBe($niveau);
})->with([[0, 1], [9.99, 1], [10, 2], [29.9, 2], [30, 3], [50, 4], [69.99, 4], [70, 5], [100, 5]]);

it('classe l\'impact selon les bornes 0,1 / 0,5 / 1 / 3 % du PIB, 3 % inclus au niveau 4', function (float $i, int $niveau) {
    expect(calcul()->niveau('impact', $i)->valeur)->toBe($niveau);
})->with([[0.05, 1], [0.1, 2], [0.49, 2], [0.5, 3], [1, 4], [3, 4], [3.01, 5]]);

it('refuse une probabilité hors de 0 à 100 %', function () {
    expect(calcul()->niveau('probabilite', 120)->statut)->toBe(Resultat::NON_CALCULABLE);
});

it('calcule la perte attendue : 20 % × 500 → 100', function () {
    expect(calcul()->perteAttendue(20, Resultat::valeur(500, 'test'))->valeur)->toBe(100.0);
});

it('calcule la variation de criticité : de 20 à 10 → réduction de 50 %', function () {
    expect(calcul()->variation(Resultat::valeur(20, 't'), Resultat::valeur(10, 't'))->valeur)->toBe(50.0);
});

it('déduit les classes provisoires du score', function (int $score, string $classe) {
    expect(calcul()->classe(Resultat::valeur($score, 't'))->valeur)->toBe($classe);
})->with([[1, 'FAIBLE'], [4, 'FAIBLE'], [5, 'MODEREE'], [9, 'MODEREE'], [10, 'ELEVEE'], [14, 'ELEVEE'], [15, 'CRITIQUE'], [25, 'CRITIQUE']]);

it('retient le plus fort impact défavorable et calcule toute l\'évaluation', function () {
    $r = calcul()->evaluer(saisieCalcul(45, [
        ['montant' => 3000, 'pib' => 100000, 'sens' => 'FAVORABLE'],   // 3 % mais favorable : ignoré
        ['montant' => 500, 'pib' => 100000, 'sens' => 'DEFAVORABLE'],  // 0,5 % → niveau 3
        ['montant' => 1200, 'pib' => 100000, 'sens' => 'DEFAVORABLE'], // 1,2 % → niveau 4, retenu
    ], 20, 400));

    expect($r['brut']['impact_retenu'])->toBe(2)
        ->and($r['brut']['niveau_probabilite']->valeur)->toBe(3)
        ->and($r['brut']['niveau_impact']->valeur)->toBe(4)
        ->and($r['brut']['score']->valeur)->toBe(12)
        ->and($r['brut']['classe']->valeur)->toBe('ELEVEE')
        ->and($r['brut']['perte_potentielle']->valeur)->toBe(1200.0)
        ->and($r['brut']['perte_attendue']->valeur)->toBe(540.0)
        ->and($r['brut']['alerte_exceptionnelle'])->toBeFalse()
        ->and($r['residuel']['impact_pib']->valeur)->toBe(0.4)
        ->and($r['residuel']['score']->valeur)->toBe(4)    // P 20 % → 2, I 0,4 % → 2
        ->and($r['residuel']['classe']->valeur)->toBe('FAIBLE')
        ->and($r['residuel']['perte_attendue']->valeur)->toBe(80.0)
        ->and($r['residuel']['variation']->valeur)->toBe(66.67);
});

it('signale l\'alerte exceptionnelle pour une probabilité très faible et un impact extrême', function () {
    $r = calcul()->evaluer(saisieCalcul(5, [['montant' => 5000, 'pib' => 100000, 'sens' => 'DEFAVORABLE']]));

    expect($r['brut']['score']->valeur)->toBe(5)
        ->and($r['brut']['alerte_exceptionnelle'])->toBeTrue();
});

it('laisse la criticité non calculable sans impact défavorable, sans jamais mettre zéro', function () {
    $r = calcul()->evaluer(saisieCalcul(45, [['montant' => 800, 'pib' => 100000, 'sens' => 'FAVORABLE']]));

    expect($r['brut']['niveau_impact']->statut)->toBe(Resultat::NON_CALCULABLE)
        ->and($r['brut']['score']->valeur)->toBeNull()
        ->and($r['brut']['classe']->statut)->toBe(Resultat::NON_CALCULABLE)
        ->and($r['brut']['perte_attendue']->raison)->toBe('Aucun impact défavorable calculable.')
        ->and($r['residuel']['variation']->statut)->toBe(Resultat::NON_CALCULABLE);
});

it('laisse le résiduel non calculable tant qu\'il n\'est pas saisi', function () {
    $r = calcul()->evaluer(saisieCalcul(45, [['montant' => 800, 'pib' => 100000, 'sens' => 'DEFAVORABLE']]));

    expect($r['brut']['score']->valeur)->toBe(9)
        ->and($r['residuel']['score']->raison)->toBe('Niveau de probabilité non calculable.')
        ->and($r['residuel']['perte_attendue']->raison)->toBe('Montant résiduel non renseigné.');
});
