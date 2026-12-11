<?php

use App\Modules\Pigrb\Mesures\CalculMesure;
use App\Modules\Pigrb\Models\MesureAttenuation;
use Carbon\CarbonImmutable;
use Tests\TestCase;

uses(TestCase::class);

/*
 * Calculs des mesures d'atténuation (PIGRB, étape 5c). Exemple de la référence : criticité de 20
 * à 10 → réduction de 50 % (déjà couvert par CalculRisque::variation).
 */

it('calcule le taux d\'exécution, ou dit pourquoi il ne le peut pas', function () {
    expect(CalculMesure::tauxExecution(120, 250)->valeur)->toBe(48.0)
        ->and(CalculMesure::tauxExecution(300, 250)->valeur)->toBe(120.0)
        ->and(CalculMesure::tauxExecution(null, 250)->raison)->toBe('Coût exécuté non renseigné.')
        ->and(CalculMesure::tauxExecution(10, null)->raison)->toBe('Coût estimé non renseigné.')
        ->and(CalculMesure::tauxExecution(10, 0)->calcule())->toBeFalse()
        ->and(CalculMesure::tauxExecution(null, 250)->valeur)->toBeNull();
});

it('calcule la réduction de la perte attendue, en montant et en pourcentage', function () {
    expect(CalculMesure::reductionPerte(675, 125)->valeur)->toBe(550.0)
        ->and(CalculMesure::reductionPerteRelative(675, 125)->valeur)->toBe(81.48)
        ->and(CalculMesure::reductionPerte(675, null)->raison)->toBe('Perte attendue résiduelle non calculable.')
        ->and(CalculMesure::reductionPerteRelative(0, 0)->calcule())->toBeFalse();
});

it('signale une mesure en retard seulement si elle n\'est ni réalisée ni abandonnée', function () {
    $mesure = new MesureAttenuation(['statut' => 'EN_COURS']);
    $mesure->date_fin_prevue = CarbonImmutable::parse('2026-06-30');

    expect(CalculMesure::enRetard($mesure, '2026-07-01'))->toBeTrue()
        ->and(CalculMesure::enRetard($mesure, '2026-06-30'))->toBeFalse();
    $mesure->statut = 'REALISEE';
    expect(CalculMesure::enRetard($mesure, '2026-07-01'))->toBeFalse();
    $mesure->date_fin_prevue = null;
    $mesure->statut = 'EN_COURS';
    expect(CalculMesure::enRetard($mesure, '2030-01-01'))->toBeFalse();
});

it('fait la moyenne des seules valeurs renseignées', function () {
    expect(CalculMesure::moyenne([40.0, 60.0, 35.0], 'f', 'vide')->valeur)->toBe(45.0)
        ->and(CalculMesure::moyenne([], 'f', 'Aucun avancement renseigné.')->raison)->toBe('Aucun avancement renseigné.');
});
