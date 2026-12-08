<?php

use App\Modules\Noyau\Enums\StatutCompte;
use App\Modules\Noyau\Models\Connexion;

function seConnecter(object $test, string $identifiant, string $motDePasse = MOT_DE_PASSE_TEST)
{
    return $test->postJson('/api/v1/noyau/auth/connexion', ['identifiant' => $identifiant, 'mot_de_passe' => $motDePasse]);
}

it('connecte un compte actif et renvoie la session avec permissions et périmètres', function () {
    $compte = creerCompte(creerAgent('BUR-RB-MACRO', 'ATA1', ['matricule' => '1234567']));
    attribuer($compte, 'CHEF_DIVISION', 'DIV-RB');

    $reponse = seConnecter($this, '1 234 567')->assertOk();

    expect($reponse->json('compte.identifiant'))->toBe('1234567')
        ->and($reponse->json('compte.agent.matricule'))->toBe('1 234 567')
        ->and($reponse->json('compte.attributions_en_cours.0.role'))->toBe('CHEF_DIVISION')
        ->and($reponse->json('modules'))->toBe(['NOYAU'])
        ->and(collect($reponse->json('permissions'))->pluck('code')->all())
        ->toBe(['noyau.agent.consulter', 'noyau.agent.exporter', 'noyau.demande.consulter'])
        ->and($reponse->json('permissions.0.perimetres'))->toHaveCount(5)
        ->toContain(structure('DIV-RB')->uuid, structure('BUR-RB-MODEL')->uuid);

    $this->assertAuthenticatedAs($compte);
    expect($compte->refresh()->derniere_connexion_le)->not->toBeNull()
        ->and(Connexion::query()->sole()->resultat->value)->toBe('SUCCES');

    $this->getJson('/api/v1/noyau/auth/moi')->assertOk()->assertJsonPath('compte.uuid', $compte->uuid);
});

it('répond par le même message quel que soit le motif de l\'échec', function (string $cas) {
    $actif = creerCompte();
    $enAttente = creerCompte(null, StatutCompte::EnAttenteActivation, null);
    $desactive = creerCompte(null, StatutCompte::Desactive);

    [$identifiant, $motDePasse] = match ($cas) {
        'inconnu' => ['9999999', MOT_DE_PASSE_TEST],
        'mauvais mot de passe' => [$actif->identifiant, 'MauvaisMotDePasse1'],
        'en attente' => [$enAttente->identifiant, MOT_DE_PASSE_TEST],
        'désactivé' => [$desactive->identifiant, MOT_DE_PASSE_TEST],
    };

    seConnecter($this, $identifiant, $motDePasse)
        ->assertUnauthorized()
        ->assertHeader('Content-Type', 'application/problem+json')
        ->assertJsonPath('title', 'Identifiant ou mot de passe incorrect')
        ->assertJsonMissingPath('detail');

    $this->assertGuest();
    expect(Connexion::query()->sole()->resultat->value)->toBe('ECHEC');
})->with(['inconnu', 'mauvais mot de passe', 'en attente', 'désactivé']);

it('verrouille le compte 15 minutes après 5 échecs consécutifs', function () {
    $compte = creerCompte();

    foreach (range(1, 5) as $essai) {
        seConnecter($this, $compte->identifiant, 'MauvaisMotDePasse1')->assertUnauthorized();
    }

    // Même avec le bon mot de passe.
    seConnecter($this, $compte->identifiant)->assertStatus(423);
    expect(Connexion::query()->where('resultat', 'VERROUILLE')->count())->toBe(1);

    $this->travel(14)->minutes();
    seConnecter($this, $compte->identifiant)->assertStatus(423);

    $this->travel(2)->minutes();
    seConnecter($this, $compte->identifiant)->assertOk();
    expect($compte->refresh()->echecs_consecutifs)->toBe(0);
});

it('remet le compteur à zéro après une connexion réussie', function () {
    $compte = creerCompte();

    foreach (range(1, 4) as $essai) {
        seConnecter($this, $compte->identifiant, 'MauvaisMotDePasse1');
    }
    seConnecter($this, $compte->identifiant)->assertOk();
    $this->postJson('/api/v1/noyau/auth/deconnexion')->assertNoContent();

    foreach (range(1, 4) as $essai) {
        seConnecter($this, $compte->identifiant, 'MauvaisMotDePasse1');
    }
    seConnecter($this, $compte->identifiant)->assertOk();
});

it('déconnecte et refuse ensuite l\'accès', function () {
    $compte = creerCompte();
    seConnecter($this, $compte->identifiant)->assertOk();

    $this->postJson('/api/v1/noyau/auth/deconnexion')->assertNoContent();
    $this->assertGuest('web');
});

it('ferme la session d\'un compte désactivé entre-temps', function () {
    $compte = creerCompte();
    $this->actingAs($compte);
    $this->getJson('/api/v1/noyau/auth/moi')->assertOk();

    $compte->update(['statut' => StatutCompte::Desactive]);

    $this->getJson('/api/v1/noyau/auth/moi')->assertUnauthorized();
});

it('change le mot de passe après vérification de l\'actuel', function () {
    $compte = creerCompte();
    $this->actingAs($compte);

    $this->putJson('/api/v1/noyau/auth/mot-de-passe', [
        'mot_de_passe_actuel' => 'Faux12345678',
        'nouveau_mot_de_passe' => 'NouveauSecret2027',
    ])->assertUnprocessable()->assertJsonValidationErrorFor('mot_de_passe_actuel', 'erreurs');

    $this->putJson('/api/v1/noyau/auth/mot-de-passe', [
        'mot_de_passe_actuel' => MOT_DE_PASSE_TEST,
        'nouveau_mot_de_passe' => 'court1',
    ])->assertUnprocessable()->assertJsonValidationErrorFor('nouveau_mot_de_passe', 'erreurs');

    $this->putJson('/api/v1/noyau/auth/mot-de-passe', [
        'mot_de_passe_actuel' => MOT_DE_PASSE_TEST,
        'nouveau_mot_de_passe' => 'NouveauSecret2027',
    ])->assertNoContent();

    $this->postJson('/api/v1/noyau/auth/deconnexion');
    seConnecter($this, $compte->identifiant, 'NouveauSecret2027')->assertOk();
});

it('hache les mots de passe en Argon2id', function () {
    expect(creerCompte()->mot_de_passe)->toStartWith('$argon2id$');
});

it('renvoie les erreurs de validation en français, au format problem+json', function () {
    $this->postJson('/api/v1/noyau/auth/connexion', ['identifiant' => '1234567'])
        ->assertUnprocessable()
        ->assertHeader('Content-Type', 'application/problem+json')
        ->assertJsonPath('erreurs.mot_de_passe.0', 'Le champ mot de passe est obligatoire.');
});
