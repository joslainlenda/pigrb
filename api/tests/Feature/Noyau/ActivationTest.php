<?php

use App\Modules\Noyau\Mail\LienCompte;
use App\Modules\Noyau\Models\JetonCompte;
use Illuminate\Support\Facades\Mail;

beforeEach(fn () => Mail::fake());

/** Repart sans compte connecté ni session, comme un navigateur qui ouvre le lien reçu. */
function oublierSession(): void
{
    auth()->forgetGuards();
    session()->flush();
}

/** Crée le compte de $agent par l'API et renvoie le jeton reçu par courriel. */
function creerCompteParApi(object $test, $agent): string
{
    $test->actingAs(compteAvecRole('GEST_UTILISATEURS'));
    $test->postJson('/api/v1/noyau/comptes', ['agent_uuid' => $agent->uuid])->assertCreated();
    oublierSession();

    $jeton = null;
    Mail::assertSent(LienCompte::class, function (LienCompte $mail) use ($agent, &$jeton) {
        parse_str((string) parse_url($mail->lien, PHP_URL_QUERY), $parametres);
        $jeton = $parametres['jeton'];

        return $mail->hasTo($agent->email);
    });

    return $jeton;
}

it('active le compte avec le lien reçu, puis permet la connexion', function () {
    $agent = creerAgent();
    $jeton = creerCompteParApi($this, $agent);

    expect(JetonCompte::query()->sole()->empreinte)->toBe(hash('sha256', $jeton))->not->toBe($jeton);

    $this->postJson('/api/v1/noyau/auth/activation', ['jeton' => $jeton, 'mot_de_passe' => 'MonSecret2026x'])
        ->assertNoContent();

    expect($agent->compte->statut->value)->toBe('ACTIF');

    $this->postJson('/api/v1/noyau/auth/connexion', ['identifiant' => $agent->matricule, 'mot_de_passe' => 'MonSecret2026x'])
        ->assertOk();
});

it('refuse un lien de plus de 24 heures', function () {
    $jeton = creerCompteParApi($this, creerAgent());

    $this->travel(24)->hours();
    $this->travel(1)->minutes();

    $this->postJson('/api/v1/noyau/auth/activation', ['jeton' => $jeton, 'mot_de_passe' => 'MonSecret2026x'])
        ->assertStatus(410)
        ->assertHeader('Content-Type', 'application/problem+json');
});

it('refuse un lien déjà utilisé ou inventé', function () {
    $jeton = creerCompteParApi($this, creerAgent());

    $this->postJson('/api/v1/noyau/auth/activation', ['jeton' => $jeton, 'mot_de_passe' => 'MonSecret2026x'])->assertNoContent();
    $this->postJson('/api/v1/noyau/auth/activation', ['jeton' => $jeton, 'mot_de_passe' => 'AutreSecret2026'])->assertStatus(410);
    $this->postJson('/api/v1/noyau/auth/activation', ['jeton' => 'invente', 'mot_de_passe' => 'AutreSecret2026'])->assertStatus(410);
});

it('exige un mot de passe d\'au moins 12 caractères avec lettres et chiffres', function (string $faible) {
    $jeton = creerCompteParApi($this, creerAgent());

    $this->postJson('/api/v1/noyau/auth/activation', ['jeton' => $jeton, 'mot_de_passe' => $faible])
        ->assertUnprocessable()
        ->assertJsonValidationErrorFor('mot_de_passe', 'erreurs');
})->with(['Court2026', 'seulementdeslettres', '123456789012']);

it('invalide l\'ancien lien quand un nouveau est envoyé', function () {
    $agent = creerAgent();
    $premier = creerCompteParApi($this, $agent);

    $this->actingAs(compteAvecRole('GEST_UTILISATEURS'));
    $this->postJson("/api/v1/noyau/comptes/{$agent->compte->uuid}/actions", ['action' => 'reinitialiser', 'motif' => 'Lien perdu'])
        ->assertOk();
    oublierSession();

    $this->postJson('/api/v1/noyau/auth/activation', ['jeton' => $premier, 'mot_de_passe' => 'MonSecret2026x'])->assertStatus(410);
    Mail::assertSent(LienCompte::class, 2);
});
