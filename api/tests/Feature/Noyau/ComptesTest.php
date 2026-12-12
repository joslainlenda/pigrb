<?php

use App\Modules\Noyau\Enums\StatutCompte;
use App\Modules\Noyau\Models\EvenementAudit;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Mail;

beforeEach(fn () => Mail::fake());

it('refuse l\'accès sans la permission requise', function () {
    $this->actingAs(compteAvecRole('CHEF_DIVISION'));

    $this->getJson('/api/v1/noyau/comptes')->assertForbidden()->assertJsonPath('status', 403);
    $this->postJson('/api/v1/noyau/comptes', ['agent_uuid' => creerAgent()->uuid])->assertForbidden();
});

it('ne liste que les comptes du périmètre', function () {
    $gestionnaire = compteAvecRole('GEST_UTILISATEURS', 'DIV-RB');
    $dedans = creerCompte(creerAgent('BUR-RB-SPEC'));
    $dehors = creerCompte(creerAgent('BUR-SR-PRIM'));
    $this->actingAs($gestionnaire);

    $reponse = $this->getJson('/api/v1/noyau/comptes?par_page=10')->assertOk();

    expect(collect($reponse->json('donnees'))->pluck('uuid')->all())
        ->toContain($dedans->uuid, $gestionnaire->uuid)->not->toContain($dehors->uuid)
        ->and($reponse->json('meta'))->toBe(['page' => 1, 'par_page' => 10, 'total' => 2]);

    $this->getJson("/api/v1/noyau/comptes/{$dehors->uuid}")->assertNotFound();
});

it('crée le compte d\'un agent actif, au statut EN_ATTENTE_ACTIVATION, avec ses rôles', function () {
    $this->actingAs(compteAvecRole('ADMIN_GENERAL'));
    $agent = creerAgent('BUR-AMB-FIN', 'ATA1', ['matricule' => '765432']);

    $reponse = $this->postJson('/api/v1/noyau/comptes', [
        'agent_uuid' => $agent->uuid,
        'attributions' => [['role_code' => 'GEST_AGENTS', 'perimetre_uuid' => structure('DIV-AMB')->uuid, 'date_debut' => now('Africa/Kinshasa')->toDateString()]],
    ])->assertCreated();

    expect($reponse->json('identifiant'))->toBe('765432')
        ->and($reponse->json('statut'))->toBe('EN_ATTENTE_ACTIVATION')
        ->and($reponse->json('agent.a_un_compte'))->toBeTrue()
        ->and($reponse->json('attributions_en_cours.0.role'))->toBe('GEST_AGENTS')
        ->and($reponse->json('attributions_en_cours.0.perimetre.code'))->toBe('DIV-AMB');
});

it('donne un identifiant NU- à un agent sans matricule', function () {
    $this->actingAs(compteAvecRole('ADMIN_GENERAL'));
    $agent = creerAgent('BUR-AMB-FIN', 'AA1', ['matricule' => null, 'matricule_statut' => 'NON_ATTRIBUE']);

    $this->postJson('/api/v1/noyau/comptes', ['agent_uuid' => $agent->uuid])
        ->assertCreated()
        ->assertJsonPath('identifiant', 'NU-'.str_pad((string) $agent->id, 6, '0', STR_PAD_LEFT))
        ->assertJsonPath('agent.matricule', null);
});

it('refuse un deuxième compte ou un agent inactif (409)', function () {
    $this->actingAs(compteAvecRole('ADMIN_GENERAL'));
    $avecCompte = creerCompte()->agent;
    $inactif = creerAgent('BUR-RB-MACRO', 'ATA1', ['statut' => 'INACTIF']);

    $this->postJson('/api/v1/noyau/comptes', ['agent_uuid' => $avecCompte->uuid])->assertConflict();
    $this->postJson('/api/v1/noyau/comptes', ['agent_uuid' => $inactif->uuid])->assertConflict();
});

it('n\'agit jamais sur son propre compte', function () {
    $moi = compteAvecRole('ADMIN_GENERAL');
    $this->actingAs($moi);

    $this->postJson("/api/v1/noyau/comptes/{$moi->uuid}/actions", ['action' => 'desactiver', 'motif' => 'Essai'])
        ->assertForbidden();
});

it('exige un motif pour toute action', function () {
    $this->actingAs(compteAvecRole('ADMIN_GENERAL'));

    $this->postJson('/api/v1/noyau/comptes/'.creerCompte()->uuid.'/actions', ['action' => 'desactiver'])
        ->assertUnprocessable()
        ->assertJsonValidationErrorFor('motif', 'erreurs');
});

it('désactive, réactive puis révoque un compte, et journalise chaque action', function () {
    $this->actingAs(compteAvecRole('ADMIN_GENERAL'));
    $cible = creerCompte();
    attribuer($cible, 'GEST_AGENTS', 'DIV-RB');
    $url = "/api/v1/noyau/comptes/{$cible->uuid}/actions";

    $this->postJson($url, ['action' => 'desactiver', 'motif' => 'Congé long'])->assertOk()->assertJsonPath('statut', 'DESACTIVE');
    $this->postJson($url, ['action' => 'desactiver', 'motif' => 'Encore'])->assertConflict();
    $this->postJson($url, ['action' => 'activer', 'motif' => 'Retour'])->assertOk()->assertJsonPath('statut', 'ACTIF');
    $this->postJson($url, ['action' => 'revoquer', 'motif' => 'Départ'])->assertOk()
        ->assertJsonPath('statut', 'REVOQUE')
        ->assertJsonPath('attributions_en_cours', []);
    $this->postJson($url, ['action' => 'activer', 'motif' => 'Retour'])->assertConflict();

    $this->getJson('/api/v1/noyau/audit/evenements?objet_uuid='.$cible->uuid)
        ->assertOk()
        ->assertJsonPath('meta.total', 3)
        ->assertJsonPath('donnees.0.action', 'noyau.compte.revoquer')
        ->assertJsonPath('donnees.0.apres', ['motif' => 'Départ', 'statut' => 'REVOQUE']);
});

it('déverrouille un compte lors d\'une réinitialisation', function () {
    $this->actingAs(compteAvecRole('ADMIN_GENERAL'));
    $cible = creerCompte();
    $cible->update(['verrouille_jusqu_au' => now()->addMinutes(10)]);

    $this->postJson("/api/v1/noyau/comptes/{$cible->uuid}/actions", ['action' => 'reinitialiser', 'motif' => 'Verrouillé'])
        ->assertOk()->assertJsonPath('statut', 'ACTIF');

    expect($cible->refresh()->estVerrouille())->toBeFalse();
});

it('liste l\'historique de connexion d\'un compte', function () {
    $cible = creerCompte();
    $this->postJson('/api/v1/noyau/auth/connexion', ['identifiant' => $cible->identifiant, 'mot_de_passe' => 'Faux']);
    $this->postJson('/api/v1/noyau/auth/connexion', ['identifiant' => $cible->identifiant, 'mot_de_passe' => MOT_DE_PASSE_TEST]);
    $this->postJson('/api/v1/noyau/auth/deconnexion');

    $this->actingAs(compteAvecRole('ADMIN_GENERAL'));
    $this->getJson("/api/v1/noyau/comptes/{$cible->uuid}/connexions")
        ->assertOk()
        ->assertJsonPath('meta.total', 2)
        ->assertJsonPath('donnees.0.resultat', 'SUCCES')
        ->assertJsonPath('donnees.1.resultat', 'ECHEC');
});

it('renvoie 404 pour un uuid mal formé', function () {
    $this->actingAs(compteAvecRole('ADMIN_GENERAL'));

    $this->getJson('/api/v1/noyau/comptes/pas-un-uuid')->assertNotFound();
});

it('compte au plus un compte non révoqué par agent', function () {
    $agent = creerAgent();
    creerCompte($agent, StatutCompte::Revoque);

    expect(creerCompte($agent)->statut)->toBe(StatutCompte::Actif);
    creerCompte($agent);
})->throws(UniqueConstraintViolationException::class);

it('remet le lien d\'activation en code QR, même à un agent sans courriel, et le journalise', function () {
    $this->actingAs(compteAvecRole('ADMIN_GENERAL'));
    $agent = creerAgent('BUR-AMB-FIN', 'ATA1', ['email' => null]);

    $reponse = $this->postJson('/api/v1/noyau/comptes', ['agent_uuid' => $agent->uuid])->assertCreated();

    $lien = $reponse->json('lien_activation');
    expect($lien['url'])->toContain('/activation?jeton=')
        ->and($lien['qr_code'])->toStartWith('data:image/svg+xml;base64,')
        ->and(base64_decode(substr($lien['qr_code'], 26)))->toContain('<svg')
        ->and($lien['envoye_par_courriel'])->toBeFalse()
        ->and(EvenementAudit::query()->where('action', 'noyau.compte.lien_qr')->count())->toBe(1);
    Mail::assertNothingSent();

    // Le lien remis fonctionne : il active le compte.
    $jeton = explode('jeton=', $lien['url'])[1];
    auth()->forgetGuards();
    $this->postJson('/api/v1/noyau/auth/activation', ['jeton' => $jeton, 'mot_de_passe' => 'Fictif-Secret-2026'])
        ->assertSuccessful();
});

it('remet un nouveau code QR à la réinitialisation, l\'ancien lien ne valant plus', function () {
    $this->actingAs(compteAvecRole('ADMIN_GENERAL'));
    $cible = creerCompte();

    $premier = $this->postJson("/api/v1/noyau/comptes/{$cible->uuid}/actions", ['action' => 'reinitialiser', 'motif' => 'Oubli'])
        ->assertOk()->json('lien_activation');
    $second = $this->postJson("/api/v1/noyau/comptes/{$cible->uuid}/actions", ['action' => 'reinitialiser', 'motif' => 'Oubli'])
        ->assertOk()->json('lien_activation');

    expect($second['url'])->not->toBe($premier['url'])
        ->and($second['envoye_par_courriel'])->toBe($cible->agent->email !== null);
    $this->postJson("/api/v1/noyau/comptes/{$cible->uuid}/actions", ['action' => 'desactiver', 'motif' => 'Départ'])
        ->assertOk()->assertJsonMissingPath('lien_activation');
});
