<?php

use App\Modules\Noyau\Demandes\DefiAntiRobot;
use App\Modules\Noyau\Models\CompteUtilisateur;
use App\Modules\Noyau\Models\Notification;
use App\Modules\Noyau\Notifications\Taches;
use App\Modules\Pigrb\Models\FicheRisque;
use Tests\TestCase;

/*
 * Notifications des tâches de circuit et liste des utilisateurs connectés. Personnes FICTIVES.
 */

/** @return list<string> Titres des notifications reçues par le compte, du plus ancien au plus récent */
function titresRecus(CompteUtilisateur $compte, ?string $type = null): array
{
    return Notification::query()->where('compte_id', $compte->id)
        ->when($type !== null, fn ($q) => $q->where('type', $type))
        ->orderBy('id')->pluck('titre')->all();
}

function ficheSoumise(TestCase $test, CompteUtilisateur $auteur): FicheRisque
{
    $test->actingAs($auteur);
    $uuid = $test->postJson('/api/v1/pigrb/fiches', [
        'intitule' => 'Risque fictif de notification',
        'description' => 'Risque fictif pour vérifier les notifications de tâches.',
        'date_identification' => '2026-11-15',
        'structure_uuid' => structure('BUR-RB-MACRO')->uuid,
        'famille_code' => 'R1',
        'categorie_code' => 'R1_MATIERES_PREMIERES',
        'nature_origine_code' => 'EXOGENE',
        'horizon_temporel' => 1,
        'facteurs_declencheurs' => 'Choc fictif',
        'canaux_transmission' => 'Recettes fictives',
    ])->assertCreated()->json('uuid');
    $test->postJson("/api/v1/pigrb/fiches/{$uuid}/sources", ['type' => 'EN_LIGNE', 'institution' => 'Institut fictif',
        'url' => 'https://exemple.cd/source', 'date_consultation' => '2026-11-15'])->assertCreated();
    etapeFiche($test, $auteur, $uuid, 'soumettre');

    return FicheRisque::query()->where('uuid', $uuid)->firstOrFail();
}

function etapeFiche(TestCase $test, CompteUtilisateur $acteur, string $uuid, string $action, ?string $motif = null): void
{
    $test->actingAs($acteur);
    $version = FicheRisque::query()->where('uuid', $uuid)->value('version');
    $test->postJson("/api/v1/pigrb/fiches/{$uuid}/transitions", array_filter(['action' => $action, 'motif' => $motif]),
        ['If-Match' => '"'.$version.'"'])->assertOk();
}

it('prévient qui doit agir à chaque étape du circuit d\'une fiche, jamais l\'acteur', function () {
    $auteur = compteAvecRole('PIGRB_SAISIE');
    $analyste = compteAvecRole('PIGRB_ANALYSTE');
    $superviseur = compteAvecRole('PIGRB_SUPERVISEUR');
    $lecteur = compteAvecRole('PIGRB_LECTEUR');

    $fiche = ficheSoumise($this, $auteur);
    $ref = $fiche->reference;
    expect(titresRecus($analyste, Taches::VERIFIER))->toBe(["Fiche {$ref} à vérifier"])
        ->and(titresRecus($superviseur))->toBe([])
        ->and(titresRecus($auteur))->toBe([])
        ->and(titresRecus($lecteur))->toBe([]);

    etapeFiche($this, $analyste, $fiche->uuid, 'demander_correction', 'Préciser la source fictive.');
    expect(titresRecus($auteur, Taches::CORRIGER))->toBe(["Fiche {$ref} à corriger"])
        ->and(Notification::query()->where('compte_id', $auteur->id)->value('contenu'))->toContain('Préciser la source fictive.');

    etapeFiche($this, $auteur, $fiche->uuid, 'soumettre', 'Source précisée.');
    expect(titresRecus($analyste, Taches::VERIFIER))->toBe(["Fiche {$ref} à vérifier", "Fiche {$ref} corrigée, à vérifier"]);

    etapeFiche($this, $analyste, $fiche->uuid, 'valider_technique');
    $lien = Notification::query()->where('compte_id', $superviseur->id)->value('lien');
    expect(titresRecus($superviseur, Taches::VALIDER))->toBe(["Fiche {$ref} à valider"])
        ->and($lien)->toBe('/risques/'.$fiche->uuid)
        // L'analyste qui a validé techniquement n'est pas sollicité pour la validation finale.
        ->and(titresRecus($analyste, Taches::VALIDER))->toBe([]);

    etapeFiche($this, $superviseur, $fiche->uuid, 'valider');
    expect(titresRecus($auteur, Taches::DECISION))->toBe(["Fiche {$ref} validée techniquement", "Fiche {$ref} validée"]);
});

it('n\'écrit dans la cloche que des comptes actifs', function () {
    $auteur = compteAvecRole('PIGRB_SAISIE');
    $inactif = compteAvecRole('PIGRB_ANALYSTE');
    $inactif->update(['statut' => 'DESACTIVE']);

    ficheSoumise($this, $auteur);
    expect(titresRecus($inactif))->toBe([]);
});

it('prévient les gestionnaires d\'une nouvelle demande d\'enregistrement', function () {
    $gestionnaire = compteAvecRole('GEST_AGENTS');
    $autre = compteAvecRole('AUDITEUR');

    $defi = $this->getJson('/api/v1/noyau/public/defi')->json();
    $solution = DefiAntiRobot::resoudre($defi['defi'], $defi['difficulte']);
    $numero = $this->post('/api/v1/noyau/public/demandes', ['defi' => $defi['defi'], 'solution_defi' => $solution, 'demande' => json_encode(saisieDemande())],
        ['Accept' => 'application/json', 'Idempotency-Key' => (string) Str::uuid()])->assertCreated()->json('numero_suivi');

    expect(titresRecus($gestionnaire, Taches::TRAITER))->toBe(["Nouvelle demande d'enregistrement {$numero}"])
        ->and(titresRecus($autre))->toBe([]);
});

it('liste les utilisateurs connectés d\'après leur activité récente', function () {
    $admin = compteAvecRole('GEST_UTILISATEURS');
    $absent = compteAvecRole('PIGRB_LECTEUR');
    $ancien = compteAvecRole('PIGRB_LECTEUR');
    CompteUtilisateur::query()->whereKey($ancien->id)->update(['derniere_activite_le' => now()->subMinutes(20)]);

    $this->actingAs($admin);
    $reponse = $this->getJson('/api/v1/noyau/comptes?en_ligne=1')->assertOk();
    expect(array_column($reponse->json('donnees'), 'identifiant'))->toBe([$admin->identifiant])
        ->and($reponse->json('donnees.0.en_ligne'))->toBeTrue()
        ->and($reponse->json('donnees.0.derniere_activite_le'))->not->toBeNull();

    $tous = collect($this->getJson('/api/v1/noyau/comptes')->json('donnees'))->keyBy('identifiant');
    expect($tous[$absent->identifiant]['en_ligne'])->toBeFalse()
        ->and($tous[$ancien->identifiant]['en_ligne'])->toBeFalse();

    $this->postJson('/api/v1/noyau/auth/deconnexion')->assertNoContent();
    expect($admin->refresh()->derniere_activite_le)->toBeNull();
});

it('n\'augmente pas la version du compte en notant l\'activité', function () {
    $compte = compteAvecRole('PIGRB_LECTEUR');
    $version = $compte->refresh()->version;
    $this->actingAs($compte)->getJson('/api/v1/noyau/auth/moi')->assertOk();

    expect($compte->refresh()->derniere_activite_le)->not->toBeNull()
        ->and($compte->version)->toBe($version);
});
