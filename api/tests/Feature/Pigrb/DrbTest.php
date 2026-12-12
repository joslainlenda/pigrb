<?php

use App\Modules\Noyau\Models\CompteUtilisateur;
use App\Modules\Noyau\Models\EvenementAudit;
use App\Modules\Noyau\Models\Notification;
use App\Modules\Pigrb\Models\Drb;
use App\Modules\Pigrb\Models\Evaluation;
use App\Modules\Pigrb\Models\FicheRisque;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/*
 * Tableau de bord et déclaration sur les risques budgétaires (PIGRB, étape 5h) : critères de
 * sélection, sélection corrigée à la main, production figée, validation et diffusion humaines.
 * Risques et montants FICTIFS.
 */

/** Deux risques validés : l'un fort (proposé par la classe), l'autre faible (non proposé). */
function risquesDrb(TestCase $test): array
{
    $analyste = compteAvecRole('PIGRB_ANALYSTE', 'DEAMB');
    $fort = ficheValidee($test);
    evaluationValidee($test, $analyste, $fort, ['probabilite' => 85, 'impacts' => [
        ['nature' => 'RECETTES', 'montant' => 5000, 'pib' => 100000, 'periode_pib' => '2026', 'sens' => 'DEFAVORABLE'],
    ]]);
    $faible = ficheValidee($test);
    evaluationValidee($test, $analyste, $faible, ['probabilite' => 5, 'impacts' => [
        ['nature' => 'RECETTES', 'montant' => 10, 'pib' => 100000, 'periode_pib' => '2026', 'sens' => 'DEFAVORABLE'],
    ]]);

    return [$fort, $faible];
}

function versionDrb(string $uuid): string
{
    return '"'.Drb::query()->where('uuid', $uuid)->value('version').'"';
}

function actionDrb(TestCase $test, CompteUtilisateur $acteur, string $uuid, string $chemin, array $corps = []): TestResponse
{
    $test->actingAs($acteur);

    return $test->postJson("/api/v1/pigrb/drb/{$uuid}/{$chemin}", $corps, ['If-Match' => versionDrb($uuid)]);
}

it('publie les critères provisoires et ne les règle qu\'avec la permission de méthode', function () {
    $this->actingAs(compteAvecRole('PIGRB_ANALYSTE', 'DEAMB'));
    $criteres = $this->getJson('/api/v1/pigrb/drb/criteres')->assertOk();
    expect(array_column($criteres->json('criteres'), 'code'))->toBe(['CLASSE_ELEVEE', 'EXCEPTIONNEL', 'PASSIF_LIE', 'PERTE_ATTENDUE', 'TENDANCE_HAUSSE'])
        ->and($criteres->json('criteres.3.actif'))->toBeFalse()
        ->and($criteres->json('criteres.3.seuil'))->toBeNull()
        ->and($criteres->json('peut_preparer'))->toBeTrue()
        ->and($criteres->json('peut_regler'))->toBeFalse();
    $this->patchJson('/api/v1/pigrb/drb/criteres/PERTE_ATTENDUE', ['actif' => true], ['If-Match' => '"1"'])->assertForbidden();

    $this->actingAs(compteAvecRole('PIGRB_ADMIN', 'DEAMB'));
    $this->patchJson('/api/v1/pigrb/drb/criteres/PERTE_ATTENDUE', ['actif' => true], ['If-Match' => '"1"'])
        ->assertUnprocessable()->assertJsonValidationErrors(['seuil'], 'erreurs');
    $this->patchJson('/api/v1/pigrb/drb/criteres/PERTE_ATTENDUE', ['classe_code' => 'ELEVEE'], ['If-Match' => '"1"'])
        ->assertUnprocessable()->assertJsonValidationErrors(['classe_code'], 'erreurs');
    $regle = $this->patchJson('/api/v1/pigrb/drb/criteres/PERTE_ATTENDUE', ['actif' => true, 'seuil' => '1 000,5'], ['If-Match' => '"1"'])->assertOk();
    expect($regle->json('seuil'))->toEqual(1000.5)->and($regle->json('actif'))->toBeTrue()
        ->and(EvenementAudit::query()->where('action', 'pigrb.drb.critere')->exists())->toBeTrue();
});

it('propose les risques selon les critères et corrige la sélection avec un motif', function () {
    [$fort, $faible] = risquesDrb($this);
    expect(Evaluation::query()->where('fiche_id', $fort->id)->value('classe'))->toBeIn(['ELEVEE', 'CRITIQUE'])
        ->and(Evaluation::query()->where('fiche_id', $faible->id)->value('classe'))->toBe('FAIBLE');

    $analyste = compteAvecRole('PIGRB_ANALYSTE', 'DEAMB');
    $this->actingAs($analyste);
    $cree = $this->postJson('/api/v1/pigrb/drb', ['exercice' => 2027, 'intitule' => 'Déclaration fictive 2027'])->assertCreated();
    $uuid = $cree->json('uuid');
    $ligne = fn (TestResponse $r, FicheRisque $f) => collect($r->json('selection'))->firstWhere('fiche.uuid', $f->uuid);
    expect($cree->json('reference'))->toBe('DRB-2027-01')
        ->and($cree->json('statut'))->toBe('BROUILLON')
        ->and($ligne($cree, $fort))->toMatchArray(['propose' => true, 'retenu' => true, 'criteres' => ['CLASSE_ELEVEE']])
        ->and($ligne($cree, $faible))->toMatchArray(['propose' => false, 'retenu' => false])
        ->and($cree->json('actions'))->toBe(['modifier', 'produire', 'supprimer']);

    actionDrb($this, $analyste, $uuid, 'selection', ['fiche' => $faible->uuid, 'retenu' => true])
        ->assertUnprocessable()->assertJsonValidationErrors(['motif'], 'erreurs');
    $ajout = actionDrb($this, $analyste, $uuid, 'selection', ['fiche' => $faible->uuid, 'retenu' => true, 'motif' => 'Risque suivi par le cabinet (fictif)'])->assertOk();
    expect($ligne($ajout, $faible))->toMatchArray(['retenu' => true, 'motif' => 'Risque suivi par le cabinet (fictif)']);
    $ecart = actionDrb($this, $analyste, $uuid, 'selection', ['fiche' => $fort->uuid, 'retenu' => false, 'motif' => 'Déjà couvert ailleurs (fictif)'])->assertOk();
    expect($ligne($ecart, $fort))->toMatchArray(['propose' => true, 'retenu' => false]);
    // Revenir à la proposition efface la décision et son motif.
    $retour = actionDrb($this, $analyste, $uuid, 'selection', ['fiche' => $fort->uuid, 'retenu' => true])->assertOk();
    expect($ligne($retour, $fort))->toMatchArray(['retenu' => true, 'motif' => null]);
});

it('produit un document figé, puis fait valider et diffuser la DRB par une autre personne', function () {
    [$fort, $faible] = risquesDrb($this);
    $analyste = compteAvecRole('PIGRB_ANALYSTE', 'DEAMB');
    $superviseur = compteAvecRole('PIGRB_SUPERVISEUR', 'DEAMB');
    $this->actingAs($analyste);
    $uuid = $this->postJson('/api/v1/pigrb/drb', ['exercice' => 2027, 'intitule' => 'Déclaration fictive 2027', 'synthese' => 'Synthèse fictive.'])
        ->assertCreated()->json('uuid');

    actionDrb($this, $analyste, $uuid, 'transitions', ['action' => 'soumettre'])
        ->assertUnprocessable()->assertJsonValidationErrors(['drb'], 'erreurs');
    $produite = actionDrb($this, $analyste, $uuid, 'productions')->assertOk();
    expect($produite->json('numero_production'))->toBe(1)
        ->and($produite->json('a_produire'))->toBeFalse()
        ->and($produite->json('contenu.risques'))->toHaveCount(1)
        ->and($produite->json('contenu.risques.0.reference'))->toBe($fort->reference)
        ->and($produite->json('contenu.risques.0.origine'))->toBe('CRITERE')
        ->and($produite->json('contenu.risques.0.evaluation.classe'))->toBeIn(['ELEVEE', 'CRITIQUE'])
        ->and($produite->json('contenu.indicateurs.risques_retenus'))->toBe(1)
        ->and($produite->json('contenu.synthese'))->toBe('Synthèse fictive.')
        ->and($produite->json('contenu.passifs.total.nombre'))->toBe(0)
        ->and($produite->json('actions'))->toContain('soumettre');

    // Toute modification oblige à produire de nouveau avant de soumettre.
    $this->patchJson("/api/v1/pigrb/drb/{$uuid}", ['synthese' => 'Synthèse fictive revue.'], ['If-Match' => versionDrb($uuid)])->assertOk()
        ->assertJsonPath('a_produire', true);
    actionDrb($this, $analyste, $uuid, 'transitions', ['action' => 'soumettre'])->assertUnprocessable();
    actionDrb($this, $analyste, $uuid, 'productions')->assertOk()->assertJsonPath('contenu.synthese', 'Synthèse fictive revue.');
    actionDrb($this, $analyste, $uuid, 'transitions', ['action' => 'soumettre'])->assertOk()->assertJsonPath('statut', 'SOUMISE');
    $reference = Drb::query()->where('uuid', $uuid)->value('reference');
    expect(Notification::query()->where('compte_id', $superviseur->id)->pluck('titre')->all())->toBe(["DRB {$reference} à valider"])
        ->and(Notification::query()->where('compte_id', $analyste->id)->exists())->toBeFalse();

    // L'analyste qui a produit ne valide pas ; la diffusion n'est jamais automatique.
    $doubleRole = compteAvecRole('PIGRB_ANALYSTE', 'DEAMB');
    $this->actingAs($superviseur);
    actionDrb($this, $superviseur, $uuid, 'transitions', ['action' => 'rejeter'])
        ->assertUnprocessable()->assertJsonValidationErrors(['motif'], 'erreurs');
    $validee = actionDrb($this, $superviseur, $uuid, 'transitions', ['action' => 'valider'])->assertOk();
    expect($validee->json('statut'))->toBe('VALIDEE')
        ->and($validee->json('diffusee_le'))->toBeNull()
        ->and($validee->json('actions'))->toBe(['diffuser']);
    actionDrb($this, $doubleRole, $uuid, 'transitions', ['action' => 'diffuser', 'motif' => 'Transmise'])->assertForbidden();
    actionDrb($this, $superviseur, $uuid, 'transitions', ['action' => 'diffuser'])
        ->assertUnprocessable()->assertJsonValidationErrors(['motif'], 'erreurs');
    $diffusee = actionDrb($this, $superviseur, $uuid, 'transitions', ['action' => 'diffuser', 'motif' => 'Transmise au cabinet du ministre (fictif).'])->assertOk();
    expect($diffusee->json('statut'))->toBe('DIFFUSEE')
        ->and($diffusee->json('diffuseur'))->not->toBeNull()
        ->and($diffusee->json('selection.0.classe'))->toBeIn(['ELEVEE', 'CRITIQUE'])
        ->and($diffusee->json('historique.0.action'))->toBe('diffuser')
        ->and(EvenementAudit::query()->where('action', 'pigrb.drb.diffuser')->exists())->toBeTrue()
        ->and(Notification::query()->where('compte_id', $analyste->id)->pluck('titre')->all())->toBe(["DRB {$reference} validée", "DRB {$reference} diffusée"]);
});

it('interdit la validation par qui a produit ou soumis la DRB', function () {
    risquesDrb($this);
    // Un compte qui cumule les deux rôles ne valide pas ce qu'il a préparé.
    $cumul = compteAvecRole('PIGRB_ANALYSTE', 'DEAMB');
    attribuer($cumul, 'PIGRB_SUPERVISEUR');
    $this->actingAs($cumul);
    $uuid = $this->postJson('/api/v1/pigrb/drb', ['exercice' => 2028, 'intitule' => 'Déclaration fictive 2028'])->assertCreated()->json('uuid');
    actionDrb($this, $cumul, $uuid, 'productions')->assertOk();
    actionDrb($this, $cumul, $uuid, 'transitions', ['action' => 'soumettre'])->assertOk()->assertJsonPath('actions', []);
    actionDrb($this, $cumul, $uuid, 'transitions', ['action' => 'valider'])->assertForbidden();

    $this->actingAs(compteAvecRole('PIGRB_LECTEUR', 'DEAMB'));
    $this->getJson('/api/v1/pigrb/drb')->assertOk()->assertJsonPath('meta.total', 1)->assertJsonPath('peut_preparer', false);
    $this->postJson('/api/v1/pigrb/drb', ['exercice' => 2028, 'intitule' => 'Interdit'])->assertForbidden();
});

it('refuse de produire une DRB sans risque retenu et supprime un brouillon de son auteur', function () {
    $analyste = compteAvecRole('PIGRB_ANALYSTE', 'DEAMB');
    $this->actingAs($analyste);
    $uuid = $this->postJson('/api/v1/pigrb/drb', ['exercice' => 2027, 'intitule' => 'Déclaration vide fictive'])->assertCreated()->json('uuid');
    actionDrb($this, $analyste, $uuid, 'productions')->assertUnprocessable()->assertJsonValidationErrors(['risques'], 'erreurs');

    $this->actingAs(compteAvecRole('PIGRB_ANALYSTE', 'DEAMB'));
    $this->deleteJson("/api/v1/pigrb/drb/{$uuid}")->assertStatus(409);
    $this->actingAs($analyste);
    $this->deleteJson("/api/v1/pigrb/drb/{$uuid}")->assertNoContent();
    expect(Drb::query()->count())->toBe(0);
});

it('rassemble les indicateurs du tableau de bord PIGRB', function () {
    risquesDrb($this);
    $this->actingAs(compteAvecRole('PIGRB_LECTEUR', 'DEAMB'));
    $tableau = $this->getJson('/api/v1/pigrb/tableau-de-bord')->assertOk();
    expect($tableau->json('risques.indicateurs.risques'))->toBe(2)
        ->and($tableau->json('risques.indicateurs.evalues'))->toBe(2)
        ->and($tableau->json('risques.premiers'))->toHaveCount(2)
        ->and($tableau->json('financier.pertes_par_periode.0.periode'))->toBe('2026')
        ->and($tableau->json('mesures.total'))->toBe(0)
        ->and($tableau->json('mesures.avancement_moyen.statut'))->toBe('NON_CALCULABLE')
        ->and($tableau->json('mesures.taux_execution.statut'))->toBe('NON_CALCULABLE')
        ->and(collect($tableau->json('circuit.fiches'))->firstWhere('statut', 'VALIDE')['nombre'])->toBe(2)
        ->and($tableau->json('circuit.drb_soumises'))->toBe(0)
        ->and($tableau->json('alertes.par_niveau'))->toHaveCount(3);
});
