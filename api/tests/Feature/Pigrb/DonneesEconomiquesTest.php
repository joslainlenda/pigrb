<?php

use App\Modules\Noyau\Models\CompteUtilisateur;
use App\Modules\Noyau\Models\EvenementAudit;
use App\Modules\Noyau\Models\Notification;
use App\Modules\Pigrb\Models\JeuDonnees;
use App\Support\Classeur;
use Illuminate\Http\UploadedFile;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/*
 * Données économiques (PIGRB, étape 5e) : jeux de données, import, validation, arbitrage et
 * indicateurs dérivés. Valeurs FICTIVES.
 */

function creerJeu(TestCase $test, CompteUtilisateur $auteur, array $observations, string $source = 'INS'): TestResponse
{
    $test->actingAs($auteur);

    return $test->postJson('/api/v1/pigrb/jeux-donnees', [
        'source_code' => $source, 'libelle' => 'Jeu fictif '.uniqid(), 'observations' => $observations,
    ]);
}

function actionJeu(TestCase $test, CompteUtilisateur $acteur, string $uuid, string $action, ?string $motif = null): TestResponse
{
    $test->actingAs($acteur);
    $version = JeuDonnees::query()->where('uuid', $uuid)->value('version');

    return $test->postJson("/api/v1/pigrb/jeux-donnees/{$uuid}/transitions", array_filter(['action' => $action, 'motif' => $motif]),
        ['If-Match' => '"'.$version.'"']);
}

/** Jeu saisi par un agent de saisie et validé par un analyste. */
function jeuValide(TestCase $test, array $observations, string $source = 'INS'): string
{
    $saisie = compteAvecRole('PIGRB_ANALYSTE', 'DEAMB');
    $uuid = creerJeu($test, $saisie, $observations, $source)->assertCreated()->json('uuid');
    actionJeu($test, $saisie, $uuid, 'soumettre')->assertOk();
    actionJeu($test, compteAvecRole('PIGRB_ANALYSTE', 'DEAMB'), $uuid, 'valider')->assertOk();

    return $uuid;
}

function obs(string $variable, string $periode, string|float $valeur, string $nature = 'REALISATION'): array
{
    return ['variable' => $variable, 'periode' => $periode, 'valeur' => $valeur, 'nature' => $nature];
}

it('publie le catalogue provisoire des variables et des sources', function () {
    $this->actingAs(compteAvecRole('PIGRB_LECTEUR', 'DEAMB'));
    $catalogue = $this->getJson('/api/v1/pigrb/donnees/catalogue')->assertOk();

    expect($catalogue->json('variables'))->toHaveCount(12)
        ->and($catalogue->json('variables.0.code'))->toBe('PIB_NOMINAL')
        ->and($catalogue->json('variables.0.unite_libelle'))->toBe('Mds CDF')
        ->and($catalogue->json('sources'))->toHaveCount(7)
        ->and($catalogue->json('peut_saisir'))->toBeFalse();
});

it('fait saisir un jeu par son auteur, brouillon invisible des autres, sous If-Match', function () {
    $saisie = compteAvecRole('PIGRB_ANALYSTE', 'DEAMB');
    $cree = creerJeu($this, $saisie, [obs('PIB_NOMINAL', '2025', '150 000,5'), obs('pib_reel', '2025', 9000, 'ESTIMATION')])->assertCreated();
    expect($cree->json('reference'))->toBe('JD-2026-0001')
        ->and($cree->json('statut'))->toBe('BROUILLON')
        ->and($cree->json('observations.0.valeur'))->toEqual(150000.5)
        ->and($cree->json('observations.1.nature'))->toBe('ESTIMATION')
        ->and($cree->json('actions'))->toBe(['modifier', 'importer', 'supprimer', 'soumettre']);
    $uuid = $cree->json('uuid');

    creerJeu($this, $saisie, [obs('PIB_NOMINAL', '2025', 1), obs('PIB_NOMINAL', '2025', 2)])
        ->assertUnprocessable()->assertJsonValidationErrors(['observations.1.periode'], 'erreurs');
    creerJeu($this, $saisie, [obs('INCONNUE', '2025', 1), obs('PIB_NOMINAL', '25', 'abc')])
        ->assertUnprocessable()->assertJsonValidationErrors(['observations.0.variable', 'observations.1.periode', 'observations.1.valeur'], 'erreurs');

    $this->actingAs(compteAvecRole('PIGRB_ANALYSTE', 'DEAMB'));
    $this->getJson("/api/v1/pigrb/jeux-donnees/{$uuid}")->assertNotFound();
    expect($this->getJson('/api/v1/pigrb/jeux-donnees')->json('meta.total'))->toBe(0);

    $this->actingAs($saisie);
    $this->patchJson("/api/v1/pigrb/jeux-donnees/{$uuid}", ['libelle' => 'Comptes nationaux fictifs'])->assertStatus(428);
    $this->patchJson("/api/v1/pigrb/jeux-donnees/{$uuid}", ['libelle' => 'Comptes nationaux fictifs', 'observations' => [obs('PIB_NOMINAL', '2024', 140000)]],
        ['If-Match' => '"1"'])->assertOk()->assertJsonPath('libelle', 'Comptes nationaux fictifs')->assertJsonCount(1, 'observations');
});

it('fait valider ou rejeter un jeu par une autre personne, motif exigé pour le rejet', function () {
    $saisie = compteAvecRole('PIGRB_ANALYSTE', 'DEAMB');
    $analyste = compteAvecRole('PIGRB_ANALYSTE', 'DEAMB');
    $vide = creerJeu($this, $saisie, [])->assertCreated()->json('uuid');
    actionJeu($this, $saisie, $vide, 'soumettre')->assertUnprocessable()->assertJsonValidationErrors(['observations'], 'erreurs');

    $uuid = creerJeu($this, $saisie, [obs('DETTE_PUBLIQUE', '2025', 30000)])->json('uuid');
    actionJeu($this, $saisie, $uuid, 'soumettre')->assertOk()->assertJsonPath('statut', 'SOUMIS');
    actionJeu($this, $saisie, $uuid, 'valider')->assertForbidden();
    actionJeu($this, $analyste, $uuid, 'rejeter')->assertUnprocessable()->assertJsonValidationErrors(['motif'], 'erreurs');
    actionJeu($this, $analyste, $uuid, 'rejeter', 'Source à préciser (fictif).')->assertOk()
        ->assertJsonPath('statut', 'REJETE')->assertJsonPath('motif', 'Source à préciser (fictif).');
    actionJeu($this, $saisie, $uuid, 'reprendre')->assertOk()->assertJsonPath('statut', 'BROUILLON');
    actionJeu($this, $saisie, $uuid, 'soumettre')->assertOk();
    $r = actionJeu($this, $analyste, $uuid, 'valider')->assertOk();
    expect($r->json('statut'))->toBe('VALIDE')
        ->and($r->json('actions'))->toBe([])
        ->and(array_column($r->json('historique'), 'action'))->toBe(['valider', 'soumettre', 'reprendre', 'rejeter', 'soumettre', 'creer'])
        ->and(EvenementAudit::query()->where('action', 'pigrb.donnees.valider')->count())->toBe(1);

    $this->actingAs($saisie);
    $this->patchJson("/api/v1/pigrb/jeux-donnees/{$uuid}", ['libelle' => 'Autre libellé'], ['If-Match' => '"'.$r->json('version').'"'])->assertConflict();
});

it('importe un fichier CSV ou Excel avec un rapport des lignes rejetées', function () {
    $saisie = compteAvecRole('PIGRB_ANALYSTE', 'DEAMB');
    $uuid = creerJeu($this, $saisie, [obs('PIB_NOMINAL', '2025', 1)])->json('uuid');
    $csv = "\u{FEFF}Variable;Période;Valeur;Nature;Commentaire\n"
        ."PIB_NOMINAL;2025;150 000,5;Réalisation;Révisé\n"
        ."PIB_NOMINAL;2024;140000;;\n"
        ."TAUX_INCONNU;2025;12;;\n"
        ."IPC_MOYEN;2025-T5;101;;\n"
        ."PIB_NOMINAL;2024;141000;;\n"
        .";;;;\n";
    $r = $this->post("/api/v1/pigrb/jeux-donnees/{$uuid}/import", ['fichier' => UploadedFile::fake()->createWithContent('comptes.csv', $csv)],
        ['If-Match' => '"1"', 'Accept' => 'application/json'])->assertOk();

    expect($r->json('mode'))->toBe('IMPORT')
        ->and($r->json('import.lignes_lues'))->toBe(5)
        ->and($r->json('import.lignes_acceptees'))->toBe(2)
        ->and($r->json('import.lignes_rejetees'))->toBe(3)
        ->and($r->json('import.erreurs.0'))->toBe(['ligne' => 4, 'message' => 'Variable inconnue du catalogue : « TAUX_INCONNU ».'])
        ->and($r->json('import.erreurs.2.message'))->toContain('ligne 3')
        ->and($r->json('observations'))->toHaveCount(2)
        ->and($r->json('observations.1.valeur'))->toEqual(150000.5);

    $xlsx = Classeur::xlsx('Données', ['variable', 'periode', 'valeur'], [['DETTE_PUBLIQUE', '2025', '31000'], ['RECETTES_TOTALES', '2025', '18000']]);
    $r = $this->post("/api/v1/pigrb/jeux-donnees/{$uuid}/import", ['fichier' => UploadedFile::fake()->createWithContent('tofe.xlsx', $xlsx), 'remplacer' => '1'],
        ['If-Match' => '"'.$r->json('version').'"', 'Accept' => 'application/json'])->assertOk();
    expect($r->json('observations'))->toHaveCount(2)
        ->and($r->json('import.lignes_acceptees'))->toBe(2);

    $this->post("/api/v1/pigrb/jeux-donnees/{$uuid}/import", ['fichier' => UploadedFile::fake()->createWithContent('x.csv', "a;b\n1;2\n")],
        ['If-Match' => '"'.$r->json('version').'"', 'Accept' => 'application/json'])->assertUnprocessable()->assertJsonValidationErrors(['fichier'], 'erreurs');
});

it('retient d\'office une valeur unique et fait arbitrer les sources divergentes', function () {
    jeuValide($this, [obs('PIB_NOMINAL', '2025', 150000), obs('PIB_NOMINAL', '2024', 140000)], 'INS');
    jeuValide($this, [obs('PIB_NOMINAL', '2025', 152000), obs('PIB_NOMINAL', '2024', 140000)], 'FMI');

    $this->actingAs(compteAvecRole('PIGRB_LECTEUR', 'DEAMB'));
    $tableau = $this->getJson('/api/v1/pigrb/donnees?debut=2024&fin=2025')->assertOk();
    expect($tableau->json('periodes'))->toBe(['2024', '2025'])
        ->and($tableau->json('lignes.0.cellules.0'))->toMatchArray(['statut' => 'UNIQUE', 'valeur' => 140000, 'nombre_sources' => 2])
        ->and($tableau->json('lignes.0.cellules.1'))->toMatchArray(['statut' => 'A_ARBITRER', 'valeur' => null])
        ->and($tableau->json('lignes.1.cellules.1.statut'))->toBe('AUCUNE')
        ->and($tableau->json('a_arbitrer'))->toBe(1)
        ->and($tableau->json('peut_arbitrer'))->toBeFalse();

    $cellule = $this->getJson('/api/v1/pigrb/donnees/PIB_NOMINAL/2025')->assertOk();
    expect($cellule->json('candidates'))->toHaveCount(2);
    $fmi = collect($cellule->json('candidates'))->firstWhere('source.code', 'FMI')['uuid'];
    $this->putJson('/api/v1/pigrb/donnees/PIB_NOMINAL/2025/arbitrage', ['observation_uuid' => $fmi, 'justification' => 'Retenu'])->assertForbidden();

    $this->actingAs(compteAvecRole('PIGRB_SUPERVISEUR', 'DEAMB'));
    $this->putJson('/api/v1/pigrb/donnees/PIB_NOMINAL/2025/arbitrage', ['observation_uuid' => $fmi])
        ->assertUnprocessable()->assertJsonValidationErrors(['justification'], 'erreurs');
    $r = $this->putJson('/api/v1/pigrb/donnees/PIB_NOMINAL/2025/arbitrage', ['observation_uuid' => $fmi, 'justification' => 'Série révisée la plus récente (fictif).'])->assertOk();
    expect($r->json('statut'))->toBe('ARBITREE')
        ->and($r->json('retenue.valeur'))->toEqual(152000)
        ->and($r->json('arbitrage.justification'))->toBe('Série révisée la plus récente (fictif).')
        ->and(EvenementAudit::query()->where('action', 'pigrb.donnees.arbitrer')->count())->toBe(1);
});

it('calcule les indicateurs dérivés, ou dit pourquoi ils ne le sont pas', function () {
    jeuValide($this, [
        obs('PIB_NOMINAL', '2025', 150000), obs('PIB_REEL', '2024', 10000), obs('PIB_REEL', '2025', 10650),
        obs('DETTE_PUBLIQUE', '2025', 30000), obs('SOLDE_BUDGETAIRE', '2025', -3000), obs('IPC_MOYEN', '2025', 120),
    ]);

    $this->actingAs(compteAvecRole('PIGRB_LECTEUR', 'DEAMB'));
    $r = $this->getJson('/api/v1/pigrb/indicateurs?debut=2025&fin=2025')->assertOk();
    $valeurs = $r->json('annees.0.valeurs');
    expect($r->json('indicateurs'))->toHaveCount(7)
        ->and($valeurs['croissance_reelle'])->toMatchArray(['valeur' => 6.5, 'statut' => 'CALCULE'])
        ->and($valeurs['dette_pib']['valeur'])->toEqual(20)
        ->and($valeurs['solde_pib']['valeur'])->toEqual(-2)
        ->and($valeurs['inflation_moyenne'])->toMatchArray(['valeur' => null, 'statut' => 'NON_CALCULABLE'])
        ->and($valeurs['inflation_moyenne']['raison'])->toContain('2024 : aucune donnée validée')
        ->and($valeurs['recettes_pib']['raison'])->toContain('Recettes publiques totales 2025');
});

it('prévient les validateurs d\'un jeu soumis et l\'auteur de son rejet', function () {
    $saisie = compteAvecRole('PIGRB_ANALYSTE', 'DEAMB');
    $analyste = compteAvecRole('PIGRB_ANALYSTE', 'DEAMB');
    $uuid = creerJeu($this, $saisie, [obs('PIB_NOMINAL', '2025', '100000')])->assertCreated()->json('uuid');
    actionJeu($this, $saisie, $uuid, 'soumettre')->assertOk();
    $reference = JeuDonnees::query()->where('uuid', $uuid)->value('reference');

    expect(Notification::query()->where('compte_id', $analyste->id)->pluck('titre')->all())->toBe(["Jeu de données {$reference} à valider"])
        ->and(Notification::query()->where('compte_id', $saisie->id)->exists())->toBeFalse();
    actionJeu($this, $analyste, $uuid, 'rejeter', 'Source fictive à confirmer')->assertOk();
    expect(Notification::query()->where('compte_id', $saisie->id)->where('type', 'tache.corriger')->pluck('titre')->all())->toBe(["Jeu de données {$reference} rejeté"]);
});
