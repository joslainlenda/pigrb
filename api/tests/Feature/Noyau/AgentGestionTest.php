<?php

use App\Modules\Noyau\Enums\StatutCompte;
use App\Modules\Noyau\Models\Agent;
use App\Modules\Noyau\Models\AgentElementRemuneration;
use App\Modules\Noyau\Models\Document;
use App\Modules\Noyau\Models\EvenementAudit;
use App\Modules\Noyau\Support\Dates;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

const AGENTS = '/api/v1/noyau/agents';

/** Corps AgentSaisie fictif, tiré de la saisie du formulaire public. */
function saisieAgent(array $remplacements = []): array
{
    $saisie = Arr::only(saisieDemande(), ['identite', 'administratif', 'formation', 'position']);
    foreach ($remplacements as $chemin => $valeur) {
        data_set($saisie, $chemin, $valeur);
    }

    return $saisie;
}

function modifier(TestCase $test, Agent $agent, array $corps, ?string $version = null): TestResponse
{
    return $test->patchJson(AGENTS."/{$agent->uuid}", $corps, ['If-Match' => '"'.($version ?? $agent->refresh()->version).'"']);
}

it('enregistre un agent saisi par la RH, avec son affectation et son arrêté de transfert', function () {
    $this->actingAs(compteAvecRole('GEST_AGENTS'));
    $reponse = $this->postJson(AGENTS, saisieAgent([
        'administratif.date_commission_affectation' => '2024-05-02',
        'position.reference_arrete_transfert' => 'ARR/TR/0001/2024',
    ]))->assertCreated()->assertHeader('ETag', '"1"');

    expect($reponse->json('administratif.matricule'))->toBe('1 234 567')
        ->and($reponse->json('formation.niveau_etudes_code'))->toBe('LICENCE')
        ->and($reponse->json('position.position_administrative_code'))->toBe('ACTIVITE')
        ->and($reponse->json('affectation_en_cours.structure.code'))->toBe('BUR-RB-MACRO')
        ->and($reponse->json('affectation_en_cours.date_debut'))->toBe('2024-05-02')
        ->and($reponse->json('famille.nombre_enfants'))->toBe(0)
        ->and($reponse->json('comptes_bancaires'))->toBe([]);

    $this->getJson(AGENTS."/{$reponse->json('uuid')}/transferts")->assertOk()
        ->assertJsonPath('0.reference_arrete', 'ARR/TR/0001/2024');
    $this->postJson(AGENTS, saisieAgent())->assertConflict();
    $this->postJson(AGENTS, saisieAgent(['administratif.matricule' => '7 777 777', 'identite.nom' => 'X1']))
        ->assertUnprocessable()->assertJsonValidationErrors(['identite.nom'], 'erreurs');
});

it('limite la saisie au périmètre et réserve les données sensibles', function () {
    $this->actingAs(compteAvecRole('GEST_AGENTS', 'DIV-SR'));
    $this->postJson(AGENTS, saisieAgent())->assertForbidden();

    $agent = creerAgent('BUR-SR-PRIM');
    $this->getJson(AGENTS."/{$agent->uuid}")->assertOk()->assertJsonStructure(['famille', 'remuneration', 'comptes_bancaires']);

    $this->actingAs(compteAvecRole('CHEF_DIVISION', 'DIV-SR'));
    $fiche = $this->getJson(AGENTS."/{$agent->uuid}")->assertOk()->json();
    expect($fiche)->not->toHaveKeys(['famille', 'remuneration', 'comptes_bancaires']);
    $this->getJson(AGENTS."/{$agent->uuid}/famille")->assertForbidden();
    modifier($this, $agent, ['formation' => ['niveau_etudes_code' => 'MASTER']])->assertForbidden();
});

it('modifie les blocs envoyés sous verrou optimiste, sans toucher à l\'affectation', function () {
    $this->actingAs(compteAvecRole('GEST_AGENTS'));
    $agent = creerAgent('BUR-RB-MACRO', 'ATA2', ['matricule' => '2468101']);
    $version = (string) $agent->refresh()->version;

    $this->patchJson(AGENTS."/{$agent->uuid}", ['formation' => ['niveau_etudes_code' => 'MASTER']])->assertStatus(428);
    modifier($this, $agent, ['formation' => ['niveau_etudes_code' => 'MASTER', 'domaine_etudes' => 'Statistique']], $version)
        ->assertOk()
        ->assertJsonPath('formation.niveau_etudes_code', 'MASTER')
        ->assertJsonPath('formation.domaine_etudes', 'Statistique')
        ->assertJsonPath('administratif.matricule', '2 468 101');
    modifier($this, $agent, ['formation' => ['niveau_etudes_code' => 'D6']], $version)->assertStatus(412);
    modifier($this, $agent, ['administratif' => [...saisieAgent()['administratif'], 'matricule' => '2468101']])
        ->assertUnprocessable()->assertJsonValidationErrors(['administratif.bureau_uuid'], 'erreurs');

    $autre = creerAgent('BUR-RB-MACRO', 'ATA1', ['matricule' => '1357913']);
    $administratif = Arr::except(saisieAgent()['administratif'], 'bureau_uuid');
    modifier($this, $agent, ['administratif' => [...$administratif, 'matricule' => '1 357 913']])->assertConflict();
    modifier($this, $agent, ['administratif' => [...$administratif, 'matricule' => '2468101', 'grade_actuel_code' => 'ATA1']])
        ->assertOk()->assertJsonPath('grade', 'ATA1');
    expect(EvenementAudit::query()->where('action', 'noyau.agent.modifier')->count())->toBe(2)
        ->and($autre->refresh()->matricule)->toBe('1357913');
});

it('désactive les comptes de l\'agent qui quitte la DEAMB', function () {
    $this->actingAs(compteAvecRole('GEST_AGENTS'));
    $agent = creerAgent();
    $compte = creerCompte($agent);

    $this->putJson(AGENTS."/{$agent->uuid}/statut", ['statut' => 'RETRAITE', 'date_statut' => '2099-01-01'])
        ->assertUnprocessable();
    $this->putJson(AGENTS."/{$agent->uuid}/statut", ['statut' => 'RETRAITE', 'date_statut' => '2026-11-30', 'motif' => 'Départ à la retraite'])
        ->assertOk()->assertJsonPath('statut', 'RETRAITE')->assertJsonPath('statut_date', '2026-11-30');

    expect($compte->refresh()->statut)->toBe(StatutCompte::Desactive);
});

it('enchaîne les affectations en closant la précédente la veille', function () {
    $this->actingAs(compteAvecRole('GEST_AGENTS'));
    $agent = creerAgent('BUR-RB-MACRO');
    $debut = $agent->affectationEnCours->date_debut->toDateString();

    $this->postJson(AGENTS."/{$agent->uuid}/affectations", ['structure_uuid' => structure('BUR-SR-SEC')->uuid, 'date_debut' => $debut])
        ->assertUnprocessable()->assertJsonValidationErrors(['date_debut'], 'erreurs');
    $this->postJson(AGENTS."/{$agent->uuid}/affectations", [
        'structure_uuid' => structure('BUR-SR-SEC')->uuid, 'date_debut' => '2026-10-01', 'reference_commission' => 'COM/0099/2026',
    ])->assertCreated()->assertJsonPath('structure.code', 'BUR-SR-SEC');

    $historique = $this->getJson(AGENTS."/{$agent->uuid}/affectations")->assertOk()->json();
    expect($historique)->toHaveCount(2)
        ->and($historique[0]['date_fin'])->toBeNull()
        ->and($historique[1]['date_fin'])->toBe('2026-09-30');
});

it('remplace la situation familiale sous verrou et contrôle sa cohérence', function () {
    $this->actingAs(compteAvecRole('GEST_AGENTS'));
    $agent = creerAgent();
    $etag = $this->getJson(AGENTS."/{$agent->uuid}/famille")->assertOk()->headers->get('ETag');

    $this->putJson(AGENTS."/{$agent->uuid}/famille", ['etat_civil_code' => 'MARIE', 'nombre_enfants' => 0], ['If-Match' => $etag])
        ->assertUnprocessable()->assertJsonValidationErrors(['nom_conjoint'], 'erreurs');
    $this->putJson(AGENTS."/{$agent->uuid}/famille", [
        'etat_civil_code' => 'MARIE', 'nom_conjoint' => 'MWAMBA Esther', 'contact_famille' => '0812345678', 'nombre_enfants' => 2,
        'enfants' => [['nom_complet' => 'MWAMBA Daniel', 'date_naissance' => '2015-04-01'], ['nom_complet' => 'MWAMBA Ruth']],
    ], ['If-Match' => $etag])
        ->assertOk()
        ->assertJsonPath('contact_famille', '+243 812 345 678')
        ->assertJsonCount(2, 'enfants');
    $this->putJson(AGENTS."/{$agent->uuid}/famille", ['etat_civil_code' => 'CELIBATAIRE', 'nombre_enfants' => 0], ['If-Match' => $etag])
        ->assertStatus(412);
});

it('historise les éléments de rémunération perçus', function () {
    $this->actingAs(compteAvecRole('GEST_AGENTS'));
    $agent = creerAgent();

    $this->putJson(AGENTS."/{$agent->uuid}/remuneration", [['type_code' => 'PRIME_DIRECTION', 'percu' => true, 'date_effet' => '2026-01-01']])
        ->assertOk();
    $this->putJson(AGENTS."/{$agent->uuid}/remuneration", [['type_code' => 'PRIME_DIRECTION', 'percu' => false, 'date_effet' => '2026-06-01']])
        ->assertOk();
    $elements = collect($this->getJson(AGENTS."/{$agent->uuid}/remuneration")->assertOk()->json())->keyBy('type_code');

    expect($elements)->toHaveCount(5)
        ->and($elements['PRIME_DIRECTION']['percu'])->toBeFalse()
        ->and($elements['PRIME_DIRECTION']['depuis'])->toBe('2026-06-01')
        ->and(AgentElementRemuneration::query()->where('agent_id', $agent->id)->orderBy('date_debut')->pluck('date_fin')->map(fn ($d) => $d?->toDateString())->all())
        ->toBe(['2026-05-31', null]);
    $this->putJson(AGENTS."/{$agent->uuid}/remuneration", [['type_code' => 'INCONNU', 'percu' => true]])->assertUnprocessable();
});

it('gère les comptes bancaires : numéro chiffré, principal unique, affichage en clair journalisé', function () {
    $this->actingAs(compteAvecRole('GEST_AGENTS'));
    $agent = creerAgent();
    $autre = creerAgent();

    $premier = $this->postJson(AGENTS."/{$agent->uuid}/comptes-bancaires", ['banque_code' => 'FBN', 'numero' => '9999 0000 1111 2222', 'principal' => false])
        ->assertCreated()->assertJsonPath('numero_masque', '•••• 2222')->assertJsonPath('principal', true)->json('uuid');
    $second = $this->postJson(AGENTS."/{$agent->uuid}/comptes-bancaires", ['banque_code' => 'FBN', 'numero' => '9999-0000-3333-4444'])
        ->assertCreated()->assertJsonPath('principal', true)->json('uuid');
    $this->postJson(AGENTS."/{$autre->uuid}/comptes-bancaires", ['banque_code' => 'FBN', 'numero' => '9999000011112222'])
        ->assertConflict();

    $this->patchJson(AGENTS."/{$agent->uuid}/comptes-bancaires/{$premier}", ['principal' => true])->assertOk()->assertJsonPath('principal', true);
    $this->patchJson(AGENTS."/{$agent->uuid}/comptes-bancaires/{$second}", ['date_fin' => Dates::aujourdhui()])->assertOk()->assertJsonPath('date_fin', Dates::aujourdhui());

    $comptes = $this->getJson(AGENTS."/{$agent->uuid}/comptes-bancaires")->assertOk()->json();
    expect(collect($comptes)->pluck('principal')->all())->toBe([true, false])
        ->and(json_encode($comptes))->not->toContain('99990000');

    $this->getJson(AGENTS."/{$agent->uuid}/comptes-bancaires/{$premier}")->assertOk()->assertJsonPath('numero', '9999000011112222');
    $evenement = EvenementAudit::query()->where('action', 'noyau.agent.compte_bancaire.afficher')->sole();
    expect(json_encode($evenement->apres))->not->toContain('99990000');
});

it('remplace la photo, gardée en quarantaine, et l\'ouvre au lien signé une fois saine', function () {
    Storage::fake('local');
    $this->actingAs(compteAvecRole('GEST_AGENTS'));
    $agent = creerAgent();

    $this->put(AGENTS."/{$agent->uuid}/photo", ['photo' => UploadedFile::fake()->create('cv.pdf', 10, 'application/pdf')], ['Accept' => 'application/json'])
        ->assertUnprocessable();
    $this->put(AGENTS."/{$agent->uuid}/photo", ['photo' => UploadedFile::fake()->image('photo.jpg', 400, 500)], ['Accept' => 'application/json'])
        ->assertNoContent();

    $uuid = $this->getJson(AGENTS."/{$agent->uuid}")->json('photo_uuid');
    $this->getJson("/api/v1/noyau/documents/{$uuid}/lien")->assertStatus(409);
    Document::query()->where('uuid', $uuid)->update(['statut_analyse' => 'SAIN']);
    $this->getJson("/api/v1/noyau/documents/{$uuid}/lien")->assertOk()->assertJsonStructure(['url', 'expire_le']);
});

it('exporte la liste du périmètre en CSV et en classeur, sans données sensibles', function () {
    $this->actingAs(compteAvecRole('CHEF_DIVISION', 'DIV-RB'));
    creerAgent('BUR-RB-MACRO', 'ATA1', ['nom' => 'ZOLA', 'matricule' => '1122334']);
    creerAgent('BUR-SR-PRIM', 'ATA1', ['nom' => 'HORS']);

    $csv = $this->get(AGENTS.'/export?format=csv')->assertOk()->assertHeader('Content-Type', 'text/csv; charset=UTF-8')->getContent();
    expect($csv)->toStartWith("\u{FEFF}Matricule;Nom")
        ->toContain('"1 122 334";ZOLA')
        ->not->toContain('HORS')
        ->not->toContain('@');

    $xlsx = $this->get(AGENTS.'/export')->assertOk()->getContent();
    expect(substr((string) $xlsx, 0, 2))->toBe('PK')
        ->and(EvenementAudit::query()->where('action', 'noyau.agent.exporter')->count())->toBe(2);

    $this->actingAs(compteAvecRole('GEST_UTILISATEURS'));
    $this->get(AGENTS.'/export', ['Accept' => 'application/json'])->assertForbidden();
});

it('sert sa propre photo pour l\'avatar du menu, seulement une fois saine', function () {
    Storage::fake('local');
    $gestionnaire = compteAvecRole('GEST_AGENTS');
    $this->actingAs($gestionnaire);
    $this->getJson('/api/v1/noyau/auth/moi')->assertOk()->assertJsonPath('photo_url', null);
    $this->get('/api/v1/noyau/auth/moi/photo', ['Accept' => 'application/json'])->assertNotFound();

    $this->put(AGENTS."/{$gestionnaire->agent->uuid}/photo", ['photo' => UploadedFile::fake()->image('photo.jpg', 400, 500)], ['Accept' => 'application/json'])
        ->assertNoContent();
    // En quarantaine : toujours la silhouette par défaut.
    $this->getJson('/api/v1/noyau/auth/moi')->assertJsonPath('photo_url', null);

    $document = $gestionnaire->agent->refresh()->photo;
    $document->update(['statut_analyse' => 'SAIN']);
    $url = $this->getJson('/api/v1/noyau/auth/moi')->json('photo_url');
    expect($url)->toBe("/api/v1/noyau/auth/moi/photo?v={$document->uuid}");
    $this->get($url)->assertOk()->assertHeader('Content-Type', $document->type_mime);
});
