<?php

use App\Modules\Noyau\Acces\Autorisation;
use App\Modules\Noyau\Models\AttributionRole;

function aujourdhui(): string
{
    return now('Africa/Kinshasa')->toDateString();
}

/** @return array<string, mixed> */
function saisieAttribution(string $role, string $perimetre = 'DEAMB', array $autres = []): array
{
    return $autres + ['role_code' => $role, 'perimetre_uuid' => structure($perimetre)->uuid, 'date_debut' => aujourdhui()];
}

it('attribue un rôle sur un périmètre et l\'applique à la session du titulaire', function () {
    $this->actingAs(compteAvecRole('GEST_UTILISATEURS'));
    $cible = creerCompte(creerAgent('BUR-SR-SEC'));

    $this->postJson("/api/v1/noyau/comptes/{$cible->uuid}/attributions",
        saisieAttribution('GEST_AGENTS', 'BUR-SR-SEC', ['inclut_sous_structures' => false, 'motif' => 'Renfort']))
        ->assertCreated()
        ->assertJsonPath('role', 'GEST_AGENTS')
        ->assertJsonPath('perimetre.code', 'BUR-SR-SEC')
        ->assertJsonPath('inclut_sous_structures', false)
        ->assertJsonPath('motif', 'Renfort');

    $this->actingAs($cible);
    app(Autorisation::class)->oublier();
    $session = $this->getJson('/api/v1/noyau/auth/moi')->assertOk();
    $agents = collect($session->json('permissions'))->firstWhere('code', 'noyau.agent.gerer');

    expect($agents['perimetres'])->toBe([structure('BUR-SR-SEC')->uuid]);
});

it('interdit de s\'attribuer un rôle à soi-même', function () {
    $moi = compteAvecRole('ADMIN_GENERAL');
    $this->actingAs($moi);

    $this->postJson("/api/v1/noyau/comptes/{$moi->uuid}/attributions", saisieAttribution('AUDITEUR'))
        ->assertForbidden()
        ->assertJsonPath('detail', 'Personne ne peut s\'attribuer un rôle à soi-même.');
});

it('n\'attribue pas hors de son propre périmètre', function () {
    $this->actingAs(compteAvecRole('GEST_UTILISATEURS', 'DIV-RB'));
    $cible = creerCompte(creerAgent('BUR-RB-INST'));

    $this->postJson("/api/v1/noyau/comptes/{$cible->uuid}/attributions", saisieAttribution('CHEF_DIVISION', 'DIV-SR'))
        ->assertForbidden();
    $this->postJson("/api/v1/noyau/comptes/{$cible->uuid}/attributions", saisieAttribution('CHEF_DIVISION', 'DIV-RB'))
        ->assertCreated();
});

it('n\'accorde pas de permission d\'administration qu\'on ne détient pas', function (string $role) {
    $this->actingAs(compteAvecRole('GEST_UTILISATEURS'));
    $cible = creerCompte();

    $this->postJson("/api/v1/noyau/comptes/{$cible->uuid}/attributions", saisieAttribution($role))->assertForbidden();
})->with(['ADMIN_GENERAL', 'ADMIN_TECHNIQUE', 'ADMIN_FONCTIONNEL', 'AUDITEUR']);

it('ne cumule pas le rôle Auditeur avec un rôle de gestion', function () {
    $this->actingAs(compteAvecRole('ADMIN_GENERAL'));
    $gestionnaire = creerCompte();
    attribuer($gestionnaire, 'GEST_AGENTS', 'DIV-RB');
    $auditeur = creerCompte();
    attribuer($auditeur, 'AUDITEUR');

    $this->postJson("/api/v1/noyau/comptes/{$gestionnaire->uuid}/attributions", saisieAttribution('AUDITEUR'))
        ->assertUnprocessable()
        ->assertJsonPath('erreurs.role_code.0', 'Le rôle Auditeur ne se cumule pas avec un rôle de gestion.');
    $this->postJson("/api/v1/noyau/comptes/{$auditeur->uuid}/attributions", saisieAttribution('DCS'))
        ->assertUnprocessable();
});

it('accepte un rôle Auditeur qui commence après la fin du rôle de gestion', function () {
    $this->actingAs(compteAvecRole('ADMIN_GENERAL'));
    $cible = creerCompte();
    attribuer($cible, 'GEST_AGENTS', 'DIV-RB', true, '2026-01-01', now('Africa/Kinshasa')->addDays(9)->toDateString());

    $this->postJson("/api/v1/noyau/comptes/{$cible->uuid}/attributions",
        saisieAttribution('AUDITEUR', 'DEAMB', ['date_debut' => now('Africa/Kinshasa')->addDays(10)->toDateString()]))
        ->assertCreated();
});

it('refuse un doublon, une date de début passée ou une fin avant le début', function () {
    $this->actingAs(compteAvecRole('ADMIN_GENERAL'));
    $cible = creerCompte();
    attribuer($cible, 'GEST_AGENTS', 'DIV-RB');
    $url = "/api/v1/noyau/comptes/{$cible->uuid}/attributions";

    $this->postJson($url, saisieAttribution('GEST_AGENTS', 'DIV-RB'))->assertUnprocessable();
    $this->postJson($url, saisieAttribution('DCS', 'DEAMB', ['date_debut' => '2025-01-01']))
        ->assertUnprocessable()->assertJsonValidationErrorFor('date_debut', 'erreurs');
    $this->postJson($url, saisieAttribution('DCS', 'DEAMB', ['date_fin' => '2025-01-01']))
        ->assertUnprocessable()->assertJsonValidationErrorFor('date_fin', 'erreurs');
});

it('met fin à une attribution, sauf sur son propre compte', function () {
    $moi = compteAvecRole('ADMIN_GENERAL');
    $this->actingAs($moi);
    $cible = creerCompte();
    $attribution = attribuer($cible, 'GEST_AGENTS', 'DIV-RB');
    $veille = now('Africa/Kinshasa')->subDay()->toDateString();

    $this->putJson("/api/v1/noyau/attributions/{$attribution->uuid}/fin", ['date_fin' => $veille, 'motif' => 'Mutation'])
        ->assertOk()
        ->assertJsonPath('date_fin', $veille);
    expect($cible->refresh())->and(AttributionRole::query()->enVigueur(aujourdhui())->where('compte_id', $cible->id)->exists())->toBeFalse();

    $propre = AttributionRole::query()->where('compte_id', $moi->id)->sole();
    $this->putJson("/api/v1/noyau/attributions/{$propre->uuid}/fin", ['date_fin' => $veille, 'motif' => 'Essai'])
        ->assertForbidden();
});

it('retire tout de suite un rôle attribué le jour même, sans toucher aux autres', function () {
    $this->actingAs(compteAvecRole('ADMIN_GENERAL'));
    $cible = creerCompte(creerAgent('DIV-RB'));
    $ancien = attribuer($cible, 'GEST_AGENTS', 'DIV-RB');
    $url = "/api/v1/noyau/comptes/{$cible->uuid}/attributions";
    $uuid = $this->postJson($url, saisieAttribution('CHEF_DIVISION', 'DIV-RB'))->assertCreated()->json('uuid');
    $veille = now('Africa/Kinshasa')->subDay()->toDateString();

    // La date de fin est incluse : finir le jour du début laisserait le rôle actif jusqu'à minuit.
    $this->putJson("/api/v1/noyau/attributions/{$uuid}/fin", ['date_fin' => $veille, 'motif' => 'Erreur de saisie'])
        ->assertOk()->assertJsonPath('date_fin', $veille);
    $this->putJson("/api/v1/noyau/attributions/{$ancien->uuid}/fin", ['date_fin' => now('Africa/Kinshasa')->subDays(2)->toDateString(), 'motif' => 'Trop tôt'])
        ->assertUnprocessable();

    expect(AttributionRole::query()->enVigueur(aujourdhui())->where('compte_id', $cible->id)->pluck('uuid')->all())
        ->toBe([$ancien->uuid]);
    $this->getJson('/api/v1/noyau/comptes?q='.$cible->identifiant)->assertOk()
        ->assertJsonCount(1, 'donnees.0.attributions_en_cours')
        ->assertJsonPath('donnees.0.attributions_en_cours.0.role', 'GEST_AGENTS');

    // Le même rôle peut être attribué de nouveau aussitôt.
    $this->postJson($url, saisieAttribution('CHEF_DIVISION', 'DIV-RB'))->assertCreated();
});

it('liste les attributions d\'un compte, passées comprises', function () {
    $this->actingAs(compteAvecRole('ADMIN_GENERAL'));
    $cible = creerCompte();
    attribuer($cible, 'GEST_AGENTS', 'DIV-RB', true, '2025-01-01', '2025-12-31');
    attribuer($cible, 'DCS', 'DEAMB', true, '2026-02-01');

    $this->getJson("/api/v1/noyau/comptes/{$cible->uuid}/attributions")
        ->assertOk()
        ->assertJsonCount(2)
        ->assertJsonPath('0.role', 'DCS')
        ->assertJsonPath('1.date_fin', '2025-12-31');
});

it('ignore les attributions terminées ou futures dans le calcul des permissions', function () {
    $cible = creerCompte();
    attribuer($cible, 'GEST_AGENTS', 'DIV-RB', true, '2025-01-01', '2025-12-31');
    attribuer($cible, 'DCS', 'DEAMB', true, now('Africa/Kinshasa')->addDay()->toDateString());
    $this->actingAs($cible);

    $this->getJson('/api/v1/noyau/auth/moi')->assertOk()->assertJsonPath('permissions', [])->assertJsonPath('modules', []);
});
