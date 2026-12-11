<?php

use App\Modules\Noyau\Models\EvenementAudit;
use App\Modules\Noyau\Support\Dates;
use App\Modules\Pigrb\Models\FicheRisque;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/*
 * Mesures d'atténuation et suivi d'exécution (PIGRB, étape 5c). Personnes, risques, montants et
 * institutions FICTIFS.
 */

beforeEach(function () {
    Storage::fake('local');
});

/** @return array<string, mixed> */
function saisieMesure(array $remplacements = []): array
{
    return array_merge([
        'intitule' => 'Fonds de stabilisation fictif',
        'objectif' => 'Amortir les baisses de cours',
        'description' => 'Réserve constituée en période de cours élevés (fictif).',
        'responsable' => 'Direction fictive',
        'institution' => 'Trésor (fictif)',
        'date_debut' => '2026-01-15',
        'date_fin_prevue' => '2026-06-30',
        'cout_estime' => 250,
        'periode_cout' => '2026',
        'statut' => 'EN_COURS',
    ], $remplacements);
}

function creerMesure(TestCase $test, FicheRisque $fiche, array $remplacements = []): TestResponse
{
    $test->actingAs(compteAvecRole('PIGRB_ANALYSTE', 'DEAMB'));

    return $test->postJson("/api/v1/pigrb/fiches/{$fiche->uuid}/mesures", saisieMesure($remplacements));
}

it('crée une mesure numérotée sur un risque validé, et la refuse ailleurs ou sans permission', function () {
    $fiche = ficheValidee($this);

    $this->actingAs(compteAvecRole('PIGRB_SUPERVISEUR', 'DEAMB'));
    $this->postJson("/api/v1/pigrb/fiches/{$fiche->uuid}/mesures", saisieMesure())->assertForbidden();

    creerMesure($this, $fiche, ['intitule' => null, 'statut' => 'REALISEE'])
        ->assertUnprocessable()->assertJsonValidationErrors(['intitule', 'statut'], 'erreurs');
    creerMesure($this, $fiche, ['date_fin_prevue' => '2025-12-31'])
        ->assertUnprocessable()->assertJsonValidationErrors(['date_fin_prevue'], 'erreurs');

    $premiere = creerMesure($this, $fiche)->assertCreated()->assertHeader('ETag', '"1"');
    expect($premiere->json('reference'))->toBe($fiche->reference.'-M01')
        ->and($premiere->json('statut'))->toBe('EN_COURS')
        ->and($premiere->json('taux_execution.statut'))->toBe('NON_CALCULABLE')
        ->and($premiere->json('taux_execution.raison'))->toBe('Coût exécuté non renseigné.')
        ->and($premiere->json('peut_gerer'))->toBeTrue();
    expect(creerMesure($this, $fiche, ['intitule' => 'Seconde mesure fictive'])->json('reference'))->toBe($fiche->reference.'-M02');
    expect(EvenementAudit::query()->where('action', 'pigrb.mesure.creer')->count())->toBe(2);

    // Une fiche non validée n'accepte pas de mesure.
    $this->actingAs(compteAvecRole('PIGRB_SAISIE', 'DEAMB'));
    $uuid = $this->postJson('/api/v1/pigrb/fiches', [
        'intitule' => 'Fiche fictive en brouillon', 'description' => 'Brouillon fictif.', 'date_identification' => '2026-11-15',
        'structure_uuid' => structure('BUR-RB-MACRO')->uuid, 'famille_code' => 'R1', 'categorie_code' => 'R1_INFLATION',
        'nature_origine_code' => 'EXOGENE', 'horizon_temporel' => 1, 'facteurs_declencheurs' => 'Choc fictif', 'canaux_transmission' => 'Recettes fictives',
    ])->assertCreated()->json('uuid');
    $this->postJson("/api/v1/pigrb/fiches/{$uuid}/mesures", saisieMesure())->assertConflict();
});

it('suit l\'exécution par des points datés qui mettent la mesure à jour', function () {
    $fiche = ficheValidee($this);
    $uuid = creerMesure($this, $fiche)->json('uuid');
    $url = "/api/v1/pigrb/mesures/{$uuid}/suivis";

    $this->postJson($url, ['date_suivi' => '2026-03-31', 'avancement' => 40, 'cout_execute' => 100, 'statut' => 'EN_COURS', 'commentaire' => 'Premier versement (fictif).'])
        ->assertStatus(428);
    $this->postJson($url, ['date_suivi' => Dates::aujourdhui(), 'statut' => 'EN_COURS'], ['If-Match' => '"1"'])
        ->assertUnprocessable()->assertJsonValidationErrors(['commentaire'], 'erreurs');
    $this->postJson($url, ['date_suivi' => '2099-01-01', 'statut' => 'EN_COURS', 'commentaire' => 'Futur'], ['If-Match' => '"1"'])
        ->assertUnprocessable()->assertJsonValidationErrors(['date_suivi'], 'erreurs');

    $r = $this->postJson($url, ['date_suivi' => '2026-03-31', 'avancement' => 40, 'cout_execute' => 100, 'statut' => 'EN_COURS',
        'commentaire' => 'Premier versement (fictif).'], ['If-Match' => '"1"'])->assertCreated();
    expect($r->json('avancement'))->toEqual(40)
        ->and($r->json('cout_execute'))->toEqual(100)
        ->and($r->json('taux_execution.valeur'))->toEqual(40)
        ->and($r->json('dernier_suivi'))->toBe('2026-03-31');

    // Un point plus ancien que le dernier est refusé ; une valeur omise garde la précédente.
    $this->postJson($url, ['date_suivi' => '2026-02-01', 'statut' => 'EN_COURS', 'commentaire' => 'Trop tôt'], ['If-Match' => '"2"'])
        ->assertUnprocessable()->assertJsonValidationErrors(['date_suivi'], 'erreurs');
    $r = $this->postJson($url, ['date_suivi' => '2026-07-10', 'cout_execute' => 240, 'statut' => 'REALISEE', 'commentaire' => 'Fonds constitué (fictif).'],
        ['If-Match' => '"2"'])->assertCreated();
    expect($r->json('statut'))->toBe('REALISEE')
        ->and($r->json('avancement'))->toEqual(40)
        ->and($r->json('date_fin_reelle'))->toBe('2026-07-10')
        ->and($r->json('en_retard'))->toBeFalse()
        ->and($r->json('suivis'))->toHaveCount(2)
        ->and($r->json('suivis.0.date_suivi'))->toBe('2026-07-10')
        ->and($r->json('taux_execution.valeur'))->toEqual(96);
    expect(EvenementAudit::query()->where('action', 'pigrb.mesure.suivre')->count())->toBe(2);
});

it('modifie une mesure sous If-Match sans toucher au statut ni à l\'exécution', function () {
    $fiche = ficheValidee($this);
    $uuid = creerMesure($this, $fiche)->json('uuid');
    $url = "/api/v1/pigrb/mesures/{$uuid}";

    $this->patchJson($url, ['cout_estime' => 300])->assertStatus(428);
    $this->patchJson($url, ['cout_estime' => 300, 'statut' => 'REALISEE'], ['If-Match' => '"1"'])->assertOk()
        ->assertJsonPath('cout_estime', 300)->assertJsonPath('statut', 'EN_COURS');
    $this->patchJson($url, ['cout_estime' => 300], ['If-Match' => '"2"'])->assertUnprocessable();
    $this->patchJson($url, ['indicateur' => 'Encours du fonds'], ['If-Match' => '"1"'])->assertStatus(412);

    $journal = EvenementAudit::query()->where('action', 'pigrb.mesure.modifier')->sole();
    expect($journal->avant)->toEqual(['cout_estime' => 250])->and($journal->apres)->toEqual(['cout_estime' => 300]);
});

it('joint des justificatifs passés à l\'antivirus', function () {
    $fiche = ficheValidee($this);
    $uuid = creerMesure($this, $fiche)->json('uuid');
    $url = "/api/v1/pigrb/mesures/{$uuid}/justificatifs";

    $this->post($url, ['libelle' => 'Arrêté fictif', 'fichier' => UploadedFile::fake()->create('script.exe', 5)], ['Accept' => 'application/json'])
        ->assertUnprocessable()->assertJsonValidationErrors(['fichier'], 'erreurs');
    $r = $this->post($url, ['libelle' => 'Arrêté fictif', 'fichier' => UploadedFile::fake()->create('arrete.pdf', 80, 'application/pdf')],
        ['Accept' => 'application/json'])->assertCreated();
    expect($r->json('justificatifs'))->toHaveCount(1)
        ->and($r->json('justificatifs.0.fichier.statut_analyse'))->toBe('EN_ATTENTE');

    $justificatif = $r->json('justificatifs.0.uuid');
    $this->getJson("{$url}/{$justificatif}/lien")->assertStatus(409);
    $this->deleteJson("{$url}/{$justificatif}")->assertNoContent();
    expect($this->getJson("/api/v1/pigrb/mesures/{$uuid}")->json('justificatifs'))->toBe([]);
});

it('résume les mesures du risque avec l\'effet attendu de la dernière évaluation validée', function () {
    $fiche = ficheValidee($this);
    $a = creerMesure($this, $fiche)->json('uuid');
    $b = creerMesure($this, $fiche, ['intitule' => 'Mesure fictive sans coût', 'cout_estime' => null, 'date_fin_prevue' => '2026-02-28', 'statut' => 'PLANIFIEE'])->json('uuid');
    $this->postJson("/api/v1/pigrb/mesures/{$a}/suivis", ['date_suivi' => '2026-03-31', 'avancement' => 50, 'cout_execute' => 100,
        'statut' => 'EN_COURS', 'commentaire' => 'Avancement fictif.'], ['If-Match' => '"1"'])->assertCreated();
    $this->postJson("/api/v1/pigrb/mesures/{$b}/suivis", ['date_suivi' => '2026-03-31', 'avancement' => 10,
        'statut' => 'EN_COURS', 'commentaire' => 'Démarrage fictif.'], ['If-Match' => '"1"'])->assertCreated();

    evaluationValidee($this, compteAvecRole('PIGRB_ANALYSTE', 'DEAMB'), $fiche);

    $this->actingAs(compteAvecRole('PIGRB_LECTEUR', 'DEAMB'));
    $liste = $this->getJson("/api/v1/pigrb/fiches/{$fiche->uuid}/mesures")->assertOk();
    expect($liste->json('donnees'))->toHaveCount(2)
        ->and($liste->json('peut_gerer'))->toBeFalse()
        ->and($liste->json('synthese.nombre'))->toBe(2)
        ->and($liste->json('synthese.par_statut.EN_COURS'))->toBe(2)
        ->and($liste->json('synthese.en_retard'))->toBe(2)
        ->and($liste->json('synthese.avancement_moyen.valeur'))->toEqual(30)
        ->and($liste->json('synthese.cout_estime_total'))->toEqual(250)
        ->and($liste->json('synthese.mesures_sans_cout'))->toBe(1)
        ->and($liste->json('synthese.taux_execution.valeur'))->toEqual(40)
        ->and($liste->json('synthese.evaluation.perte_attendue'))->toEqual(540)
        ->and($liste->json('synthese.evaluation.reduction_perte.valeur'))->toEqual(460)
        ->and($liste->json('synthese.evaluation.reduction_perte_relative.valeur'))->toEqual(85.19);
});

it('relie la photo des mesures d\'une évaluation aux mesures du risque', function () {
    $fiche = ficheValidee($this);
    $mesure = creerMesure($this, $fiche)->json('uuid');
    $analyste = compteAvecRole('PIGRB_ANALYSTE', 'DEAMB');
    $photo = ['intitule' => 'Fonds de stabilisation fictif', 'description' => 'Photo fictive.', 'statut' => 'EN_COURS'];

    creerEvaluation($this, $analyste, $fiche, ['mesures' => [$photo + ['mesure_uuid' => (string) Str::uuid()]]])
        ->assertUnprocessable()->assertJsonValidationErrors(['mesures.0.mesure_uuid'], 'erreurs');
    creerEvaluation($this, $analyste, $fiche, ['mesures' => [$photo + ['mesure_uuid' => $mesure]]])
        ->assertCreated()->assertJsonPath('mesures.0.mesure_uuid', $mesure);
});
