<?php

use App\Modules\Pigrb\Models\Alerte;
use App\Modules\Pigrb\Models\Evaluation;
use App\Modules\Pigrb\Models\FicheRisque;
use App\Modules\Pigrb\Models\MesureAttenuation;

/*
 * Jeu de démonstration FICTIF du module PIGRB, chargé par les services du module.
 */

it('charge les 20 risques de démonstration, une seule fois', function () {
    $this->artisan('pigrb:demonstration')->assertSuccessful();

    expect(FicheRisque::query()->count())->toBe(20)
        ->and(FicheRisque::query()->where('statut_circuit', 'VALIDE')->count())->toBe(15)
        ->and(FicheRisque::query()->where('statut_circuit', 'CLOTURE')->count())->toBe(1)
        ->and(Evaluation::query()->count())->toBe(19)
        ->and(Evaluation::query()->where('statut', 'VALIDEE')->count())->toBe(18)
        ->and(MesureAttenuation::query()->count())->toBe(5);

    // Classes calculées par l'API : critique, exceptionnelle, hausse et mesure en retard relevées.
    $codes = Alerte::query()->with('regle')->get()->map(fn (Alerte $a) => $a->regle->code)->unique()->sort()->values()->all();
    expect($codes)->toContain('CLASSE_CRITIQUE', 'CLASSE_ELEVEE', 'EXCEPTIONNELLE', 'HAUSSE_CRITICITE', 'MESURE_EN_RETARD')
        ->and(Evaluation::query()->where('statut', 'VALIDEE')->where('classe', 'CRITIQUE')->exists())->toBeTrue();

    $this->artisan('pigrb:demonstration')->expectsOutput('Le jeu de démonstration est déjà chargé.')->assertSuccessful();
    expect(FicheRisque::query()->count())->toBe(20);
});
