<?php

use App\Modules\Noyau\Models\EvenementAudit;
use App\Modules\Noyau\Models\Notification;
use App\Modules\Pigrb\Alertes\ControleAlertes;
use App\Modules\Pigrb\Models\Alerte;
use App\Modules\Pigrb\Models\FicheRisque;
use App\Modules\Pigrb\Models\RegleAlerte;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/*
 * Alertes sur les risques (PIGRB, étape 5d) : règles paramétrables, contrôle quotidien,
 * traitement et notifications. Risques, personnes et montants FICTIFS.
 */

function controler(): array
{
    return app(ControleAlertes::class)->executer();
}

/** @return list<string> Codes des règles des alertes de la fiche, par statut. */
function alertesDe(FicheRisque $fiche, string $statut = 'NOUVELLE'): array
{
    return Alerte::query()->where('fiche_id', $fiche->id)->where('statut', $statut)->with('regle')->get()
        ->map(fn (Alerte $a) => $a->regle->code)->sort()->values()->all();
}

function transitionAlerte(TestCase $test, string $uuid, string $action, ?string $commentaire = null): TestResponse
{
    $version = Alerte::query()->where('uuid', $uuid)->value('version');

    return $test->postJson("/api/v1/pigrb/alertes/{$uuid}/transitions", array_filter(['action' => $action, 'commentaire' => $commentaire]),
        ['If-Match' => '"'.$version.'"']);
}

it('crée les règles initiales, provisoires et réglables', function () {
    expect(RegleAlerte::query()->count())->toBe(9)
        ->and(RegleAlerte::query()->where('actif', true)->count())->toBe(7)
        ->and(RegleAlerte::query()->where('code', 'FICHE_EN_ATTENTE')->value('delai_jours'))->toBe(10);
});

it('alerte sur la classe d\'une évaluation validée, une seule fois, et notifie les gestionnaires', function () {
    $fiche = ficheValidee($this);
    $analyste = compteAvecRole('PIGRB_ANALYSTE', 'DEAMB');
    $lecteur = compteAvecRole('PIGRB_LECTEUR', 'DEAMB');
    evaluationValidee($this, $analyste, $fiche);

    $bilan = controler();
    expect($bilan['nouvelles'])->toBe(1)
        ->and(alertesDe($fiche))->toBe(['CLASSE_ELEVEE']);
    $alerte = Alerte::query()->where('fiche_id', $fiche->id)->sole();
    expect($alerte->niveau)->toBe('ATTENTION')
        ->and($alerte->valeur_observee)->toEqual(12)
        ->and($alerte->message)->toContain('criticité élevée');

    // Les gestionnaires (analyste et superviseur) sont notifiés ; pas le lecteur.
    expect(Notification::query()->where('compte_id', $analyste->id)->where('type', 'pigrb.alertes')->value('titre'))->toBe('1 nouvelle alerte sur les risques budgétaires')
        ->and(Notification::query()->where('compte_id', $lecteur->id)->exists())->toBeFalse();

    // Un second contrôle ne recrée rien et ne notifie plus.
    $notifications = Notification::query()->count();
    expect(controler()['nouvelles'])->toBe(0)
        ->and(Alerte::query()->count())->toBe(1)
        ->and(Notification::query()->count())->toBe($notifications);
    expect(EvenementAudit::query()->where('action', 'pigrb.alerte.controler')->count())->toBe(2);
});

it('relève la hausse de criticité et l\'alerte exceptionnelle', function () {
    $fiche = ficheValidee($this);
    $analyste = compteAvecRole('PIGRB_ANALYSTE', 'DEAMB');
    evaluationValidee($this, $analyste, $fiche);
    controler();
    evaluationValidee($this, $analyste, $fiche, ['probabilite' => 85]);
    controler();

    expect(alertesDe($fiche))->toBe(['CLASSE_CRITIQUE', 'HAUSSE_CRITICITE']);
    $hausse = Alerte::query()->whereHas('regle', fn ($q) => $q->where('code', 'HAUSSE_CRITICITE'))->sole();
    expect($hausse->valeur_observee)->toEqual(8)->and($hausse->valeur_seuil)->toEqual(1);
    // L'évaluation n° 1 n'est plus la dernière : son alerte de classe est levée.
    expect(alertesDe($fiche, 'LEVEE'))->toBe(['CLASSE_ELEVEE']);

    $autre = ficheValidee($this);
    evaluationValidee($this, $analyste, $autre, ['probabilite' => 5, 'impacts' => [
        ['nature' => 'DETTE', 'montant' => 5000, 'pib' => 100000, 'periode_pib' => '2026', 'sens' => 'DEFAVORABLE'],
    ]]);
    controler();
    expect(alertesDe($autre))->toContain('EXCEPTIONNELLE');
});

it('suit les délais : mesure en retard, fiche en attente, risque à réévaluer', function () {
    $fiche = ficheValidee($this);
    $mesure = creerMesure($this, $fiche, ['date_debut' => '2026-01-15', 'date_fin_prevue' => '2026-06-30'])->json('uuid');
    controler();
    expect(alertesDe($fiche))->toBe(['MESURE_EN_RETARD']);

    // La mesure réalisée : l'alerte est levée au contrôle suivant.
    $this->postJson("/api/v1/pigrb/mesures/{$mesure}/suivis", ['date_suivi' => '2026-07-10', 'statut' => 'REALISEE',
        'commentaire' => 'Réalisée (fictif).'], ['If-Match' => '"1"'])->assertCreated();
    expect(controler()['levees'])->toBe(1)
        ->and(alertesDe($fiche, 'LEVEE'))->toBe(['MESURE_EN_RETARD']);

    // Fiche soumise : alerte au-delà de 10 jours seulement.
    $saisie = compteAvecRole('PIGRB_SAISIE', 'DEAMB');
    $soumise = creerFiche($this, $saisie);
    transitionFiche($this, $saisie, $soumise, 'soumettre')->assertOk();
    $this->travel(10)->days();
    controler();
    expect(alertesDe($soumise))->toBe([]);
    $this->travel(1)->days();
    controler();
    expect(alertesDe($soumise))->toBe(['FICHE_EN_ATTENTE']);

    // Risque validé sans évaluation depuis plus de 365 jours.
    $this->travel(355)->days();
    controler();
    expect(alertesDe($fiche))->toBe(['EVALUATION_ANCIENNE']);
});

it('fait traiter les alertes par les gestionnaires, avec motif et sous If-Match', function () {
    $fiche = ficheValidee($this);
    evaluationValidee($this, compteAvecRole('PIGRB_ANALYSTE', 'DEAMB'), $fiche);
    controler();
    $uuid = Alerte::query()->where('fiche_id', $fiche->id)->value('uuid');

    $this->actingAs(compteAvecRole('PIGRB_LECTEUR', 'DEAMB'));
    $lu = $this->getJson("/api/v1/pigrb/alertes/{$uuid}")->assertOk()->assertHeader('ETag', '"1"');
    expect($lu->json('actions'))->toBe([])
        ->and($lu->json('fiche.reference'))->toBe($fiche->reference);
    transitionAlerte($this, $uuid, 'prendre_en_charge')->assertForbidden();

    $this->actingAs(compteAvecRole('PIGRB_SUPERVISEUR', 'DEAMB'));
    expect($this->getJson("/api/v1/pigrb/alertes/{$uuid}")->json('actions'))->toBe(['prendre_en_charge', 'resoudre', 'ignorer']);
    $this->postJson("/api/v1/pigrb/alertes/{$uuid}/transitions", ['action' => 'prendre_en_charge'])->assertStatus(428);
    $r = transitionAlerte($this, $uuid, 'prendre_en_charge')->assertOk();
    expect($r->json('statut'))->toBe('PRISE_EN_CHARGE')
        ->and($r->json('prise_en_charge_par'))->not->toBeNull();

    transitionAlerte($this, $uuid, 'resoudre')->assertUnprocessable()->assertJsonValidationErrors(['commentaire'], 'erreurs');
    transitionAlerte($this, $uuid, 'resoudre', 'Mesure de couverture décidée (fictif).')->assertOk()->assertJsonPath('statut', 'RESOLUE');
    transitionAlerte($this, $uuid, 'prendre_en_charge')->assertConflict();
    $r = transitionAlerte($this, $uuid, 'rouvrir', 'Couverture finalement abandonnée (fictif).')->assertOk();
    expect($r->json('statut'))->toBe('PRISE_EN_CHARGE')
        ->and(array_column($r->json('historique'), 'action'))->toBe(['rouvrir', 'resoudre', 'prendre_en_charge', 'detecter']);
    expect(EvenementAudit::query()->where('action', 'pigrb.alerte.resoudre')->count())->toBe(1);

    // Une alerte prise en charge dont la situation persiste n'est pas levée.
    controler();
    expect(Alerte::query()->where('uuid', $uuid)->value('statut'))->toBe('PRISE_EN_CHARGE');
});

it('liste les alertes, ouvertes et critiques d\'abord, avec leurs compteurs', function () {
    $analyste = compteAvecRole('PIGRB_ANALYSTE', 'DEAMB');
    $elevee = ficheValidee($this);
    evaluationValidee($this, $analyste, $elevee);
    $critique = ficheValidee($this);
    evaluationValidee($this, $analyste, $critique, ['probabilite' => 85]);
    controler();

    $this->actingAs(compteAvecRole('PIGRB_LECTEUR', 'DEAMB'));
    $liste = $this->getJson('/api/v1/pigrb/alertes?statut=OUVERTES')->assertOk();
    expect($liste->json('meta.total'))->toBe(2)
        ->and($liste->json('donnees.0.niveau'))->toBe('CRITIQUE')
        ->and($liste->json('donnees.0.regle.code'))->toBe('CLASSE_CRITIQUE')
        ->and($liste->json('compteurs.NOUVELLE'))->toBe(2)
        ->and($liste->json('peut_controler'))->toBeFalse();
    expect($this->getJson("/api/v1/pigrb/alertes?fiche={$elevee->uuid}")->json('meta.total'))->toBe(1)
        ->and($this->getJson('/api/v1/pigrb/alertes?niveau=CRITIQUE')->json('meta.total'))->toBe(1)
        ->and($this->getJson('/api/v1/pigrb/alertes?statut=RESOLUE')->json('meta.total'))->toBe(0);
});

it('fait régler les règles et lancer un contrôle par l\'administrateur PIGRB seulement', function () {
    $regles = fn () => $this->getJson('/api/v1/pigrb/regles-alerte')->assertOk()->json();
    $this->actingAs(compteAvecRole('PIGRB_ANALYSTE', 'DEAMB'));
    $attente = collect($regles())->firstWhere('code', 'FICHE_EN_ATTENTE');
    expect($attente['parametre'])->toBe('delai_jours')->and($attente['modifiable'])->toBeFalse();
    $this->patchJson("/api/v1/pigrb/regles-alerte/{$attente['uuid']}", ['delai_jours' => 15], ['If-Match' => '"1"'])->assertForbidden();
    $this->postJson('/api/v1/pigrb/alertes/controle')->assertForbidden();

    $this->actingAs(compteAvecRole('PIGRB_ADMIN', 'DEAMB'));
    $url = "/api/v1/pigrb/regles-alerte/{$attente['uuid']}";
    $this->patchJson($url, ['delai_jours' => 15])->assertStatus(428);
    $this->patchJson($url, ['seuil' => 3], ['If-Match' => '"1"'])->assertUnprocessable()->assertJsonValidationErrors(['seuil'], 'erreurs');
    $this->patchJson($url, ['delai_jours' => 0], ['If-Match' => '"1"'])->assertUnprocessable()->assertJsonValidationErrors(['delai_jours'], 'erreurs');
    $this->patchJson($url, ['delai_jours' => 15, 'niveau' => 'ATTENTION'], ['If-Match' => '"1"'])->assertOk()
        ->assertJsonPath('delai_jours', 15)->assertJsonPath('niveau', 'ATTENTION')->assertHeader('ETag', '"2"');
    $this->patchJson($url, ['delai_jours' => 15], ['If-Match' => '"2"'])->assertUnprocessable();

    $classe = collect($regles())->firstWhere('code', 'CLASSE_MODEREE');
    $this->patchJson("/api/v1/pigrb/regles-alerte/{$classe['uuid']}", ['classe_code' => 'INCONNUE'], ['If-Match' => '"1"'])
        ->assertUnprocessable()->assertJsonValidationErrors(['classe_code'], 'erreurs');
    $this->patchJson("/api/v1/pigrb/regles-alerte/{$classe['uuid']}", ['actif' => true], ['If-Match' => '"1"'])->assertOk()->assertJsonPath('actif', true);
    expect(EvenementAudit::query()->where('action', 'pigrb.alerte.regler')->count())->toBe(2);

    $this->postJson('/api/v1/pigrb/alertes/controle')->assertOk()->assertJsonPath('regles', 8);
});

it('remet à chacun ses notifications et les marque comme lues', function () {
    $moi = compteAvecRole('PIGRB_ANALYSTE', 'DEAMB');
    $autre = compteAvecRole('PIGRB_SUPERVISEUR', 'DEAMB');
    evaluationValidee($this, $moi, ficheValidee($this));
    // Les notifications de tâches nées de la mise en place sont écartées : seule l'alerte compte ici.
    Notification::query()->delete();
    controler();
    $sienne = Notification::query()->where('compte_id', $autre->id)->value('uuid');

    $this->actingAs($moi);
    $liste = $this->getJson('/api/v1/noyau/notifications')->assertOk()->json();
    expect($liste)->toHaveCount(1)
        ->and($liste[0]['lien'])->toBe('/alertes?statut=NOUVELLE')
        ->and($liste[0]['lue_le'])->toBeNull();
    $this->putJson("/api/v1/noyau/notifications/{$sienne}/lue")->assertNotFound();
    $this->putJson("/api/v1/noyau/notifications/{$liste[0]['uuid']}/lue")->assertNoContent();
    expect($this->getJson('/api/v1/noyau/notifications?non_lues=1')->json())->toBe([]);

    $this->actingAs($autre);
    $this->putJson('/api/v1/noyau/notifications/lues')->assertNoContent();
    expect(Notification::query()->where('compte_id', $autre->id)->whereNull('lue_le')->count())->toBe(0);
});
