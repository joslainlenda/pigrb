<?php

use App\Modules\Pigrb\Models\Alerte;
use App\Modules\Pigrb\Models\Drb;
use App\Modules\Pigrb\Models\Evaluation;
use App\Modules\Pigrb\Models\FicheRisque;
use App\Modules\Pigrb\Models\JeuDonnees;
use App\Modules\Pigrb\Models\MesureAttenuation;
use App\Modules\Pigrb\Models\ModeleSimulation;
use App\Modules\Pigrb\Models\PassifEventuel;
use App\Modules\Pigrb\Models\Simulation;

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

    // Données économiques : deux jeux validés, un soumis ; la dette 2025 arbitrée, le PIB 2025 à arbitrer.
    expect(JeuDonnees::query()->where('statut', 'VALIDE')->count())->toBe(2)
        ->and(JeuDonnees::query()->where('statut', 'SOUMIS')->count())->toBe(1);
    $this->actingAs(compteAvecRole('PIGRB_LECTEUR', 'DEAMB'));
    $tableau = $this->getJson('/api/v1/pigrb/donnees?debut=2025&fin=2025')->assertOk();
    $cellule = fn (string $code) => collect($tableau->json('lignes'))->firstWhere('variable.code', $code)['cellules'][0];
    expect($cellule('PIB_NOMINAL')['statut'])->toBe('A_ARBITRER')
        ->and($cellule('DETTE_PUBLIQUE'))->toMatchArray(['statut' => 'ARBITREE', 'valeur' => 38500])
        ->and($cellule('PIB_REEL')['statut'])->toBe('UNIQUE');
    $indicateurs = $this->getJson('/api/v1/pigrb/indicateurs?debut=2025&fin=2025')->json('annees.0.valeurs');
    expect($indicateurs['croissance_reelle']['valeur'])->toEqual(5.69)
        ->and($indicateurs['dette_pib']['statut'])->toBe('NON_CALCULABLE');

    // Simulations : modèle fictif, un test de résistance validé, un scénario en brouillon exécuté.
    expect(ModeleSimulation::query()->where('code', 'DEMONSTRATION')->withCount('coefficients')->first()?->coefficients_count)->toBe(8)
        ->and(Simulation::query()->where('statut', 'VALIDEE')->count())->toBe(1)
        ->and(Simulation::query()->where('statut', 'BROUILLON')->where('a_executer', false)->count())->toBe(1);
    $cuivre = Simulation::query()->where('statut', 'VALIDEE')->firstOrFail();
    $detail = $this->getJson("/api/v1/pigrb/simulations/{$cuivre->uuid}")->assertOk();
    $recettes = collect($detail->json('resultats.variables'))->firstWhere('variable.code', 'RECETTES_TOTALES')['annees'][0];
    expect($recettes['simulee'])->toEqual(26402.5)
        ->and($detail->json('resultats.non_calculables'))->toBe(0)
        ->and($detail->json('risques.0.intitule'))->toBe('Baisse des cours du cuivre et du cobalt');

    // Passifs éventuels : cinq, dont un appelé en partie, un éteint et un contentieux sans probabilité.
    expect(PassifEventuel::query()->count())->toBe(5)
        ->and(PassifEventuel::query()->where('statut', 'APPELE')->count())->toBe(1)
        ->and(PassifEventuel::query()->where('statut', 'ETEINT')->count())->toBe(1);
    $synthese = $this->getJson('/api/v1/pigrb/passifs/synthese')->assertOk();
    expect($synthese->json('total.nombre'))->toBe(4)
        ->and($synthese->json('total.non_calculables'))->toBe(1)
        ->and($synthese->json('total.exposition'))->toEqual(563.5);
    $garantie = PassifEventuel::query()->where('statut', 'APPELE')->firstOrFail();
    $passif = $this->getJson("/api/v1/pigrb/passifs/{$garantie->uuid}")->assertOk();
    expect($passif->json('exposition.valeur'))->toEqual(317.5)
        ->and($passif->json('exposition_pib.statut'))->toBe('CALCULE')
        ->and($passif->json('fiche'))->not->toBeNull();

    // DRB : validée, non diffusée ; un risque ajouté à la main avec son motif.
    $drb = Drb::query()->firstOrFail();
    expect($drb->statut)->toBe('VALIDEE')
        ->and($drb->diffusee_le)->toBeNull()
        ->and($drb->reference)->toBe('DRB-2027-01');
    $contenu = $this->getJson("/api/v1/pigrb/drb/{$drb->uuid}")->assertOk()->json('contenu');
    expect($contenu['indicateurs']['ajoutes'])->toBe(1)
        ->and($contenu['indicateurs']['risques_retenus'])->toBeGreaterThan(3)
        ->and(collect($contenu['risques'])->firstWhere('origine', 'AJOUT')['intitule'])->toBe('Difficultés de refinancement des titres publics');

    $this->artisan('pigrb:demonstration')->expectsOutput('Le jeu de démonstration est déjà chargé.')->assertSuccessful();
    expect(FicheRisque::query()->count())->toBe(20);
});

it('ajoute les seules simulations à un jeu de démonstration chargé avant l\'étape 5f', function () {
    $this->artisan('pigrb:demonstration')->assertSuccessful();
    Simulation::query()->delete();
    ModeleSimulation::query()->delete();

    $this->artisan('pigrb:demonstration')->expectsOutput('Modèle et simulations de démonstration ajoutés : 2 simulations.')->assertSuccessful();
    expect(Simulation::query()->count())->toBe(2)
        ->and(FicheRisque::query()->count())->toBe(20);
});

it('ajoute les seuls passifs éventuels à un jeu de démonstration chargé avant l\'étape 5g', function () {
    $this->artisan('pigrb:demonstration')->assertSuccessful();
    PassifEventuel::query()->each(fn (PassifEventuel $p) => $p->historique()->delete());
    PassifEventuel::query()->delete();

    $this->artisan('pigrb:demonstration')->expectsOutput('Passifs éventuels de démonstration ajoutés : 5 passifs.')->assertSuccessful();
    expect(PassifEventuel::query()->count())->toBe(5);
});

it('ajoute la seule DRB à un jeu de démonstration chargé avant l\'étape 5h', function () {
    $this->artisan('pigrb:demonstration')->assertSuccessful();
    Drb::query()->delete();

    $this->artisan('pigrb:demonstration')->expectsOutput('DRB de démonstration ajoutée : DRB-2027-01.')->assertSuccessful();
    expect(Drb::query()->where('statut', 'VALIDEE')->count())->toBe(1);
});
