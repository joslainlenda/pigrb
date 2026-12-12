<?php

use App\Modules\Noyau\Models\CompteUtilisateur;
use App\Modules\Noyau\Models\EvenementAudit;
use App\Modules\Pigrb\Models\PassifEventuel;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/*
 * Passifs éventuels (PIGRB, étape 5g) : saisie, exposition attendue, synthèse, appels et
 * extinction. Bénéficiaires et montants FICTIFS.
 */

function saisiePassif(array $remplacements = []): array
{
    return array_replace([
        'intitule' => 'Garantie fictive d\'un emprunt de la Société Fictive d\'Électricité',
        'nature' => 'GARANTIE',
        'description' => 'Garantie souveraine fictive accordée pour un emprunt.',
        'beneficiaire' => 'Société Fictive d\'Électricité',
        'institution' => 'Banque fictive',
        'date_octroi' => '2025-03-01',
        'date_echeance' => '2027-06-30',
        'montant_maximal' => '1 000,5',
        'probabilite_appel' => 20,
        'justification_probabilite' => 'Estimation fictive',
        'periode_reference' => '2025',
    ], $remplacements);
}

function creerPassif(TestCase $test, array $remplacements = [], ?CompteUtilisateur $auteur = null): TestResponse
{
    $test->actingAs($auteur ?? compteAvecRole('PIGRB_ANALYSTE', 'DEAMB'));

    return $test->postJson('/api/v1/pigrb/passifs', saisiePassif($remplacements));
}

function transitionPassif(TestCase $test, string $uuid, array $corps): TestResponse
{
    $version = PassifEventuel::query()->where('uuid', $uuid)->value('version');

    return $test->postJson("/api/v1/pigrb/passifs/{$uuid}/transitions", $corps, ['If-Match' => '"'.$version.'"']);
}

it('publie le catalogue des passifs selon les permissions', function () {
    $this->actingAs(compteAvecRole('PIGRB_LECTEUR', 'DEAMB'));
    $catalogue = $this->getJson('/api/v1/pigrb/passifs/catalogue')->assertOk();
    expect(array_keys($catalogue->json('natures')))->toBe(['GARANTIE', 'PPP', 'CONTENTIEUX', 'ENGAGEMENT_CONDITIONNEL'])
        ->and(array_keys($catalogue->json('statuts')))->toBe(['ACTIF', 'APPELE', 'ETEINT'])
        ->and($catalogue->json('peut_gerer'))->toBeFalse();

    $this->actingAs(compteAvecRole('PIGRB_ANALYSTE', 'DEAMB'));
    expect($this->getJson('/api/v1/pigrb/passifs/catalogue')->json('peut_gerer'))->toBeTrue();

    $this->actingAs(compteAvecRole('PIGRB_LECTEUR', 'DEAMB'));
    $this->postJson('/api/v1/pigrb/passifs', saisiePassif())->assertForbidden();
});

it('enregistre un passif, calcule l\'encours, l\'exposition et sa part du PIB retenu', function () {
    jeuValide($this, [obs('PIB_NOMINAL', '2025', 100000)]);
    $fiche = ficheValidee($this);

    $cree = creerPassif($this, ['fiche_uuid' => $fiche->uuid, 'montant_appele' => '0,5'])->assertCreated();
    expect($cree->json('reference'))->toMatch('/^PE-\d{4}-0001$/')
        ->and($cree->json('statut'))->toBe('ACTIF')
        ->and($cree->json('montant_maximal'))->toEqual(1000.5)
        ->and($cree->json('encours'))->toEqual(1000)
        ->and($cree->json('exposition.valeur'))->toEqual(200)
        ->and($cree->json('pib'))->toEqual(100000)
        ->and($cree->json('exposition_pib.valeur'))->toEqual(0.2)
        ->and($cree->json('fiche.uuid'))->toBe($fiche->uuid)
        ->and($cree->json('historique.0.action'))->toBe('creer')
        ->and($cree->json('actions'))->toBe(['modifier', 'appeler', 'eteindre']);
    $cree->assertHeader('ETag', '"1"');
    expect(EvenementAudit::query()->where('action', 'pigrb.passif.creer')->exists())->toBeTrue();

    // Sans probabilité ni PIB : non calculable avec la raison, jamais zéro.
    $sansProbabilite = creerPassif($this, ['probabilite_appel' => null, 'periode_reference' => '2031'])->assertCreated();
    expect($sansProbabilite->json('exposition.statut'))->toBe('NON_CALCULABLE')
        ->and($sansProbabilite->json('exposition.valeur'))->toBeNull()
        ->and($sansProbabilite->json('exposition.raison'))->toContain('Probabilité')
        ->and($sansProbabilite->json('exposition_pib.statut'))->toBe('NON_CALCULABLE');
});

it('refuse une saisie incohérente', function () {
    creerPassif($this, ['nature' => 'AUTRE', 'montant_maximal' => -1, 'probabilite_appel' => 120,
        'date_echeance' => '2024-01-01', 'periode_reference' => '25'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['nature', 'montant_maximal', 'probabilite_appel', 'date_echeance', 'periode_reference'], 'erreurs');
    creerPassif($this, ['montant_maximal' => 100, 'montant_appele' => 150])
        ->assertUnprocessable()->assertJsonValidationErrors(['montant_appele'], 'erreurs');
    creerPassif($this, ['intitule' => ''])->assertUnprocessable()->assertJsonValidationErrors(['intitule'], 'erreurs');
});

it('modifie un passif sous If-Match, sans toucher au montant appelé', function () {
    $uuid = creerPassif($this)->assertCreated()->json('uuid');

    $this->patchJson("/api/v1/pigrb/passifs/{$uuid}", ['probabilite_appel' => 50])->assertStatus(428);
    $this->patchJson("/api/v1/pigrb/passifs/{$uuid}", ['probabilite_appel' => 50], ['If-Match' => '"9"'])->assertStatus(412);
    $this->patchJson("/api/v1/pigrb/passifs/{$uuid}", ['montant_appele' => 10], ['If-Match' => '"1"'])
        ->assertUnprocessable()->assertJsonValidationErrors(['montant_appele'], 'erreurs');
    $modifie = $this->patchJson("/api/v1/pigrb/passifs/{$uuid}", ['probabilite_appel' => '50', 'description' => 'Texte fictif'],
        ['If-Match' => '"1"'])->assertOk();
    expect($modifie->json('exposition.valeur'))->toEqual(500.25)
        ->and($modifie->json('version'))->toBe(2)
        ->and(EvenementAudit::query()->where('action', 'pigrb.passif.modifier')->exists())->toBeTrue();
});

it('enregistre les appels et l\'extinction, avec commentaire et historique', function () {
    $uuid = creerPassif($this, ['montant_maximal' => 1000])->assertCreated()->json('uuid');

    transitionPassif($this, $uuid, ['action' => 'appeler', 'montant_appele' => 300])
        ->assertUnprocessable()->assertJsonValidationErrors(['commentaire'], 'erreurs');
    transitionPassif($this, $uuid, ['action' => 'appeler', 'montant_appele' => 1200, 'commentaire' => 'Appel fictif'])
        ->assertUnprocessable()->assertJsonValidationErrors(['montant_appele'], 'erreurs');
    $appele = transitionPassif($this, $uuid, ['action' => 'appeler', 'montant_appele' => '300', 'commentaire' => 'Appel fictif partiel'])->assertOk();
    expect($appele->json('statut'))->toBe('APPELE')
        ->and($appele->json('montant_appele'))->toEqual(300)
        ->and($appele->json('exposition.valeur'))->toEqual(140);
    transitionPassif($this, $uuid, ['action' => 'appeler', 'montant_appele' => 200, 'commentaire' => 'Montant en baisse'])
        ->assertUnprocessable()->assertJsonValidationErrors(['montant_appele'], 'erreurs');

    $eteint = transitionPassif($this, $uuid, ['action' => 'eteindre', 'commentaire' => 'Emprunt fictif remboursé'])->assertOk();
    expect($eteint->json('statut'))->toBe('ETEINT')
        ->and($eteint->json('exposition.valeur'))->toEqual(0)
        ->and($eteint->json('actions'))->toBe(['reactiver'])
        ->and($eteint->json('historique.0.action'))->toBe('eteindre');
    $this->patchJson("/api/v1/pigrb/passifs/{$uuid}", ['intitule' => 'Autre'], ['If-Match' => '"'.$eteint->json('version').'"'])
        ->assertStatus(409);
    transitionPassif($this, $uuid, ['action' => 'appeler', 'montant_appele' => 400, 'commentaire' => 'Impossible'])->assertStatus(409);

    $reactive = transitionPassif($this, $uuid, ['action' => 'reactiver', 'commentaire' => 'Extinction saisie par erreur'])->assertOk();
    expect($reactive->json('statut'))->toBe('APPELE')
        ->and($reactive->json('historique'))->toHaveCount(4);
});

it('liste, filtre et fait la synthèse des passifs non éteints', function () {
    creerPassif($this, ['montant_maximal' => 1000, 'probabilite_appel' => 10, 'date_echeance' => now()->addMonths(3)->toDateString()])->assertCreated();
    creerPassif($this, ['nature' => 'CONTENTIEUX', 'intitule' => 'Litige fictif', 'beneficiaire' => 'Entreprise fictive',
        'montant_maximal' => 500, 'probabilite_appel' => null, 'date_octroi' => null, 'date_echeance' => null])->assertCreated();
    $eteint = creerPassif($this, ['nature' => 'PPP', 'montant_maximal' => 800])->assertCreated()->json('uuid');
    transitionPassif($this, $eteint, ['action' => 'eteindre', 'commentaire' => 'Contrat fictif résilié'])->assertOk();

    $this->actingAs(compteAvecRole('PIGRB_LECTEUR', 'DEAMB'));
    $liste = $this->getJson('/api/v1/pigrb/passifs')->assertOk();
    expect($liste->json('meta.total'))->toBe(3)->and($liste->json('peut_gerer'))->toBeFalse();
    expect($this->getJson('/api/v1/pigrb/passifs?nature=CONTENTIEUX')->json('meta.total'))->toBe(1)
        ->and($this->getJson('/api/v1/pigrb/passifs?statut=ETEINT')->json('donnees.0.uuid'))->toBe($eteint)
        ->and($this->getJson('/api/v1/pigrb/passifs?q=litige')->json('meta.total'))->toBe(1);

    $synthese = $this->getJson('/api/v1/pigrb/passifs/synthese')->assertOk();
    expect($synthese->json('total.nombre'))->toBe(2)
        ->and($synthese->json('total.encours'))->toEqual(1500)
        ->and($synthese->json('total.exposition'))->toEqual(100)
        ->and($synthese->json('total.non_calculables'))->toBe(1)
        ->and($synthese->json('eteints'))->toBe(1)
        ->and($synthese->json('echeances_proches'))->toBe(1)
        ->and(collect($synthese->json('natures'))->firstWhere('nature', 'CONTENTIEUX')['non_calculables'])->toBe(1);
});
