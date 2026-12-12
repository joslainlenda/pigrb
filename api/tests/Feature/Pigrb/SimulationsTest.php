<?php

use App\Modules\Noyau\Models\CompteUtilisateur;
use App\Modules\Noyau\Models\EvenementAudit;
use App\Modules\Noyau\Models\Notification;
use App\Modules\Pigrb\Models\ModeleSimulation;
use App\Modules\Pigrb\Models\Simulation;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/*
 * Transmissions, simulations et tests de résistance (PIGRB, étape 5f) : modèles et coefficients,
 * simulations, exécution en versions figées, circuit. Coefficients et valeurs FICTIFS.
 */

/** Modèle fictif : cuivre → recettes (élasticité 0,3), recettes → solde (direct 1). */
function modeleFictif(TestCase $test, array $remplacements = []): TestResponse
{
    $test->actingAs(compteAvecRole('PIGRB_ADMIN', 'DEAMB'));

    return $test->postJson('/api/v1/pigrb/modeles-simulation', array_replace([
        'code' => 'FICTIF_'.strtoupper(substr(uniqid(), -6)),
        'libelle' => 'Modèle fictif de test',
        'agregation' => 'ADDITIF',
        'coefficients' => [
            ['variable_source' => 'COURS_CUIVRE', 'variable_cible' => 'RECETTES_TOTALES', 'type' => 'ELASTICITE', 'valeur' => '0,3', 'justification' => 'Valeur fictive'],
            ['variable_source' => 'RECETTES_TOTALES', 'variable_cible' => 'SOLDE_BUDGETAIRE', 'type' => 'DIRECT', 'valeur' => 1],
        ],
    ], $remplacements));
}

/** Simulation fictive sur 2027-2028, hypothèses pour 2027 seulement. */
function saisieSimulation(string $modele, array $remplacements = []): array
{
    return array_replace([
        'intitule' => 'Baisse fictive du cours du cuivre',
        'type' => 'TEST_RESISTANCE',
        'modele_code' => $modele,
        'annee_debut' => 2027,
        'annee_fin' => 2028,
        'chocs' => [['variable' => 'COURS_CUIVRE', 'mode' => 'RELATIF', 'valeur' => -20, 'profil' => 'PONCTUEL', 'annee_debut' => 2027]],
        'hypotheses' => [
            ['variable' => 'COURS_CUIVRE', 'annee' => 2027, 'valeur' => 9000, 'justification' => 'Hypothèse fictive'],
            ['variable' => 'RECETTES_TOTALES', 'annee' => 2027, 'valeur' => 20000],
            ['variable' => 'SOLDE_BUDGETAIRE', 'annee' => 2027, 'valeur' => -1000],
            ['variable' => 'PIB_NOMINAL', 'annee' => 2027, 'valeur' => 200000],
        ],
    ], $remplacements);
}

function versionSimulation(string $uuid): string
{
    return '"'.Simulation::query()->where('uuid', $uuid)->value('version').'"';
}

function actionSimulation(TestCase $test, CompteUtilisateur $acteur, string $uuid, string $action, ?string $motif = null): TestResponse
{
    $test->actingAs($acteur);

    return $test->postJson("/api/v1/pigrb/simulations/{$uuid}/transitions", array_filter(['action' => $action, 'motif' => $motif]),
        ['If-Match' => versionSimulation($uuid)]);
}

it('publie le catalogue des simulations selon les permissions', function () {
    modeleFictif($this)->assertCreated();
    $this->actingAs(compteAvecRole('PIGRB_ANALYSTE', 'DEAMB'));
    $catalogue = $this->getJson('/api/v1/pigrb/simulations/catalogue')->assertOk();

    expect($catalogue->json('modeles'))->toHaveCount(1)
        ->and($catalogue->json('modeles.0.nombre_coefficients'))->toBe(2)
        ->and($catalogue->json('variables'))->toHaveCount(12)
        ->and(array_keys($catalogue->json('types_coefficient')))->toBe(['ELASTICITE', 'SENSIBILITE', 'MULTIPLICATEUR', 'DIRECT'])
        ->and($catalogue->json('peut_executer'))->toBeTrue()
        ->and($catalogue->json('peut_valider'))->toBeFalse()
        ->and($catalogue->json('peut_gerer_modeles'))->toBeFalse();
});

it('fait gérer les modèles par l\'administrateur, sans boucle ni doublon, sous If-Match', function () {
    $cree = modeleFictif($this, ['code' => 'fictif_a'])->assertCreated();
    expect($cree->json('code'))->toBe('FICTIF_A')
        ->and($cree->json('coefficients.0.valeur'))->toEqual(0.3)
        ->and($cree->json('coefficients.0.statut'))->toBe('PROVISOIRE')
        ->and($cree->headers->get('ETag'))->toBe('"1"');
    $uuid = $cree->json('uuid');

    modeleFictif($this, ['code' => 'FICTIF_A'])->assertUnprocessable()->assertJsonValidationErrors(['code'], 'erreurs');
    modeleFictif($this, ['coefficients' => [
        ['variable_source' => 'COURS_CUIVRE', 'variable_cible' => 'RECETTES_TOTALES', 'type' => 'ELASTICITE', 'valeur' => 0.3],
        ['variable_source' => 'RECETTES_TOTALES', 'variable_cible' => 'COURS_CUIVRE', 'type' => 'ELASTICITE', 'valeur' => 0.1],
    ]])->assertUnprocessable()->assertJsonValidationErrors(['coefficients'], 'erreurs');
    modeleFictif($this, ['coefficients' => [
        ['variable_source' => 'COURS_CUIVRE', 'variable_cible' => 'RECETTES_TOTALES', 'type' => 'MULTIPLICATEUR', 'valeur' => 2],
        ['variable_source' => 'PIB_NOMINAL', 'variable_cible' => 'PIB_NOMINAL', 'type' => 'DIRECT', 'valeur' => 1],
        ['variable_source' => 'COURS_CUIVRE', 'variable_cible' => 'RECETTES_TOTALES', 'type' => 'DIRECT', 'valeur' => 1],
    ]])->assertUnprocessable()->assertJsonValidationErrors(['coefficients.0.type', 'coefficients.1.variable_cible', 'coefficients.2.variable_cible'], 'erreurs');

    $this->patchJson("/api/v1/pigrb/modeles-simulation/{$uuid}", ['libelle' => 'Autre'])->assertStatus(428);
    $this->patchJson("/api/v1/pigrb/modeles-simulation/{$uuid}", ['coefficients' => [
        ['variable_source' => 'COURS_PETROLE', 'variable_cible' => 'DEPENSES_TOTALES', 'type' => 'SENSIBILITE', 'valeur' => 15, 'retard' => 1, 'statut' => 'VALIDE'],
    ]], ['If-Match' => '"1"'])->assertOk()->assertJsonPath('coefficients.0.variable_source', 'COURS_PETROLE')->assertJsonPath('version', 2);
    $this->patchJson("/api/v1/pigrb/modeles-simulation/{$uuid}", ['libelle' => 'Autre'], ['If-Match' => '"1"'])->assertStatus(412);
    expect(EvenementAudit::query()->where('action', 'like', 'pigrb.modele.%')->count())->toBe(2);

    $this->actingAs(compteAvecRole('PIGRB_ANALYSTE', 'DEAMB'));
    $this->postJson('/api/v1/pigrb/modeles-simulation', ['code' => 'X', 'libelle' => 'Interdit', 'agregation' => 'ADDITIF', 'coefficients' => []])->assertForbidden();
    $this->getJson("/api/v1/pigrb/modeles-simulation/{$uuid}")->assertOk()->assertJsonCount(1, 'coefficients');
});

it('exécute une simulation en version figée, avec transmission, ratios et valeurs non calculables', function () {
    $modele = modeleFictif($this)->assertCreated()->json('code');
    $analyste = compteAvecRole('PIGRB_ANALYSTE', 'DEAMB');
    $this->actingAs($analyste);
    $cree = $this->postJson('/api/v1/pigrb/simulations', saisieSimulation($modele))->assertCreated();
    expect($cree->json('reference'))->toBe('SIM-2026-0001')
        ->and($cree->json('statut'))->toBe('BROUILLON')
        ->and($cree->json('a_executer'))->toBeTrue()
        ->and($cree->json('resultats'))->toBeNull()
        ->and($cree->json('actions'))->toBe(['modifier', 'executer', 'supprimer']);
    $uuid = $cree->json('uuid');

    $this->postJson("/api/v1/pigrb/simulations/{$uuid}/executions")->assertStatus(428);
    $execution = $this->postJson("/api/v1/pigrb/simulations/{$uuid}/executions", [], ['If-Match' => versionSimulation($uuid)])->assertCreated();
    expect($execution->json('a_executer'))->toBeFalse()
        ->and($execution->json('nombre_versions'))->toBe(1)
        ->and($execution->json('actions'))->toContain('soumettre');

    $resultats = collect($execution->json('resultats.variables'))->keyBy('variable.code');
    $recettes2027 = $resultats['RECETTES_TOTALES']['annees'][0];
    expect($recettes2027['reference'])->toEqual(20000)
        ->and($recettes2027['simulee'])->toEqual(18800)
        ->and($recettes2027['ecart_pourcent'])->toEqual(-6)
        ->and($recettes2027['contributions'][0]['source'])->toBe('COURS_CUIVRE')
        ->and($resultats['SOLDE_BUDGETAIRE']['annees'][0]['simulee'])->toEqual(-2200)
        ->and($resultats['COURS_CUIVRE']['annees'][0]['simulee'])->toEqual(7200);

    // 2028 : ni hypothèse ni donnée validée, donc non calculable avec la raison, jamais zéro.
    $recettes2028 = $resultats['RECETTES_TOTALES']['annees'][1];
    expect($recettes2028['statut'])->toBe('NON_CALCULABLE')
        ->and($recettes2028['simulee'])->toBeNull()
        ->and($recettes2028['raison'])->not->toBeEmpty()
        ->and($execution->json('resultats.non_calculables'))->toBeGreaterThan(0);

    $ratio = collect($execution->json('resultats.indicateurs'))->firstWhere('code', 'recettes_pib');
    expect($ratio['annees'][0]['reference']['valeur'])->toEqual(10)
        ->and($ratio['annees'][0]['simulee']['valeur'])->toEqual(9.4)
        ->and($ratio['annees'][0]['ecart_points'])->toEqual(-0.6)
        ->and($ratio['annees'][1]['ecart_points'])->toBeNull();
    expect(collect($execution->json('resultats.parametres.references'))->where('origine', 'HYPOTHESE'))->toHaveCount(4)
        ->and($execution->json('resultats.parametres.coefficients'))->toHaveCount(2);

    // Une modification oblige à réexécuter ; la version 1 reste lisible telle quelle.
    $this->patchJson("/api/v1/pigrb/simulations/{$uuid}", ['chocs' => [
        ['variable' => 'COURS_CUIVRE', 'mode' => 'ABSOLU', 'valeur' => -900, 'profil' => 'PERMANENT', 'annee_debut' => 2027],
    ]], ['If-Match' => versionSimulation($uuid)])->assertOk()->assertJsonPath('a_executer', true);
    $this->postJson("/api/v1/pigrb/simulations/{$uuid}/executions", [], ['If-Match' => versionSimulation($uuid)])->assertCreated()
        ->assertJsonPath('resultats.numero', 2);
    $v1 = $this->getJson("/api/v1/pigrb/simulations/{$uuid}/versions/1")->assertOk();
    expect($v1->json('parametres.chocs.0.mode'))->toBe('RELATIF');
    $this->getJson("/api/v1/pigrb/simulations/{$uuid}/versions/9")->assertNotFound();
});

it('valide les chocs, hypothèses, années et risques d\'une simulation', function () {
    $modele = modeleFictif($this)->assertCreated()->json('code');
    $this->actingAs(compteAvecRole('PIGRB_ANALYSTE', 'DEAMB'));

    $this->postJson('/api/v1/pigrb/simulations', saisieSimulation($modele, ['annee_fin' => 2050]))
        ->assertUnprocessable()->assertJsonValidationErrors(['annee_fin'], 'erreurs');
    $this->postJson('/api/v1/pigrb/simulations', saisieSimulation('INCONNU'))
        ->assertUnprocessable()->assertJsonValidationErrors(['modele_code'], 'erreurs');
    $this->postJson('/api/v1/pigrb/simulations', saisieSimulation($modele, ['chocs' => [
        ['variable' => 'INCONNUE', 'mode' => 'RELATIF', 'valeur' => 0, 'profil' => 'PONCTUEL', 'annee_debut' => 2030],
        ['variable' => 'COURS_CUIVRE', 'mode' => 'ABSOLU', 'valeur' => 10, 'profil' => 'PROGRESSIF', 'annee_debut' => 2027],
    ]]))->assertUnprocessable()->assertJsonValidationErrors(['chocs.0.variable', 'chocs.0.valeur', 'chocs.0.annee_debut', 'chocs.1.annee_fin'], 'erreurs');
    $this->postJson('/api/v1/pigrb/simulations', saisieSimulation($modele, ['hypotheses' => [
        ['variable' => 'PIB_NOMINAL', 'annee' => 2027, 'valeur' => 1],
        ['variable' => 'PIB_NOMINAL', 'annee' => 2027, 'valeur' => 2],
    ]]))->assertUnprocessable()->assertJsonValidationErrors(['hypotheses.1.annee'], 'erreurs');
    $this->postJson('/api/v1/pigrb/simulations', saisieSimulation($modele, ['risques' => ['00000000-0000-4000-8000-000000000000']]))
        ->assertUnprocessable()->assertJsonValidationErrors(['risques'], 'erreurs');

    $fiche = ficheValidee($this);
    $this->actingAs(compteAvecRole('PIGRB_ANALYSTE', 'DEAMB'));
    $cree = $this->postJson('/api/v1/pigrb/simulations', saisieSimulation($modele, ['risques' => [$fiche->uuid]]))->assertCreated();
    expect($cree->json('risques.0.reference'))->toBe($fiche->reference);

    $this->actingAs(compteAvecRole('PIGRB_LECTEUR', 'DEAMB'));
    $this->postJson('/api/v1/pigrb/simulations', saisieSimulation($modele))->assertForbidden();
});

it('fait suivre le circuit : soumission par l\'auteur, décision par un autre, brouillon invisible', function () {
    $modele = modeleFictif($this)->assertCreated()->json('code');
    $auteur = compteAvecRole('PIGRB_ANALYSTE', 'DEAMB');
    $superviseur = compteAvecRole('PIGRB_SUPERVISEUR', 'DEAMB');
    $this->actingAs($auteur);
    $uuid = $this->postJson('/api/v1/pigrb/simulations', saisieSimulation($modele))->assertCreated()->json('uuid');

    $this->actingAs($superviseur);
    $this->getJson("/api/v1/pigrb/simulations/{$uuid}")->assertNotFound();
    expect($this->getJson('/api/v1/pigrb/simulations')->json('meta.total'))->toBe(0);

    actionSimulation($this, $auteur, $uuid, 'soumettre')->assertUnprocessable()->assertJsonValidationErrors(['simulation'], 'erreurs');
    $this->postJson("/api/v1/pigrb/simulations/{$uuid}/executions", [], ['If-Match' => versionSimulation($uuid)])->assertCreated();
    actionSimulation($this, $auteur, $uuid, 'soumettre')->assertOk()->assertJsonPath('statut', 'SOUMISE');
    expect(Notification::query()->where('compte_id', $superviseur->id)->where('type', 'tache.valider')->count())->toBe(1);
    $this->patchJson("/api/v1/pigrb/simulations/{$uuid}", ['intitule' => 'Trop tard pour modifier'], ['If-Match' => versionSimulation($uuid)])->assertConflict();

    actionSimulation($this, $superviseur, $uuid, 'rejeter')->assertUnprocessable()->assertJsonValidationErrors(['motif'], 'erreurs');
    actionSimulation($this, $superviseur, $uuid, 'rejeter', 'Hypothèses fictives à revoir')->assertOk()->assertJsonPath('statut', 'REJETEE');
    expect(Notification::query()->where('compte_id', $auteur->id)->where('type', 'tache.corriger')->value('contenu'))->toBe('Motif : Hypothèses fictives à revoir');
    actionSimulation($this, $auteur, $uuid, 'reprendre')->assertOk()->assertJsonPath('statut', 'BROUILLON');
    actionSimulation($this, $auteur, $uuid, 'soumettre')->assertOk();

    // Séparation des fonctions : un analyste qui serait aussi superviseur ne valide pas sa simulation.
    attribuer($auteur, 'PIGRB_SUPERVISEUR');
    actionSimulation($this, $auteur, $uuid, 'valider')->assertForbidden();

    $valide = actionSimulation($this, $superviseur, $uuid, 'valider')->assertOk();
    expect($valide->json('statut'))->toBe('VALIDEE')
        ->and($valide->json('version_validee'))->toBe(1)
        ->and($valide->json('resultats.numero'))->toBe(1)
        ->and($valide->json('actions'))->toBe([])
        ->and(collect($valide->json('historique'))->pluck('action')->all())->toContain('executer', 'soumettre', 'rejeter', 'reprendre', 'valider');

    $this->getJson('/api/v1/pigrb/simulations?statut=VALIDEE')->assertOk()->assertJsonPath('meta.total', 1);
    $this->actingAs($auteur);
    $this->deleteJson("/api/v1/pigrb/simulations/{$uuid}")->assertConflict();
    expect(EvenementAudit::query()->where('action', 'pigrb.simulation.valider')->count())->toBe(1);
});

it('supprime un brouillon de son auteur seulement', function () {
    $modele = modeleFictif($this)->assertCreated()->json('code');
    $auteur = compteAvecRole('PIGRB_ANALYSTE', 'DEAMB');
    $this->actingAs($auteur);
    $uuid = $this->postJson('/api/v1/pigrb/simulations', saisieSimulation($modele))->assertCreated()->json('uuid');

    $this->actingAs(compteAvecRole('PIGRB_ANALYSTE', 'DEAMB'));
    $this->deleteJson("/api/v1/pigrb/simulations/{$uuid}")->assertNotFound();
    $this->actingAs($auteur);
    $this->deleteJson("/api/v1/pigrb/simulations/{$uuid}")->assertNoContent();
    expect(Simulation::query()->count())->toBe(0)
        ->and(ModeleSimulation::query()->count())->toBe(1);
});
