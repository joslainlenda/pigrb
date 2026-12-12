<?php

use App\Modules\Pigrb\Simulations\MoteurSimulation;
use Tests\TestCase;

uses(TestCase::class);

/*
 * Moteur paramétrique des simulations (PIGRB, étape 5f). Valeurs fictives choisies pour des
 * calculs vérifiables à la main.
 */

/** @return array{variable: string, mode: string, valeur: float, profil: string, debut: int, fin: int|null} */
function simChoc(string $variable, string $mode, float $valeur, string $profil = 'PERMANENT', int $debut = 2026, ?int $fin = null): array
{
    return ['variable' => $variable, 'mode' => $mode, 'valeur' => $valeur, 'profil' => $profil, 'debut' => $debut, 'fin' => $fin];
}

/** @return array{source: string, cible: string, type: string, valeur: float, retard: int} */
function simCoef(string $source, string $cible, string $type, float $valeur, int $retard = 0): array
{
    return ['source' => $source, 'cible' => $cible, 'type' => $type, 'valeur' => $valeur, 'retard' => $retard];
}

it('applique les profils de choc de la référence (10.3)', function () {
    expect(MoteurSimulation::facteur('PONCTUEL', 2026, null, 2026))->toBe(1.0)
        ->and(MoteurSimulation::facteur('PONCTUEL', 2026, null, 2027))->toBe(0.0)
        ->and(MoteurSimulation::facteur('PERMANENT', 2026, 2027, 2027))->toBe(1.0)
        ->and(MoteurSimulation::facteur('PERMANENT', 2026, 2027, 2028))->toBe(0.0)
        ->and(MoteurSimulation::facteur('PERMANENT', 2026, null, 2030))->toBe(1.0)
        // Progressif : variation × (t − début) / (fin − début), maintenu au-delà de la fin.
        ->and(MoteurSimulation::facteur('PROGRESSIF', 2026, 2030, 2027))->toBe(0.25)
        ->and(MoteurSimulation::facteur('PROGRESSIF', 2026, 2030, 2030))->toBe(1.0)
        ->and(MoteurSimulation::facteur('PROGRESSIF', 2026, 2030, 2031))->toBe(1.0)
        ->and(MoteurSimulation::facteur('PROGRESSIF', 2026, 2030, 2025))->toBe(0.0);
});

it('calcule la valeur après choc absolu et relatif', function () {
    $moteur = new MoteurSimulation;
    $r = $moteur->executer([2026], ['A' => [2026 => 200.0], 'B' => [2026 => 50.0]], [],
        [simChoc('A', 'ABSOLU', -30), simChoc('B', 'RELATIF', 10)], [], 'ADDITIF');

    expect($r['A'][2026]->simulee)->toBe(170.0)
        ->and($r['A'][2026]->ecart())->toBe(-30.0)
        ->and($r['A'][2026]->ecartPourcent())->toBe(-15.0)
        ->and($r['B'][2026]->simulee)->toEqualWithDelta(55.0, 1e-9);
});

it('transmet les chocs selon le type de coefficient', function () {
    $moteur = new MoteurSimulation;
    $refs = ['S' => [2026 => 100.0], 'E' => [2026 => 400.0], 'N' => [2026 => 80.0], 'M' => [2026 => 1000.0]];
    // S baisse de 20 % (ΔS = −20, S0 = 100).
    $r = $moteur->executer([2026], $refs, [], [simChoc('S', 'RELATIF', -20)], [
        simCoef('S', 'E', 'ELASTICITE', 0.5),     // ΔE = 400 × 0,5 × (−20 / 100) = −40
        simCoef('S', 'N', 'SENSIBILITE', 1.5),    // ΔN = 1,5 × (−20 %) = −30
        simCoef('S', 'M', 'MULTIPLICATEUR', 2.0), // ΔM = 2 × (−20) = −40
    ], 'ADDITIF');

    expect($r['E'][2026]->simulee)->toEqualWithDelta(360.0, 1e-9)
        ->and($r['N'][2026]->simulee)->toEqualWithDelta(50.0, 1e-9)
        ->and($r['M'][2026]->simulee)->toEqualWithDelta(960.0, 1e-9)
        ->and($r['E'][2026]->contributions[0])->toMatchArray(['source' => 'S', 'type' => 'ELASTICITE', 'retard' => 0]);
});

it('propage en chaîne et respecte le retard', function () {
    $moteur = new MoteurSimulation;
    $refs = ['A' => [2026 => 100.0, 2027 => 100.0], 'B' => [2026 => 10.0, 2027 => 10.0], 'C' => [2026 => 5.0, 2027 => 5.0]];
    $r = $moteur->executer([2026, 2027], $refs, [], [simChoc('A', 'ABSOLU', 10)], [
        simCoef('A', 'B', 'DIRECT', 0.5, 1), // effet un an plus tard
        simCoef('B', 'C', 'DIRECT', 2.0),
    ], 'ADDITIF');

    expect(array_keys($r))->toBe(['A', 'B', 'C'])
        ->and($r['B'][2026]->ecart())->toBe(0.0)  // avant la simulation, pas d'écart à transmettre
        ->and($r['B'][2027]->simulee)->toBe(15.0) // 10 + 0,5 × 10
        ->and($r['C'][2027]->simulee)->toBe(15.0); // 5 + 2 × 5
});

it('additionne ou multiplie les effets selon le modèle (10.5)', function () {
    $moteur = new MoteurSimulation;
    $refs = ['X' => [2026 => 100.0], 'Y' => [2026 => 100.0], 'C' => [2026 => 200.0]];
    $chocs = [simChoc('X', 'RELATIF', 10), simChoc('Y', 'RELATIF', 10)];
    $coefs = [simCoef('X', 'C', 'ELASTICITE', 1.0), simCoef('Y', 'C', 'ELASTICITE', 1.0)];

    $additif = $moteur->executer([2026], $refs, [], $chocs, $coefs, 'ADDITIF');
    $multiplicatif = $moteur->executer([2026], $refs, [], $chocs, $coefs, 'MULTIPLICATIF');

    expect($additif['C'][2026]->simulee)->toEqualWithDelta(240.0, 1e-9)        // 200 + 20 + 20
        ->and($multiplicatif['C'][2026]->simulee)->toEqualWithDelta(242.0, 1e-9); // 200 × 1,1 × 1,1
});

it('ne remplace jamais une valeur manquante par zéro', function () {
    $moteur = new MoteurSimulation;
    $r = $moteur->executer([2026, 2027], ['A' => [2026 => 100.0, 2027 => null], 'B' => [2026 => 10.0, 2027 => 10.0]],
        ['A' => [2027 => 'A 2027 : aucune donnée validée.']],
        [simChoc('A', 'RELATIF', 5)], [simCoef('A', 'B', 'ELASTICITE', 1.0)], 'ADDITIF');

    expect($r['A'][2027]->calculable())->toBeFalse()
        ->and($r['A'][2027]->raison)->toBe('A 2027 : aucune donnée validée.')
        ->and($r['A'][2027]->simulee)->toBeNull()
        ->and($r['B'][2027]->calculable())->toBeFalse()
        ->and($r['B'][2027]->raison)->toContain('A 2027 non calculable')
        ->and($r['B'][2026]->calculable())->toBeTrue();
});

it('refuse une variation relative sur une référence nulle', function () {
    $moteur = new MoteurSimulation;
    $r = $moteur->executer([2026], ['A' => [2026 => 0.0], 'B' => [2026 => 10.0]], [],
        [simChoc('A', 'ABSOLU', 5)], [simCoef('A', 'B', 'ELASTICITE', 1.0)], 'ADDITIF');

    expect($r['A'][2026]->simulee)->toBe(5.0)
        ->and($r['A'][2026]->ecartPourcent())->toBeNull()
        ->and($r['B'][2026]->calculable())->toBeFalse()
        ->and($r['B'][2026]->raison)->toContain('référence nulle');
});

it('refuse un modèle dont les coefficients forment une boucle', function () {
    MoteurSimulation::ordre([simCoef('A', 'B', 'DIRECT', 1), simCoef('B', 'C', 'DIRECT', 1), simCoef('C', 'A', 'DIRECT', 1)]);
})->throws(DomainException::class, 'boucle');

it('ne retient que les variables atteintes par un choc', function () {
    $moteur = new MoteurSimulation;
    expect($moteur->touchees([simChoc('B', 'ABSOLU', 1)], [simCoef('A', 'B', 'DIRECT', 1), simCoef('B', 'C', 'DIRECT', 1), simCoef('D', 'E', 'DIRECT', 1)]))
        ->toBe(['B', 'C']);
});
