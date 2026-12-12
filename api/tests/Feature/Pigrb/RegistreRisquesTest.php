<?php

use App\Modules\Noyau\Acces\Autorisation;
use App\Modules\Noyau\Models\CompteUtilisateur;
use App\Modules\Noyau\Models\EvenementAudit;
use App\Modules\Noyau\Support\Dates;
use App\Modules\Pigrb\Models\FicheHistorique;
use App\Modules\Pigrb\Models\FicheRisque;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/*
 * Registre des risques budgétaires (PIGRB, étape 5a). Personnes et risques FICTIFS.
 */

const FICHES = '/api/v1/pigrb/fiches';

beforeEach(function () {
    Storage::fake('local');
});

/** @return array<string, mixed> */
function saisieFiche(array $remplacements = []): array
{
    return array_merge([
        'intitule' => 'Baisse fictive des recettes minières',
        'description' => 'Risque fictif de test : une baisse des cours réduirait les recettes attendues.',
        'date_identification' => '2026-11-15',
        'structure_uuid' => structure('BUR-RB-MACRO')->uuid,
        'origine_identification' => 'Veille des cours',
        'famille_code' => 'R1',
        'categorie_code' => 'R1_MATIERES_PREMIERES',
        'nature_origine_code' => 'EXOGENE',
        'nature_mode_code' => 'DIRECT',
        'nature_caractere_code' => 'EXPLICITE',
        'horizon_temporel' => 1,
        'tendance' => 'HAUSSE',
        'facteurs_declencheurs' => 'Ralentissement fictif de la demande mondiale',
        'canaux_transmission' => 'Recettes minières, solde budgétaire',
    ], $remplacements);
}

/** Fiche en brouillon, avec une source en ligne (exigée pour la soumettre) sauf demande contraire. */
function creerFiche(TestCase $test, CompteUtilisateur $auteur, array $remplacements = [], bool $avecSource = true): FicheRisque
{
    $test->actingAs($auteur);
    $uuid = $test->postJson(FICHES, saisieFiche($remplacements))->assertCreated()->json('uuid');
    if ($avecSource) {
        $test->postJson(FICHES."/{$uuid}/sources", ['type' => 'EN_LIGNE', 'institution' => 'Banque centrale (fictif)',
            'url' => 'https://exemple.cd/conjoncture', 'date_consultation' => '2026-11-15'])->assertCreated();
    }

    return FicheRisque::query()->where('uuid', $uuid)->firstOrFail();
}

function transitionFiche(TestCase $test, CompteUtilisateur $acteur, FicheRisque $fiche, string $action, ?string $motif = null): TestResponse
{
    $test->actingAs($acteur);

    return $test->postJson(FICHES."/{$fiche->uuid}/transitions", array_filter(['action' => $action, 'motif' => $motif]),
        ['If-Match' => '"'.$fiche->refresh()->version.'"']);
}

it('fournit la nomenclature à trois niveaux et les natures par axe', function () {
    $this->actingAs(compteAvecRole('PIGRB_LECTEUR', 'DIV-RB'));
    $reponse = $this->getJson('/api/v1/pigrb/nomenclature')->assertOk();

    expect($reponse->json('familles'))->toHaveCount(7)
        ->and($reponse->json('familles.0.code'))->toBe('R1')
        ->and($reponse->json('familles.1.libelle'))->toBe('Risques liés à la dette publique')
        ->and(collect($reponse->json('familles'))->sum(fn ($f) => count($f['categories'])))->toBe(43)
        ->and(array_column($reponse->json('natures.origine'), 'code'))->toBe(['ENDOGENE', 'EXOGENE'])
        ->and(array_column($reponse->json('natures.caractere'), 'code'))->toBe(['EXPLICITE', 'CONTINGENT']);
});

it('refuse le module à qui n\'a aucun rôle PIGRB', function () {
    $this->actingAs(compteAvecRole('GEST_AGENTS'));
    $this->getJson(FICHES)->assertForbidden();
    $this->getJson('/api/v1/pigrb/nomenclature')->assertForbidden();
});

it('crée une fiche en brouillon avec une référence annuelle, l\'historique et le journal', function () {
    $saisie = compteAvecRole('PIGRB_SAISIE', 'DIV-RB');
    $fiche = creerFiche($this, $saisie);
    $annee = substr(Dates::aujourdhui(), 0, 4);

    expect($fiche->reference)->toBe("RB-{$annee}-0001")
        ->and($fiche->statut_circuit->value)->toBe('BROUILLON')
        ->and($fiche->statut_risque->value)->toBe('ACTIF')
        ->and(FicheHistorique::query()->where('fiche_id', $fiche->id)->value('action'))->toBe('creer')
        ->and(EvenementAudit::query()->where('action', 'pigrb.fiche.creer')->count())->toBe(1);

    $this->getJson(FICHES."/{$fiche->uuid}")->assertOk()
        ->assertHeader('ETag', '"1"')
        ->assertJsonPath('famille.code', 'R1')
        ->assertJsonPath('categorie.libelle', 'Cours des matières premières')
        ->assertJsonPath('nature_origine.code', 'EXOGENE')
        ->assertJsonPath('est_auteur', true)
        ->assertJsonPath('actions', ['modifier', 'soumettre']);

    expect(creerFiche($this, $saisie)->reference)->toBe("RB-{$annee}-0002");
});

it('contrôle la cohérence de la classification et des natures côté serveur', function () {
    $this->actingAs(compteAvecRole('PIGRB_SAISIE', 'DIV-RB'));

    $this->postJson(FICHES, saisieFiche(['categorie_code' => 'R2_GARANTIES']))
        ->assertUnprocessable()->assertJsonPath('erreurs.categorie_code.0', 'Cette catégorie n\'appartient pas à la famille choisie.');
    $this->postJson(FICHES, saisieFiche(['nature_mode_code' => 'EXOGENE']))
        ->assertUnprocessable()->assertJsonPath('erreurs.nature_mode_code.0', 'Valeur inconnue pour cet axe.');
    $this->postJson(FICHES, saisieFiche(['horizon_temporel' => 2]))->assertUnprocessable()->assertJsonValidationErrors(['horizon_temporel'], 'erreurs');
    $this->postJson(FICHES, saisieFiche(['date_debut_exposition' => '2026-06-01', 'date_fin_exposition' => '2026-01-01']))
        ->assertUnprocessable()->assertJsonValidationErrors(['date_fin_exposition'], 'erreurs');
    $this->postJson(FICHES, saisieFiche(['statut_risque' => 'CLOTURE']))->assertUnprocessable();
    $this->postJson(FICHES, saisieFiche(['sous_categorie_code' => 'INCONNUE']))->assertUnprocessable();
    // Analyse initiale obligatoire, de longueur libre.
    $this->postJson(FICHES, saisieFiche(['facteurs_declencheurs' => null, 'canaux_transmission' => '']))
        ->assertUnprocessable()->assertJsonValidationErrors(['facteurs_declencheurs', 'canaux_transmission'], 'erreurs');

    expect(FicheRisque::query()->count())->toBe(0);

    $this->postJson(FICHES, saisieFiche(['facteurs_declencheurs' => str_repeat('Facteur fictif. ', 800)]))->assertCreated();
});

it('tient un registre commun à toute la DEAMB, quel que soit le périmètre du rôle', function () {
    $saisie = compteAvecRole('PIGRB_SAISIE', 'DIV-RB');
    $fiche = creerFiche($this, $saisie, ['structure_uuid' => structure('BUR-SSEI-ECO')->uuid]);
    transitionFiche($this, $saisie, $fiche, 'soumettre')->assertOk();

    // Un analyste rattaché à une autre division vérifie la fiche.
    transitionFiche($this, compteAvecRole('PIGRB_ANALYSTE', 'BUR-SSDA-ADMIN'), $fiche, 'valider_technique')
        ->assertOk()->assertJsonPath('statut_circuit', 'VALIDE_TECHNIQUE');
});

it('ne montre un brouillon qu\'à son auteur et filtre le registre', function () {
    $saisie = compteAvecRole('PIGRB_SAISIE', 'DIV-RB');
    $brouillon = creerFiche($this, $saisie);
    $soumise = creerFiche($this, $saisie, ['intitule' => 'Inondations fictives à Kinshasa', 'famille_code' => 'R7',
        'categorie_code' => 'R7_INONDATIONS', 'horizon_temporel' => 3]);
    transitionFiche($this, $saisie, $soumise, 'soumettre')->assertOk();

    $this->actingAs($saisie)->getJson(FICHES)->assertJsonPath('meta.total', 2);

    $this->actingAs(compteAvecRole('PIGRB_LECTEUR', 'DEAMB'));
    $this->getJson(FICHES)->assertJsonPath('meta.total', 1)->assertJsonPath('donnees.0.uuid', $soumise->uuid);
    $this->getJson(FICHES."/{$brouillon->uuid}")->assertNotFound();
    $this->getJson(FICHES.'?famille=R7&horizon=3')->assertJsonPath('meta.total', 1);
    $this->getJson(FICHES.'?q=inondations')->assertJsonPath('meta.total', 1);
    $this->getJson(FICHES.'?famille=R1')->assertJsonPath('meta.total', 0);

    // Registre commun : un lecteur rattaché à une autre division voit aussi la fiche soumise.
    $this->actingAs(compteAvecRole('PIGRB_LECTEUR', 'DIV-SSEI'));
    $this->getJson(FICHES)->assertJsonPath('meta.total', 1);

    // Sans rôle PIGRB, rien.
    $this->actingAs(compteAvecRole('GEST_AGENTS', 'DEAMB'));
    $this->getJson(FICHES)->assertForbidden();
});

it('mène une fiche de la saisie à la clôture en séparant les fonctions', function () {
    $saisie = compteAvecRole('PIGRB_SAISIE', 'DIV-RB');
    $analyste = compteAvecRole('PIGRB_ANALYSTE', 'DIV-RB');
    $superviseur = compteAvecRole('PIGRB_SUPERVISEUR', 'DIV-RB');
    $fiche = creerFiche($this, $saisie);

    // Un brouillon n'est visible que de son auteur.
    transitionFiche($this, $analyste, $fiche, 'valider_technique')->assertNotFound();
    transitionFiche($this, $analyste, $fiche, 'soumettre')->assertNotFound();
    transitionFiche($this, $saisie, $fiche, 'soumettre')->assertOk()->assertJsonPath('statut_circuit', 'SOUMIS')
        ->assertJsonPath('actions', []);

    // Correction demandée, motif obligatoire.
    transitionFiche($this, $analyste, $fiche, 'demander_correction')->assertUnprocessable();
    transitionFiche($this, $analyste, $fiche, 'demander_correction', 'Préciser les canaux de transmission.')
        ->assertOk()->assertJsonPath('statut_circuit', 'A_CORRIGER');

    // L'auteur corrige sous If-Match ; l'historique garde l'ancienne et la nouvelle valeur.
    $this->actingAs($saisie);
    $this->patchJson(FICHES."/{$fiche->uuid}", ['canaux_transmission' => 'Droits et redevances minières'])->assertStatus(428);
    $this->patchJson(FICHES."/{$fiche->uuid}", ['canaux_transmission' => 'Droits et redevances minières'], ['If-Match' => '"1"'])->assertStatus(412);
    $this->patchJson(FICHES."/{$fiche->uuid}", ['canaux_transmission' => 'Droits et redevances minières'],
        ['If-Match' => '"'.$fiche->refresh()->version.'"'])->assertOk()->assertJsonPath('canaux_transmission', 'Droits et redevances minières');
    $modification = FicheHistorique::query()->where('fiche_id', $fiche->id)->where('action', 'modifier')->firstOrFail();
    expect($modification->modifications)->toEqual(['canaux_transmission' => [
        'avant' => 'Recettes minières, solde budgétaire', 'apres' => 'Droits et redevances minières']]);

    transitionFiche($this, $saisie, $fiche, 'soumettre')->assertUnprocessable();
    transitionFiche($this, $saisie, $fiche, 'soumettre', 'Canaux précisés.')->assertOk();

    // L'auteur ne valide pas sa propre fiche.
    attribuer($saisie, 'PIGRB_ANALYSTE', 'DIV-RB');
    app(Autorisation::class)->oublier();
    transitionFiche($this, $saisie, $fiche, 'valider_technique')->assertForbidden();

    transitionFiche($this, $analyste, $fiche, 'valider_technique')->assertOk()->assertJsonPath('statut_circuit', 'VALIDE_TECHNIQUE');

    // La validation finale n'est pas faite par le validateur technique.
    attribuer($analyste, 'PIGRB_SUPERVISEUR', 'DIV-RB');
    app(Autorisation::class)->oublier();
    transitionFiche($this, $analyste, $fiche, 'valider')->assertForbidden();

    transitionFiche($this, $superviseur, $fiche, 'valider')->assertOk()->assertJsonPath('statut_circuit', 'VALIDE')
        ->assertJsonPath('actions', ['cloturer']);

    // Une fiche validée ne se modifie plus.
    $this->actingAs($saisie)->patchJson(FICHES."/{$fiche->uuid}", ['intitule' => 'Autre intitulé fictif'],
        ['If-Match' => '"'.$fiche->refresh()->version.'"'])->assertStatus(409);

    transitionFiche($this, $superviseur, $fiche, 'cloturer')->assertUnprocessable();
    transitionFiche($this, $superviseur, $fiche, 'cloturer', 'Risque éteint (fictif).')->assertOk()
        ->assertJsonPath('statut_circuit', 'CLOTURE')->assertJsonPath('statut_risque', 'CLOTURE');

    $this->actingAs($superviseur);
    expect(array_column($this->getJson(FICHES."/{$fiche->uuid}/historique")->assertOk()->json(), 'action'))
        ->toBe(['cloturer', 'valider', 'valider_technique', 'soumettre', 'modifier', 'demander_correction', 'soumettre', 'creer'])
        ->and(array_column($this->getJson(FICHES."/{$fiche->uuid}/commentaires")->json(), 'type'))
        ->toBe(['DEMANDE_CORRECTION', 'REPONSE', 'CLOTURE'])
        ->and(EvenementAudit::query()->where('action', 'like', 'pigrb.fiche.%')->count())->toBe(8);
});

it('ajoute des sources en ligne, des documents et des imports à une fiche', function () {
    $saisie = compteAvecRole('PIGRB_SAISIE', 'DIV-RB');
    $fiche = creerFiche($this, $saisie, [], false);
    $url = FICHES."/{$fiche->uuid}/sources";

    // Pas de soumission sans source (section « Traçabilité et source » du modèle de la DEAMB).
    transitionFiche($this, $saisie, $fiche, 'soumettre')->assertUnprocessable()->assertJsonValidationErrors(['sources'], 'erreurs');

    $this->postJson($url, ['type' => 'EN_LIGNE', 'institution' => 'Banque centrale (fictif)', 'url' => 'https://exemple.cd/rapport',
        'date_consultation' => Dates::aujourdhui()])->assertCreated()->assertJsonPath('date_consultation', Dates::aujourdhui());
    $this->postJson($url, ['type' => 'EN_LIGNE', 'institution' => 'Banque centrale (fictif)', 'date_consultation' => '2026-11-01'])
        ->assertUnprocessable()->assertJsonValidationErrors(['url'], 'erreurs');
    $this->postJson($url, ['type' => 'EN_LIGNE', 'url' => 'https://exemple.cd/rapport'])
        ->assertUnprocessable()->assertJsonValidationErrors(['institution', 'date_consultation'], 'erreurs');

    $pdf = UploadedFile::fake()->create('note.pdf', 120, 'application/pdf');
    $document = $this->post($url, ['type' => 'DOCUMENT', 'institution' => 'Ministère (fictif)', 'date_consultation' => '2026-11-02', 'date_document' => '2026-10-01',
        'version_document' => 'v2', 'fichier' => $pdf], ['Accept' => 'application/json'])
        ->assertCreated()->assertJsonPath('fichier.statut_analyse', 'EN_ATTENTE');

    $this->post($url, ['type' => 'DOCUMENT', 'institution' => 'Ministère (fictif)', 'date_consultation' => '2026-11-02',
        'fichier' => UploadedFile::fake()->create('photo.png', 10, 'image/png')], ['Accept' => 'application/json'])->assertUnprocessable();
    $this->post($url, ['type' => 'IMPORT', 'institution' => 'INS (fictif)', 'date_consultation' => '2026-11-03', 'fichier' => UploadedFile::fake()->createWithContent('serie.csv', "annee;valeur\n2025;1\n")],
        ['Accept' => 'application/json'])->assertCreated()->assertJsonPath('lignes_lues', null);

    expect($this->getJson($url)->assertOk()->json())->toHaveCount(3);

    // Fichier pas encore analysé : pas de lien.
    $this->getJson($url.'/'.$document->json('uuid').'/lien')->assertStatus(409);

    // Un autre agent de saisie ne touche pas aux sources de la fiche.
    $this->actingAs(compteAvecRole('PIGRB_SAISIE', 'DIV-RB'));
    $this->deleteJson($url.'/'.$document->json('uuid'))->assertNotFound();

    $this->actingAs($saisie)->deleteJson($url.'/'.$document->json('uuid'))->assertNoContent();
    expect($this->getJson($url)->json())->toHaveCount(2);
});

it('laisse les participants commenter une fiche soumise', function () {
    $saisie = compteAvecRole('PIGRB_SAISIE', 'DIV-RB');
    $fiche = creerFiche($this, $saisie);
    transitionFiche($this, $saisie, $fiche, 'soumettre')->assertOk();

    $this->actingAs(compteAvecRole('PIGRB_ANALYSTE', 'DIV-RB'));
    $this->postJson(FICHES."/{$fiche->uuid}/commentaires", ['texte' => 'Source à compléter.'])->assertCreated()
        ->assertJsonPath('type', 'OBSERVATION');

    $this->actingAs(compteAvecRole('PIGRB_LECTEUR', 'DIV-RB'));
    $this->postJson(FICHES."/{$fiche->uuid}/commentaires", ['texte' => 'Avis.'])->assertForbidden();
});

it('rattache par défaut la fiche à la structure d\'affectation de l\'auteur', function () {
    $auteur = compteAvecRole('PIGRB_SAISIE', 'DIV-RB', 'BUR-RB-MACRO');
    $this->actingAs($auteur);

    $saisie = saisieFiche();
    unset($saisie['structure_uuid']);
    $uuid = $this->postJson(FICHES, $saisie)->assertCreated()->json('uuid');
    expect(FicheRisque::query()->where('uuid', $uuid)->firstOrFail()->structure_id)->toBe(structure('BUR-RB-MACRO')->id);

    // Sans affectation en cours, la structure doit être indiquée.
    $auteur->agent->affectationEnCours()->update(['date_fin' => '2026-11-30']);
    $this->postJson(FICHES, $saisie)->assertUnprocessable()->assertJsonValidationErrors(['structure_uuid'], 'erreurs');
});

it('laisse l\'analyste saisir une fiche, que seul un autre analyste vérifie', function () {
    $analyste = compteAvecRole('PIGRB_ANALYSTE', 'DIV-RB');
    $collegue = compteAvecRole('PIGRB_ANALYSTE', 'DIV-RB');
    $fiche = creerFiche($this, $analyste);

    transitionFiche($this, $analyste, $fiche, 'soumettre')->assertOk()->assertJsonPath('statut_circuit', 'SOUMIS')
        ->assertJsonPath('actions', []);
    transitionFiche($this, $analyste, $fiche, 'valider_technique')->assertForbidden();
    transitionFiche($this, $collegue, $fiche, 'valider_technique')->assertOk()->assertJsonPath('statut_circuit', 'VALIDE_TECHNIQUE');
});

it('limite l\'agent de saisie au registre des risques', function () {
    $this->actingAs(compteAvecRole('PIGRB_SAISIE', 'DEAMB'));
    $this->getJson(FICHES)->assertOk();
    foreach (['cartographie', 'alertes', 'donnees', 'jeux-donnees', 'simulations', 'passifs', 'drb', 'tableau-de-bord'] as $chemin) {
        $this->getJson("/api/v1/pigrb/{$chemin}")->assertForbidden();
    }

    $this->actingAs(compteAvecRole('PIGRB_LECTEUR', 'DEAMB'));
    $this->getJson('/api/v1/pigrb/cartographie')->assertOk();
    $this->getJson('/api/v1/pigrb/tableau-de-bord')->assertOk();
});
