<?php

use App\Modules\Noyau\Demandes\DefiAntiRobot;
use App\Modules\Noyau\Enums\StatutDemande;
use App\Modules\Noyau\Models\DemandeEnregistrement;
use App\Modules\Noyau\Models\Document;
use App\Modules\Noyau\Models\EvenementAudit;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/*
 * Formulaire public d'enregistrement. Toutes les personnes sont FICTIVES.
 */

/** @return array<string, mixed> */
function saisieDemande(array $remplacements = []): array
{
    $saisie = [
        'identite' => [
            'nom' => 'mbuyi', 'postnom' => 'Tshala', 'prenom' => 'grâce', 'sexe' => 'F',
            'date_naissance' => '1990-04-12', 'ville_naissance' => 'Kananga', 'pays_naissance' => 'RDC',
            'telephone' => '0812 345 678', 'email' => 'Grace.Fictive@example.cd', 'adresse' => 'Avenue Fictive 12, Gombe',
        ],
        'administratif' => [
            'matricule' => '1 234 567', 'bureau_uuid' => structure('BUR-RB-MACRO')->uuid,
            'grade_actuel_code' => 'ATA1', 'reference_commission_affectation' => 'COM/0001/2026',
        ],
        'formation' => ['niveau_etudes_code' => 'LICENCE', 'domaine_etudes' => 'Économie', 'besoin_formation' => false],
        'remuneration' => [
            ['type_code' => 'SALAIRE_BASE', 'percu' => true],
            ['type_code' => 'PRIME_DIRECTION', 'percu' => false],
            ['type_code' => 'PRIME_ETAT', 'percu' => false],
            ['type_code' => 'PRIME_ANALYSE_MACRO', 'percu' => false],
            ['type_code' => 'FRAP', 'percu' => true],
        ],
        'comptes_bancaires' => [['banque_code' => 'FBN', 'numero' => '0001 2345 6789 4821']],
        'famille' => ['etat_civil_code' => 'MARIE', 'nom_conjoint' => 'KASONGO Pierre', 'nombre_enfants' => 1,
            'enfants' => [['nom_complet' => 'KASONGO Élie', 'date_naissance' => '2018-02-01']]],
        'position' => ['position_administrative_code' => 'ACTIVITE'],
        'confirmation_exactitude' => true,
    ];

    foreach ($remplacements as $chemin => $valeur) {
        data_set($saisie, $chemin, $valeur);
    }

    return $saisie;
}

/** Défi obtenu de l'API, résolu comme le ferait le navigateur. */
function defiResolu(TestCase $test): array
{
    $defi = $test->getJson('/api/v1/noyau/public/defi')->assertOk()->json();

    return ['defi' => $defi['defi'], 'solution_defi' => DefiAntiRobot::resoudre($defi['defi'], $defi['difficulte'])];
}

function soumettre(TestCase $test, array $saisie, array $champs = [], ?string $cle = null): TestResponse
{
    return $test->post('/api/v1/noyau/public/demandes', $champs + defiResolu($test) + ['demande' => json_encode($saisie)], [
        'Accept' => 'application/json',
        'Idempotency-Key' => $cle ?? (string) Str::uuid(),
    ]);
}

beforeEach(fn () => Storage::fake('local'));

it('fournit les listes du formulaire, sans les responsables des structures', function () {
    $reponse = $this->getJson('/api/v1/noyau/public/referentiels')->assertOk();

    expect($reponse->json('structures.code'))->toBe('DEAMB')
        ->and($reponse->json('structures.enfants'))->toHaveCount(7)
        ->and($reponse->json('structures'))->not->toHaveKey('responsable')
        ->and(collect($reponse->json('types_remuneration'))->pluck('attributs.exige_compte', 'code')->all())
        ->toMatchArray(['SALAIRE_BASE' => true, 'FRAP' => false])
        ->and($reponse->json('grades'))->toHaveCount(10);
});

it('enregistre une demande normalisée, sans créer ni agent ni compte', function () {
    $agents = DB::table('noyau.agent')->count();

    $reponse = soumettre($this, saisieDemande(), ['photo' => UploadedFile::fake()->image('photo.jpg', 300, 400)])
        ->assertCreated()
        ->assertJsonPath('statut', 'EN_ATTENTE');

    expect($reponse->json('numero_suivi'))->toMatch('/^DE-\d{4}-[2-9A-Z]{4}-[2-9A-Z]{4}$/');

    $demande = DemandeEnregistrement::query()->sole();
    expect($demande->nom)->toBe('MBUYI')
        ->and($demande->prenom)->toBe('Grâce')
        ->and($demande->telephone)->toBe('+243812345678')
        ->and($demande->matricule)->toBe('1234567')
        ->and($demande->email)->toBe('grace.fictive@example.cd')
        ->and($demande->bureau->code)->toBe('BUR-RB-MACRO')
        ->and($demande->historique()->count())->toBe(1)
        ->and(DB::table('noyau.agent')->count())->toBe($agents);

    // Le numéro de compte n'est jamais stocké en clair.
    $compte = $demande->donnees['comptes_bancaires'][0];
    expect($compte)->not->toHaveKey('numero')
        ->and($compte['numero_fin'])->toBe('4821')
        ->and(Crypt::decryptString($compte['numero_chiffre']))->toBe('0001234567894821')
        ->and(json_encode($demande->getAttributes()))->not->toContain('0001234567894821');

    $photo = Document::query()->sole();
    expect($photo->statut_analyse)->toBe('EN_ATTENTE');
    Storage::disk('local')->assertExists($photo->chemin);

    expect(EvenementAudit::query()->where('action', 'noyau.demande.soumettre')->count())->toBe(1);
});

it('accepte N.U pour un agent sans matricule', function () {
    soumettre($this, saisieDemande(['administratif.matricule' => 'N.U']))->assertCreated();

    $demande = DemandeEnregistrement::query()->sole();
    expect($demande->matricule)->toBeNull()
        ->and($demande->donnees['administratif']['matricule_statut'])->toBe('NON_ATTRIBUE');
});

it('rend la même demande quand le navigateur renvoie après une coupure', function () {
    $cle = (string) Str::uuid();
    $premier = soumettre($this, saisieDemande(), [], $cle)->assertCreated()->json('numero_suivi');
    $second = soumettre($this, saisieDemande(), [], $cle)->assertCreated()->json('numero_suivi');

    expect($second)->toBe($premier)
        ->and(DemandeEnregistrement::query()->count())->toBe(1);
});

it('exige la clé d\'idempotence', function () {
    $this->post('/api/v1/noyau/public/demandes', defiResolu($this) + ['demande' => json_encode(saisieDemande())], ['Accept' => 'application/json'])
        ->assertStatus(400)
        ->assertHeader('Content-Type', 'application/problem+json');
});

it('refuse un défi faux, réutilisé ou un champ piège rempli', function () {
    $defi = defiResolu($this);
    $envoi = fn (array $champs) => $this->post('/api/v1/noyau/public/demandes', $champs + ['demande' => json_encode(saisieDemande())],
        ['Accept' => 'application/json', 'Idempotency-Key' => (string) Str::uuid()]);

    $envoi(['defi' => $defi['defi'], 'solution_defi' => 'faux'])->assertUnprocessable()->assertJsonValidationErrorFor('solution_defi', 'erreurs');
    $envoi($defi)->assertCreated();
    $envoi($defi)->assertUnprocessable()->assertJsonValidationErrorFor('solution_defi', 'erreurs');
    $envoi(defiResolu($this) + ['champ_piege' => 'robot'])->assertUnprocessable()->assertJsonValidationErrorFor('champ_piege', 'erreurs');

    expect(DemandeEnregistrement::query()->count())->toBe(1);
});

it('valide les règles du formulaire en français', function (array $remplacements, string $champ) {
    soumettre($this, saisieDemande($remplacements))
        ->assertUnprocessable()
        ->assertJsonValidationErrorFor($champ, 'erreurs');
})->with([
    'nom avec chiffres' => [['identite.nom' => 'MBUYI2'], 'demande.identite.nom'],
    'téléphone étranger' => [['identite.telephone' => '+33 6 12 34 56 78'], 'demande.identite.telephone'],
    'matricule de 5 chiffres' => [['administratif.matricule' => '12345'], 'demande.administratif.matricule'],
    'bureau absent' => [['administratif.bureau_uuid' => null], 'demande.administratif.bureau_uuid'],
    'marié sans conjoint' => [['famille.nom_conjoint' => ''], 'demande.famille.nom_conjoint'],
    'plus d\'enfants que déclarés' => [['famille.nombre_enfants' => 0], 'demande.famille.enfants'],
    'question de rémunération oubliée' => [['remuneration' => [['type_code' => 'SALAIRE_BASE', 'percu' => false]]], 'demande.remuneration'],
    'salaire perçu sans compte' => [['comptes_bancaires' => []], 'demande.comptes_bancaires'],
    'formation souhaitée sans domaine' => [['formation.besoin_formation' => true], 'demande.formation.domaine_formation_souhaite'],
    'grade inconnu' => [['administratif.grade_actuel_code' => 'ATTACHE'], 'demande.administratif.grade_actuel_code'],
    'sans confirmation' => [['confirmation_exactitude' => false], 'demande.confirmation_exactitude'],
]);

it('refuse une division comme bureau d\'affectation', function () {
    soumettre($this, saisieDemande(['administratif.bureau_uuid' => structure('DIV-RB')->uuid]))
        ->assertUnprocessable()
        ->assertJsonPath('erreurs', fn (array $e) => str_contains($e['demande.administratif.bureau_uuid'][0], 'bureau'));
});

it('limite à 3 envois par jour et par numéro de téléphone', function () {
    foreach (range(1, 3) as $i) {
        soumettre($this, saisieDemande())->assertCreated();
    }

    soumettre($this, saisieDemande())->assertStatus(429)->assertHeader('Retry-After');
});

it('donne le statut à qui connaît le numéro et la date de naissance, sans autre donnée', function () {
    $numero = soumettre($this, saisieDemande())->json('numero_suivi');

    $this->postJson('/api/v1/noyau/public/demandes/suivi', ['numero_suivi' => strtolower($numero), 'date_naissance' => '1990-04-12'])
        ->assertOk()
        ->assertJsonPath('statut', 'EN_ATTENTE')
        ->assertJsonPath('motif', null)
        ->assertJsonMissingPath('nom');

    $this->postJson('/api/v1/noyau/public/demandes/suivi', ['numero_suivi' => $numero, 'date_naissance' => '1991-04-12'])
        ->assertNotFound();
});

it('reçoit le complément avec le jeton, une seule fois et dans les 20 jours', function () {
    soumettre($this, saisieDemande())->assertCreated();
    $demande = DemandeEnregistrement::query()->sole();
    $demande->forceFill([
        'statut' => StatutDemande::ACompleter,
        'motif_decision' => 'Référence de la commission d\'affectation illisible.',
        'jeton_complement' => hash('sha256', 'jeton-fictif'),
        'jeton_complement_expire_le' => now()->addDays(20),
    ])->save();

    $this->postJson('/api/v1/noyau/public/demandes/suivi', ['numero_suivi' => $demande->numero_suivi, 'date_naissance' => '1990-04-12'])
        ->assertJsonPath('statut', 'A_COMPLETER')
        ->assertJsonPath('motif', 'Référence de la commission d\'affectation illisible.');

    $complement = fn () => $this->put('/api/v1/noyau/public/demandes/complement', defiResolu($this) + [
        'jeton' => 'jeton-fictif',
        'demande' => json_encode(saisieDemande(['administratif.reference_commission_affectation' => 'COM/0002/2026'])),
    ], ['Accept' => 'application/json']);

    $complement()->assertOk()->assertJsonPath('statut', 'EN_ATTENTE');
    expect($demande->refresh()->donnees['administratif']['reference_commission_affectation'])->toBe('COM/0002/2026')
        ->and($demande->jeton_complement)->toBeNull()
        ->and($demande->historique()->count())->toBe(2);

    $complement()->assertStatus(410);
});

it('refuse un jeton de complément expiré', function () {
    soumettre($this, saisieDemande())->assertCreated();
    DemandeEnregistrement::query()->sole()->forceFill([
        'statut' => StatutDemande::ACompleter,
        'jeton_complement' => hash('sha256', 'jeton-ancien'),
        'jeton_complement_expire_le' => now()->subMinute(),
    ])->save();

    $this->put('/api/v1/noyau/public/demandes/complement', defiResolu($this) + [
        'jeton' => 'jeton-ancien', 'demande' => json_encode(saisieDemande()),
    ], ['Accept' => 'application/json'])->assertStatus(410);
});
