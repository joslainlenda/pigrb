<?php

use App\Modules\Noyau\Models\CompteUtilisateur;
use App\Modules\Noyau\Models\EvenementAudit;
use App\Modules\Noyau\Models\Notification;
use App\Modules\Noyau\Support\Dates;
use App\Modules\Pigrb\Evaluation\Methode;
use App\Modules\Pigrb\Models\Evaluation;
use App\Modules\Pigrb\Models\FicheRisque;
use Carbon\CarbonImmutable;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/*
 * Évaluation, criticité et cartographie (PIGRB, étape 5b). Personnes, risques et montants FICTIFS.
 * Méthode en vigueur : valeurs provisoires de l'ancienne application (seeder).
 */

/** Fiche validée (saisie → validation technique → validation finale) dans $structure. */
function ficheValidee(TestCase $test, string $structure = 'BUR-RB-MACRO', string $famille = 'R1', string $categorie = 'R1_MATIERES_PREMIERES'): FicheRisque
{
    $saisie = compteAvecRole('PIGRB_SAISIE', 'DEAMB');
    $test->actingAs($saisie);
    $uuid = $test->postJson('/api/v1/pigrb/fiches', [
        'intitule' => 'Risque fictif d\'évaluation '.uniqid(),
        'description' => 'Risque fictif de test pour l\'évaluation et la cartographie.',
        'date_identification' => '2026-11-15',
        'structure_uuid' => structure($structure)->uuid,
        'famille_code' => $famille,
        'categorie_code' => $categorie,
        'nature_origine_code' => 'EXOGENE',
        'horizon_temporel' => 1,
        'facteurs_declencheurs' => 'Choc fictif',
        'canaux_transmission' => 'Recettes fictives',
    ])->assertCreated()->json('uuid');
    $test->postJson("/api/v1/pigrb/fiches/{$uuid}/sources", ['type' => 'EN_LIGNE', 'institution' => 'Institut fictif',
        'url' => 'https://exemple.cd/source', 'date_consultation' => '2026-11-15'])->assertCreated();

    $fiche = FicheRisque::query()->where('uuid', $uuid)->firstOrFail();
    foreach ([[$saisie, 'soumettre'], [compteAvecRole('PIGRB_ANALYSTE', 'DEAMB'), 'valider_technique'], [compteAvecRole('PIGRB_SUPERVISEUR', 'DEAMB'), 'valider']] as [$acteur, $action]) {
        $test->actingAs($acteur);
        $test->postJson("/api/v1/pigrb/fiches/{$uuid}/transitions", ['action' => $action],
            ['If-Match' => '"'.$fiche->refresh()->version.'"'])->assertOk();
    }

    return $fiche->refresh();
}

/** @return array<string, mixed> */
function saisieEvaluation(array $remplacements = []): array
{
    return array_merge([
        'type' => 'INITIALE',
        'periode' => '2026',
        'date_evaluation' => '2026-11-20',
        'probabilite' => 45,
        'methode_estimation' => 'Jugement d\'experts (fictif)',
        'source_probabilite' => 'Atelier fictif',
        'niveau_confiance' => 'MOYEN',
        'justification' => 'Justification fictive de la probabilité et des impacts.',
        'impacts' => [
            ['nature' => 'RECETTES', 'montant' => 500, 'pib' => 100000, 'periode_pib' => '2026', 'sens' => 'DEFAVORABLE'],
            ['nature' => 'DETTE', 'montant' => 1200, 'pib' => 100000, 'periode_pib' => '2026', 'sens' => 'DEFAVORABLE'],
            ['nature' => 'DEPENSES', 'montant' => 3000, 'pib' => 100000, 'periode_pib' => '2026', 'sens' => 'FAVORABLE'],
        ],
        'probabilite_residuelle' => 20,
        'justification_probabilite_residuelle' => 'Mesures fictives de couverture.',
        'montant_residuel' => 400,
        'justification_impact_residuel' => 'Réduction fictive de l\'exposition.',
        'sources' => [],
    ], $remplacements);
}

function creerEvaluation(TestCase $test, CompteUtilisateur $analyste, FicheRisque $fiche, array $remplacements = []): TestResponse
{
    $test->actingAs($analyste);

    return $test->postJson("/api/v1/pigrb/fiches/{$fiche->uuid}/evaluations", saisieEvaluation($remplacements));
}

function transitionEvaluation(TestCase $test, CompteUtilisateur $acteur, string $uuid, string $action, ?string $motif = null): TestResponse
{
    $test->actingAs($acteur);
    $version = Evaluation::query()->where('uuid', $uuid)->value('version');

    return $test->postJson("/api/v1/pigrb/evaluations/{$uuid}/transitions", array_filter(['action' => $action, 'motif' => $motif]),
        ['If-Match' => '"'.$version.'"']);
}

/** Évaluation créée, soumise par $analyste et validée par un superviseur. */
function evaluationValidee(TestCase $test, CompteUtilisateur $analyste, FicheRisque $fiche, array $remplacements = []): string
{
    $uuid = creerEvaluation($test, $analyste, $fiche, $remplacements)->assertCreated()->json('uuid');
    transitionEvaluation($test, $analyste, $uuid, 'soumettre')->assertOk();
    transitionEvaluation($test, compteAvecRole('PIGRB_SUPERVISEUR', 'DEAMB'), $uuid, 'valider')->assertOk();

    return $uuid;
}

it('publie la méthode provisoire en vigueur', function () {
    $this->actingAs(compteAvecRole('PIGRB_LECTEUR', 'DEAMB'));
    $methodes = $this->getJson('/api/v1/pigrb/methodes')->assertOk()->json();

    expect($methodes)->toHaveCount(1)
        ->and($methodes[0]['code'])->toBe('PROVISOIRE_2026')
        ->and($methodes[0]['statut'])->toBe('PROVISOIRE')
        ->and($methodes[0]['en_vigueur'])->toBeTrue()
        ->and($methodes[0]['regles']['classes'][3]['code'])->toBe('CRITIQUE');
});

it('crée une évaluation dont l\'API calcule elle-même niveaux, criticité et pertes', function () {
    $fiche = ficheValidee($this);
    $analyste = compteAvecRole('PIGRB_ANALYSTE', 'DIV-RB');
    $reponse = creerEvaluation($this, $analyste, $fiche, ['score' => 1, 'classe' => 'FAIBLE'])->assertCreated();

    expect($reponse->json('numero'))->toBe(1)
        ->and($reponse->json('statut'))->toBe('BROUILLON')
        ->and($reponse->json('niveau_probabilite'))->toBe(3)
        ->and($reponse->json('niveau_impact'))->toBe(4)
        ->and($reponse->json('score'))->toBe(12)
        ->and($reponse->json('classe'))->toBe('ELEVEE')
        ->and($reponse->json('perte_potentielle'))->toEqual(1200)
        ->and($reponse->json('perte_attendue'))->toEqual(540)
        ->and($reponse->json('score_residuel'))->toBe(4)
        ->and($reponse->json('classe_residuelle'))->toBe('FAIBLE')
        ->and($reponse->json('perte_attendue_residuelle'))->toEqual(80)
        ->and($reponse->json('variation_criticite'))->toEqual(66.67)
        ->and($reponse->json('impacts.0.impact_pib'))->toEqual(0.5)
        ->and($reponse->json('impacts.0.niveau'))->toBe(3)
        ->and($reponse->json('calculs.brut.impact_retenu'))->toBe(1)
        ->and($reponse->json('calculs.brut.score.formule'))->toBe('niveau de probabilité × niveau d\'impact')
        ->and($reponse->json('methode.code'))->toBe('PROVISOIRE_2026')
        ->and($reponse->json('methode.classes.2'))->toBe(['code' => 'ELEVEE', 'libelle' => 'Élevée', 'min' => 10, 'max' => 14])
        ->and($reponse->json('actions'))->toBe(['modifier', 'soumettre'])
        ->and($reponse->headers->get('ETag'))->toBe('"1"')
        ->and(EvenementAudit::query()->where('action', 'pigrb.evaluation.creer')->exists())->toBeTrue();
});

it('n\'évalue qu\'un risque à fiche validée, une évaluation en cours à la fois', function () {
    $analyste = compteAvecRole('PIGRB_ANALYSTE', 'DEAMB');
    $saisie = compteAvecRole('PIGRB_SAISIE', 'DEAMB');
    $this->actingAs($saisie);
    $brouillon = $this->postJson('/api/v1/pigrb/fiches', [
        'intitule' => 'Fiche fictive en brouillon', 'description' => 'Brouillon fictif, non soumis.',
        'date_identification' => '2026-11-15', 'structure_uuid' => structure('BUR-RB-MACRO')->uuid,
        'famille_code' => 'R1', 'categorie_code' => 'R1_INFLATION', 'nature_origine_code' => 'ENDOGENE',
        'horizon_temporel' => 3, 'facteurs_declencheurs' => 'Fictif', 'canaux_transmission' => 'Fictif',
    ])->assertCreated()->json('uuid');
    $this->actingAs($analyste);
    $this->postJson("/api/v1/pigrb/fiches/{$brouillon}/evaluations", saisieEvaluation())->assertNotFound();

    $fiche = ficheValidee($this);
    creerEvaluation($this, $analyste, $fiche)->assertCreated();
    creerEvaluation($this, $analyste, $fiche)->assertStatus(409);

    $this->actingAs($analyste);
    $liste = $this->getJson("/api/v1/pigrb/fiches/{$fiche->uuid}/evaluations")->assertOk();
    expect($liste->json('peut_evaluer'))->toBeFalse()
        ->and($liste->json('obstacle'))->toContain('déjà en cours');
});

it('réserve l\'évaluation aux titulaires de pigrb.risque.evaluer', function () {
    $fiche = ficheValidee($this);
    creerEvaluation($this, compteAvecRole('PIGRB_SAISIE', 'DEAMB'), $fiche)->assertForbidden();
    // Registre commun : un analyste d'une autre division évalue aussi le risque.
    creerEvaluation($this, compteAvecRole('PIGRB_ANALYSTE', 'DIV-AMB'), $fiche)->assertCreated();
});

it('recalcule à chaque modification, sous If-Match, et trace les écarts', function () {
    $fiche = ficheValidee($this);
    $analyste = compteAvecRole('PIGRB_ANALYSTE', 'DEAMB');
    $uuid = creerEvaluation($this, $analyste, $fiche)->json('uuid');

    $this->patchJson("/api/v1/pigrb/evaluations/{$uuid}", ['probabilite' => 75])->assertStatus(428);
    $reponse = $this->patchJson("/api/v1/pigrb/evaluations/{$uuid}", ['probabilite' => 75], ['If-Match' => '"1"'])->assertOk();
    expect($reponse->json('score'))->toBe(20)
        ->and($reponse->json('classe'))->toBe('CRITIQUE')
        ->and($reponse->json('perte_attendue'))->toEqual(900);

    $this->patchJson("/api/v1/pigrb/evaluations/{$uuid}", ['probabilite' => 80], ['If-Match' => '"1"'])->assertStatus(412);

    // Un brouillon n'est visible que de son auteur.
    $this->actingAs(compteAvecRole('PIGRB_ANALYSTE', 'DEAMB'));
    $this->patchJson("/api/v1/pigrb/evaluations/{$uuid}", ['probabilite' => 10], ['If-Match' => '"2"'])->assertNotFound();

    $this->actingAs($analyste);
    $historique = $this->getJson("/api/v1/pigrb/evaluations/{$uuid}/historique")->assertOk();
    expect($historique->json('0.action'))->toBe('modifier')
        ->and($historique->json('0.modifications.probabilite'))->toEqual(['avant' => 45, 'apres' => 75]);
});

it('enregistre les sept rubriques : cadrage, perte, mesures d\'atténuation et résiduel', function () {
    $fiche = ficheValidee($this);
    $analyste = compteAvecRole('PIGRB_ANALYSTE', 'DEAMB');
    $mesure = ['intitule' => 'Fonds de stabilisation fictif', 'description' => 'Réserve constituée en cas de baisse des cours.',
        'statut' => 'EN_COURS', 'cout_estime' => 150, 'date_debut' => '2026-01-01', 'date_fin_prevue' => '2026-12-31'];

    // Une mesure exige intitulé, description et statut, et une fin prévue qui ne précède pas le début.
    creerEvaluation($this, $analyste, $fiche, ['mesures' => [['intitule' => 'Sans description', 'statut' => 'PLANIFIEE']]])
        ->assertUnprocessable()->assertJsonValidationErrors(['mesures.0.description'], 'erreurs');
    creerEvaluation($this, $analyste, $fiche, ['mesures' => [array_merge($mesure, ['date_fin_prevue' => '2025-06-30'])]])
        ->assertUnprocessable()->assertJsonValidationErrors(['mesures.0.date_fin_prevue'], 'erreurs');

    $reponse = creerEvaluation($this, $analyste, $fiche, [
        'commentaire' => 'Contexte fictif.',
        'evenement_attendu' => 'Baisse durable des cours.',
        'periode_historique' => '2015-2025',
        'justification_perte' => 'Perte estimée sur un an.',
        'limites_calcul' => 'Élasticités provisoires.',
        'commentaire_residuel' => 'Le fonds réduit l\'impact.',
        'mesures' => [$mesure],
    ])->assertCreated();
    expect($reponse->json('commentaire'))->toBe('Contexte fictif.')
        ->and($reponse->json('periode_historique'))->toBe('2015-2025')
        ->and($reponse->json('limites_calcul'))->toBe('Élasticités provisoires.')
        ->and($reponse->json('mesures'))->toHaveCount(1)
        ->and($reponse->json('mesures.0'))->toMatchArray(['intitule' => 'Fonds de stabilisation fictif', 'statut' => 'EN_COURS',
            'cout_estime' => 150, 'cout_reel' => null, 'date_fin_prevue' => '2026-12-31']);

    // Une modification sans « mesures » les garde ; une liste envoyée les remplace et l'écart est tracé.
    $uuid = $reponse->json('uuid');
    $this->patchJson("/api/v1/pigrb/evaluations/{$uuid}", ['probabilite' => 50], ['If-Match' => '"1"'])
        ->assertOk()->assertJsonCount(1, 'mesures');
    $this->patchJson("/api/v1/pigrb/evaluations/{$uuid}", ['mesures' => [array_merge($mesure, ['statut' => 'REALISEE', 'cout_reel' => 140])]],
        ['If-Match' => '"2"'])->assertOk()->assertJsonPath('mesures.0.statut', 'REALISEE');
    $historique = $this->getJson("/api/v1/pigrb/evaluations/{$uuid}/historique")->assertOk();
    expect($historique->json('0.modifications.mesures.apres.0.statut'))->toBe('REALISEE')
        ->and($historique->json('0.modifications.mesures.avant.0.statut'))->toBe('EN_COURS');
});

it('exige une criticité calculable et une justification pour soumettre', function () {
    $fiche = ficheValidee($this);
    $analyste = compteAvecRole('PIGRB_ANALYSTE', 'DEAMB');
    $uuid = creerEvaluation($this, $analyste, $fiche, [
        'justification' => null,
        'impacts' => [['nature' => 'RECETTES', 'montant' => 500, 'pib' => null, 'sens' => 'DEFAVORABLE']],
    ])->assertCreated()->json('uuid');

    expect(Evaluation::query()->where('uuid', $uuid)->value('score'))->toBeNull();
    transitionEvaluation($this, $analyste, $uuid, 'soumettre')->assertUnprocessable()
        ->assertJsonValidationErrors(['justification', 'impacts'], 'erreurs');
});

it('sépare les fonctions : l\'auteur soumet, un autre valide ; une évaluation validée est figée', function () {
    $fiche = ficheValidee($this);
    $analyste = compteAvecRole('PIGRB_ANALYSTE', 'DEAMB');
    attribuer($analyste, 'PIGRB_SUPERVISEUR', 'DEAMB');
    $uuid = creerEvaluation($this, $analyste, $fiche)->json('uuid');

    $collegue = compteAvecRole('PIGRB_ANALYSTE', 'DEAMB');
    transitionEvaluation($this, $collegue, $uuid, 'soumettre')->assertNotFound();
    transitionEvaluation($this, $analyste, $uuid, 'soumettre')->assertOk();
    transitionEvaluation($this, $analyste, $uuid, 'valider')->assertForbidden();
    transitionEvaluation($this, $collegue, $uuid, 'valider')->assertForbidden();
    $this->actingAs($collegue);
    $this->patchJson("/api/v1/pigrb/evaluations/{$uuid}", ['probabilite' => 10],
        ['If-Match' => '"'.Evaluation::query()->where('uuid', $uuid)->value('version').'"'])->assertForbidden();

    $superviseur = compteAvecRole('PIGRB_SUPERVISEUR', 'DEAMB');
    transitionEvaluation($this, $superviseur, $uuid, 'demander_correction')->assertUnprocessable()->assertJsonValidationErrors('motif', 'erreurs');
    transitionEvaluation($this, $superviseur, $uuid, 'demander_correction', 'Sources du PIB à préciser.')->assertOk();
    transitionEvaluation($this, $analyste, $uuid, 'soumettre')->assertUnprocessable()->assertJsonValidationErrors('motif', 'erreurs');
    transitionEvaluation($this, $analyste, $uuid, 'soumettre', 'PIB précisé.')->assertOk();
    $validee = transitionEvaluation($this, $superviseur, $uuid, 'valider')->assertOk();

    expect($validee->json('statut'))->toBe('VALIDEE')
        ->and($validee->json('validateur'))->not->toBeNull();

    $this->actingAs($analyste);
    $this->patchJson("/api/v1/pigrb/evaluations/{$uuid}", ['probabilite' => 10],
        ['If-Match' => '"'.Evaluation::query()->where('uuid', $uuid)->value('version').'"'])->assertStatus(409);
});

it('compare une nouvelle version à la dernière évaluation validée', function () {
    $fiche = ficheValidee($this);
    $analyste = compteAvecRole('PIGRB_ANALYSTE', 'DEAMB');
    evaluationValidee($this, $analyste, $fiche);

    $seconde = creerEvaluation($this, $analyste, $fiche, ['type' => 'ANNUELLE', 'probabilite' => 75])->assertCreated();

    expect($seconde->json('numero'))->toBe(2)
        ->and($seconde->json('comparaison.numero'))->toBe(1)
        ->and($seconde->json('comparaison.score'))->toBe(12)
        ->and($seconde->json('comparaison.ecarts.score'))->toEqual(8)
        ->and($seconde->json('comparaison.ecarts.perte_attendue'))->toEqual(360)
        ->and($seconde->json('comparaison.ecarts.niveau_impact'))->toEqual(0);
});

it('cache les brouillons et montre les évaluations validées au lecteur', function () {
    $fiche = ficheValidee($this);
    $analyste = compteAvecRole('PIGRB_ANALYSTE', 'DEAMB');
    $validee = evaluationValidee($this, $analyste, $fiche);
    $brouillon = creerEvaluation($this, $analyste, $fiche)->json('uuid');

    $this->actingAs(compteAvecRole('PIGRB_LECTEUR', 'DEAMB'));
    $this->getJson("/api/v1/pigrb/evaluations/{$brouillon}")->assertNotFound();
    $this->getJson("/api/v1/pigrb/evaluations/{$validee}")->assertOk()->assertJsonPath('actions', []);
    expect($this->getJson("/api/v1/pigrb/fiches/{$fiche->uuid}/evaluations")->json('donnees'))->toHaveCount(1);
});

it('calcule un aperçu sans rien enregistrer', function () {
    $this->actingAs(compteAvecRole('PIGRB_ANALYSTE', 'DEAMB'));
    $reponse = $this->postJson('/api/v1/pigrb/evaluations/apercu', [
        'probabilite' => 20,
        'impacts' => [['montant' => 500, 'pib' => 100000, 'sens' => 'DEFAVORABLE']],
    ])->assertOk();

    expect($reponse->json('brut.perte_attendue.valeur'))->toEqual(100)
        ->and($reponse->json('impacts.0.impact_pib.valeur'))->toEqual(0.5)
        ->and($reponse->json('residuel.score.statut'))->toBe('NON_CALCULABLE')
        ->and($reponse->json('methode_detail.classes'))->toHaveCount(4)
        ->and(Evaluation::query()->count())->toBe(0);

    $this->actingAs(compteAvecRole('PIGRB_LECTEUR', 'DEAMB'));
    $this->postJson('/api/v1/pigrb/evaluations/apercu', ['impacts' => []])->assertForbidden();
});

it('publie une nouvelle version de la méthode sans toucher aux évaluations passées', function () {
    $regles = Methode::PROVISOIRE;
    $demain = CarbonImmutable::parse(Dates::aujourdhui())->addDay()->toDateString();
    $nouvelle = ['code' => 'DEAMB_2027', 'libelle' => 'Bornes validées (fictif)', 'statut' => 'VALIDE', 'date_effet' => $demain, 'regles' => $regles];

    $this->actingAs(compteAvecRole('PIGRB_ANALYSTE', 'DEAMB'));
    $this->postJson('/api/v1/pigrb/methodes', $nouvelle)->assertForbidden();

    $this->actingAs(compteAvecRole('PIGRB_ADMIN', 'DEAMB'));
    $trou = $regles;
    $trou['classes'][1]['min'] = 6;
    $this->postJson('/api/v1/pigrb/methodes', ['regles' => $trou] + $nouvelle)->assertUnprocessable()->assertJsonValidationErrors('classes', 'erreurs');
    $this->postJson('/api/v1/pigrb/methodes', ['date_effet' => '2026-01-01'] + $nouvelle)->assertUnprocessable()->assertJsonValidationErrors('date_effet', 'erreurs');

    $this->postJson('/api/v1/pigrb/methodes', $nouvelle)->assertCreated()->assertJsonPath('en_vigueur', false);
    $methodes = $this->getJson('/api/v1/pigrb/methodes')->json();
    expect(array_column($methodes, 'code'))->toBe(['DEAMB_2027', 'PROVISOIRE_2026'])
        ->and($methodes[1]['en_vigueur'])->toBeTrue();
});

it('dresse la cartographie : matrice, classes, familles, pertes et classement', function () {
    $analyste = compteAvecRole('PIGRB_ANALYSTE', 'DEAMB');
    $critique = ficheValidee($this);
    $elevee = ficheValidee($this, 'BUR-RB-SPEC', 'R2', 'R2_TAUX_INTERET');
    $nonEvaluee = ficheValidee($this, 'BUR-AMB-FIN', 'R4', 'R4_CREDIT');
    evaluationValidee($this, $analyste, $critique, ['probabilite' => 75]);   // 5 × 4 = 20
    evaluationValidee($this, $analyste, $elevee);                            // 3 × 4 = 12
    creerEvaluation($this, $analyste, $nonEvaluee)->assertCreated();          // brouillon : ignoré

    $this->actingAs(compteAvecRole('PIGRB_LECTEUR', 'DEAMB'));
    $carte = $this->getJson('/api/v1/pigrb/cartographie')->assertOk();
    $cellule = fn (int $p, int $i) => collect($carte->json('matrice'))->first(fn ($c) => $c['probabilite'] === $p && $c['impact'] === $i);

    expect($carte->json('indicateurs'))->toMatchArray(['risques' => 3, 'evalues' => 2, 'non_evalues' => 1, 'classe_haute' => 1, 'score_moyen' => 16])
        ->and($carte->json('matrice'))->toHaveCount(25)
        ->and($cellule(5, 4))->toMatchArray(['nombre' => 1, 'score' => 20, 'classe' => 'CRITIQUE'])
        ->and($cellule(3, 4)['nombre'])->toBe(1)
        ->and($cellule(2, 2)['nombre_residuel'])->toBe(2)
        ->and(array_column($carte->json('risques'), 'rang'))->toBe([1, 2])
        ->and($carte->json('risques.0.fiche.uuid'))->toBe($critique->uuid)
        ->and($carte->json('non_evalues.0.uuid'))->toBe($nonEvaluee->uuid)
        ->and($carte->json('pertes_par_periode'))->toBe([['periode' => '2026', 'risques' => 2, 'perte_attendue' => 1440, 'perte_attendue_residuelle' => 160]])
        ->and(collect($carte->json('par_famille'))->firstWhere('code', 'R2')['evalues'])->toBe(1)
        ->and($carte->json('periodes'))->toBe(['2026']);

    $filtre = $this->getJson('/api/v1/pigrb/cartographie?probabilite=3&impact=4')->assertOk();
    expect($filtre->json('risques'))->toHaveCount(1)
        ->and($filtre->json('risques.0.rang'))->toBe(2);
    expect($this->getJson('/api/v1/pigrb/cartographie?classe=CRITIQUE')->json('indicateurs.risques'))->toBe(1);

    // Registre commun : un lecteur rattaché à une division voit toute la cartographie de la DEAMB.
    $this->actingAs(compteAvecRole('PIGRB_LECTEUR', 'DIV-AMB'));
    expect($this->getJson('/api/v1/pigrb/cartographie')->json('indicateurs'))->toMatchArray(['risques' => 3, 'evalues' => 2]);
});

it('prévient les superviseurs d\'une évaluation soumise et l\'analyste de la décision', function () {
    $fiche = ficheValidee($this);
    $analyste = compteAvecRole('PIGRB_ANALYSTE', 'DEAMB');
    $superviseur = compteAvecRole('PIGRB_SUPERVISEUR', 'DEAMB');
    $uuid = creerEvaluation($this, $analyste, $fiche)->assertCreated()->json('uuid');
    transitionEvaluation($this, $analyste, $uuid, 'soumettre')->assertOk();
    $nom = 'Évaluation n° 1 de '.$fiche->reference;

    expect(Notification::query()->where('compte_id', $superviseur->id)->pluck('titre')->all())->toBe(["{$nom} à valider"])
        ->and(Notification::query()->where('compte_id', $superviseur->id)->value('lien'))->toBe('/evaluations/'.$uuid);
    transitionEvaluation($this, $superviseur, $uuid, 'valider')->assertOk();
    expect(Notification::query()->where('compte_id', $analyste->id)->pluck('titre')->all())->toBe(["{$nom} validée"]);
});
