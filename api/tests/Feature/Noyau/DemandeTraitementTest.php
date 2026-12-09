<?php

use App\Modules\Noyau\Demandes\EcheancesDemandes;
use App\Modules\Noyau\Documents\AnalyseDocuments;
use App\Modules\Noyau\Documents\Antivirus;
use App\Modules\Noyau\Enums\StatutDemande;
use App\Modules\Noyau\Mail\AlerteDemandes;
use App\Modules\Noyau\Mail\ComplementDemande;
use App\Modules\Noyau\Models\Agent;
use App\Modules\Noyau\Models\AgentCompteBancaire;
use App\Modules\Noyau\Models\AgentElementRemuneration;
use App\Modules\Noyau\Models\DemandeEnregistrement;
use App\Modules\Noyau\Models\DemandePiece;
use App\Modules\Noyau\Models\Document;
use App\Modules\Noyau\Models\EvenementAudit;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/*
 * Traitement interne des demandes d'enregistrement. Toutes les personnes sont FICTIVES.
 */

const DEMANDES = '/api/v1/noyau/demandes';

beforeEach(function () {
    Storage::fake('local');
    Mail::fake();
});

/** Transition avec la version courante en If-Match. */
function transition(TestCase $test, DemandeEnregistrement $demande, array $corps): TestResponse
{
    return $test->postJson(DEMANDES."/{$demande->uuid}/transitions", $corps,
        ['If-Match' => '"'.$demande->refresh()->version.'"']);
}

it('liste les demandes du périmètre seulement, avec les doublons potentiels', function () {
    creerDemande();
    creerDemande(['administratif.bureau_uuid' => structure('BUR-SSEI-ECO')->uuid, 'identite.nom' => 'Ilunga',
        'identite.telephone' => '0991 111 222', 'identite.email' => 'autre@example.cd', 'administratif.matricule' => 'N.U',
        'identite.date_naissance' => '1985-01-01']);
    creerAgent('BUR-RB-MACRO', 'ATA1', ['matricule' => '1234567']);

    $this->actingAs(compteAvecRole('CHEF_DIVISION', 'DIV-RB'));
    $reponse = $this->getJson(DEMANDES)->assertOk();

    expect($reponse->json('meta.total'))->toBe(1)
        ->and($reponse->json('donnees.0.nom_complet'))->toBe('MBUYI TSHALA Grâce')
        ->and($reponse->json('donnees.0.matricule'))->toBe('1 234 567')
        ->and($reponse->json('donnees.0.doublons_potentiels'))->toBe(1);

    $this->getJson(DEMANDES.'?q=tshala')->assertJsonPath('meta.total', 1);
    $numero = DemandeEnregistrement::query()->where('nom', 'MBUYI')->value('numero_suivi');
    $this->getJson(DEMANDES.'?q='.strtolower(substr((string) $numero, 8, 4)))->assertJsonPath('meta.total', 1);
    $this->getJson(DEMANDES.'?statut=ACCEPTEE')->assertJsonPath('meta.total', 0);
});

it('masque les numéros de compte sans la permission sensible et renvoie un ETag', function () {
    $demande = creerDemande();

    $this->actingAs(compteAvecRole('CHEF_DIVISION', 'DIV-RB'));
    $this->getJson(DEMANDES."/{$demande->uuid}")
        ->assertOk()
        ->assertHeader('ETag', '"'.$demande->refresh()->version.'"')
        ->assertJsonPath('donnees.comptes_bancaires.0.numero', '•••• 4821')
        ->assertJsonPath('donnees.administratif.matricule', '1 234 567');

    $this->actingAs(compteAvecRole('GEST_AGENTS'));
    $this->getJson(DEMANDES."/{$demande->uuid}")
        ->assertJsonPath('donnees.comptes_bancaires.0.numero', '0001234567894821');
});

it('cache une demande hors du périmètre', function () {
    $demande = creerDemande(['administratif.bureau_uuid' => structure('BUR-SSEI-ECO')->uuid]);

    $this->actingAs(compteAvecRole('CHEF_DIVISION', 'DIV-RB'));
    $this->getJson(DEMANDES."/{$demande->uuid}")->assertNotFound();
});

it('exige If-Match et refuse une version dépassée', function () {
    $demande = creerDemande();
    $this->actingAs(compteAvecRole('GEST_AGENTS'));

    $this->postJson(DEMANDES."/{$demande->uuid}/transitions", ['action' => 'prendre_en_charge'])
        ->assertStatus(428);
    $this->postJson(DEMANDES."/{$demande->uuid}/transitions", ['action' => 'prendre_en_charge'], ['If-Match' => '"99"'])
        ->assertStatus(412)
        ->assertJsonPath('detail', fn (string $d) => str_contains($d, 'Rechargez'));

    transition($this, $demande, ['action' => 'prendre_en_charge'])
        ->assertOk()
        ->assertJsonPath('statut', 'EN_VERIFICATION');

    $historique = $this->getJson(DEMANDES."/{$demande->uuid}/historique")->assertOk()->json();
    expect($historique)->toHaveCount(2)
        ->and($historique[0]['statut_apres'])->toBe('EN_VERIFICATION')
        ->and($historique[0]['acteur'])->not->toBeNull()
        ->and($historique[1]['acteur'])->toBeNull();
});

it('refuse une transition interdite depuis le statut actuel', function () {
    $demande = creerDemande();
    $this->actingAs(compteAvecRole('DCS'));

    transition($this, $demande, ['action' => 'accepter', 'decision' => 'CREATION'])
        ->assertStatus(409)
        ->assertJsonPath('detail', fn (string $d) => str_contains($d, 'EN_ATTENTE'));
});

it('réserve chaque action à la bonne permission', function () {
    $demande = creerDemande();

    $this->actingAs(compteAvecRole('DCS'));
    transition($this, $demande, ['action' => 'prendre_en_charge'])->assertForbidden();

    $this->actingAs(compteAvecRole('GEST_AGENTS'));
    transition($this, $demande, ['action' => 'rejeter', 'motif' => 'Doublon manifeste'])->assertForbidden();
});

it('demande un complément motivé et envoie le lien, utilisable par le demandeur', function () {
    $demande = creerDemande([], StatutDemande::EnVerification);
    $this->actingAs(compteAvecRole('GEST_AGENTS'));

    transition($this, $demande, ['action' => 'demander_complement'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('motif', 'erreurs');

    transition($this, $demande, ['action' => 'demander_complement', 'motif' => 'Photo floue, merci de la reprendre.'])
        ->assertOk()
        ->assertJsonPath('statut', 'A_COMPLETER')
        ->assertJsonPath('motif_decision', 'Photo floue, merci de la reprendre.');

    $lien = null;
    Mail::assertSent(ComplementDemande::class, function (ComplementDemande $m) use (&$lien) {
        $lien = $m->lien;

        return $m->hasTo('grace.fictive@example.cd') && $m->numeroSuivi !== '';
    });
    expect($lien)->toStartWith('http://localhost:4200/enregistrement?jeton=');

    parse_str((string) parse_url((string) $lien, PHP_URL_QUERY), $parametres);
    expect(hash('sha256', (string) $parametres['jeton']))->toBe($demande->refresh()->jeton_complement)
        ->and($demande->jeton_complement_expire_le->greaterThan(now()->addDays(19)))->toBeTrue();
});

it('accepte une demande en créant la fiche agent et son affectation', function () {
    $demande = creerDemande();
    $this->actingAs(compteAvecRole('GEST_AGENTS'));
    transition($this, $demande, ['action' => 'prendre_en_charge'])->assertOk();

    $this->actingAs($dcs = compteAvecRole('DCS'));
    $reponse = transition($this, $demande, ['action' => 'accepter', 'decision' => 'CREATION'])
        ->assertOk()
        ->assertJsonPath('statut', 'ACCEPTEE')
        ->assertJsonPath('decision', 'CREATION');

    $agent = Agent::query()->where('uuid', $reponse->json('agent_uuid'))->sole();
    expect($agent->matricule)->toBe('1234567')
        ->and($agent->nomComplet())->toBe('MBUYI TSHALA Grâce')
        ->and($agent->telephone)->toBe('+243812345678')
        ->and($agent->codeGrade())->toBe('ATA1')
        ->and($agent->affectationEnCours?->structure_id)->toBe(structure('BUR-RB-MACRO')->id)
        ->and($agent->affectationEnCours?->reference_commission)->toBe('COM/0001/2026')
        ->and($agent->compte)->toBeNull()
        ->and($demande->refresh()->traitee_par)->toBe($dcs->id)
        ->and(EvenementAudit::query()->where('action', 'noyau.demande.accepter')->exists())->toBeTrue();
});

it('reporte toute la demande dans la fiche à l\'acceptation', function () {
    $demande = creerDemande(['position.reference_arrete_transfert' => 'ARR/TR/0007/2025',
        'position.date_arrete_transfert' => '2025-03-10'], StatutDemande::EnVerification);
    $this->actingAs(compteAvecRole('DCS'));
    $uuid = transition($this, $demande, ['action' => 'accepter', 'decision' => 'CREATION'])->assertOk()->json('agent_uuid');

    $agent = Agent::query()->where('uuid', $uuid)->sole();
    $types = AgentElementRemuneration::query()->where('agent_id', $agent->id)
        ->join('reference.type_element_remuneration as t', 't.id', '=', 'type_id')->pluck('t.code')->sort()->values()->all();
    $compte = $agent->comptesBancaires->sole();

    expect(Agent::code('niveau_etudes', $agent->niveau_etudes_id))->toBe('LICENCE')
        ->and($agent->domaine_etudes)->toBe('Économie')
        ->and(Agent::code('etat_civil', $agent->etat_civil_id))->toBe('MARIE')
        ->and($agent->nom_conjoint)->toBe('KASONGO Pierre')
        ->and($agent->nombre_enfants)->toBe(1)
        ->and($agent->enfants->sole()->nom_complet)->toBe('KASONGO Élie')
        ->and(Agent::code('position_administrative', $agent->position_administrative_id))->toBe('ACTIVITE')
        ->and($types)->toBe(['FRAP', 'SALAIRE_BASE'])
        ->and($compte->numero())->toBe('0001234567894821')
        ->and($compte->numero_fin)->toBe('4821')
        ->and($compte->principal)->toBeTrue()
        ->and($agent->transferts->sole()->reference_arrete)->toBe('ARR/TR/0007/2025');
});

it('refuse l\'acceptation si le compte bancaire appartient déjà à un autre agent', function () {
    $autre = creerAgent('BUR-RB-MACRO', 'ATA1');
    AgentCompteBancaire::query()->create([
        'uuid' => (string) Str::uuid(), 'agent_id' => $autre->id,
        'banque_id' => Agent::idDe('banque', 'FBN'),
        'numero_chiffre' => Crypt::encryptString('0001234567894821'), 'numero_fin' => '4821',
        'numero_empreinte' => AgentCompteBancaire::empreinte('0001234567894821'),
        'principal' => true, 'date_debut' => '2026-01-01',
    ]);
    $demande = creerDemande([], StatutDemande::EnVerification);
    $this->actingAs(compteAvecRole('DCS'));

    transition($this, $demande, ['action' => 'accepter', 'decision' => 'CREATION'])
        ->assertStatus(409)->assertJsonPath('detail', fn (string $d) => str_contains($d, '4821'));
    expect(Agent::query()->where('matricule', '1234567')->exists())->toBeFalse();
});

it('interdit la décision à qui a traité la demande et au demandeur lui-même', function () {
    $demande = creerDemande();
    $this->actingAs(compteAvecRole('ADMIN_GENERAL'));
    transition($this, $demande, ['action' => 'prendre_en_charge'])->assertOk();
    transition($this, $demande, ['action' => 'accepter', 'decision' => 'CREATION'])
        ->assertForbidden()
        ->assertJsonPath('detail', fn (string $d) => str_contains($d, 'autre personne'));

    $sienne = creerDemande(['administratif.matricule' => '7 654 321', 'identite.email' => 'moi@example.cd'],
        StatutDemande::EnVerification);
    $moi = creerCompte(creerAgent('DEAMB', 'CD', ['matricule' => '7654321']));
    attribuer($moi, 'DCS');
    $this->actingAs($moi);
    transition($this, $sienne, ['action' => 'rejeter', 'motif' => 'Essai sur ma propre demande'])
        ->assertForbidden();
});

it('refuse une création si le matricule existe et complète la fiche par fusion', function () {
    $existant = creerAgent('BUR-RB-MACRO', 'ATA1', ['matricule' => '1234567', 'email' => null, 'telephone' => null]);
    $demande = creerDemande([], StatutDemande::EnVerification);
    $this->actingAs(compteAvecRole('DCS'));

    transition($this, $demande, ['action' => 'accepter', 'decision' => 'CREATION'])->assertStatus(409);
    transition($this, $demande, ['action' => 'accepter', 'decision' => 'FUSION'])
        ->assertUnprocessable()->assertJsonValidationErrors('agent_uuid', 'erreurs');

    transition($this, $demande, ['action' => 'accepter', 'decision' => 'FUSION', 'agent_uuid' => $existant->uuid])
        ->assertOk()
        ->assertJsonPath('agent_uuid', $existant->uuid);

    $existant->refresh();
    expect($existant->email)->toBe('grace.fictive@example.cd')
        ->and($existant->enfants)->toHaveCount(1)
        ->and($existant->comptesBancaires)->toHaveCount(1)
        ->and($existant->telephone)->toBe('+243812345678')
        ->and($existant->nom)->toBe('FICTIF')
        ->and(Agent::query()->count())->toBeGreaterThan(0);
});

it('rejette avec un motif visible au suivi public', function () {
    $demande = creerDemande();
    $this->actingAs(compteAvecRole('DCS'));

    transition($this, $demande, ['action' => 'rejeter'])->assertUnprocessable();
    transition($this, $demande, ['action' => 'rejeter', 'motif' => 'Agent inconnu de la Direction.'])
        ->assertOk()->assertJsonPath('statut', 'REJETEE');

    $this->postJson('/api/v1/noyau/public/demandes/suivi', [
        'numero_suivi' => $demande->numero_suivi, 'date_naissance' => '1990-04-12',
    ])->assertJsonPath('motif', 'Agent inconnu de la Direction.');
});

it('corrige une demande en vérification et garde les valeurs avant et après', function () {
    $demande = creerDemande([], StatutDemande::EnVerification);
    $this->actingAs(compteAvecRole('GEST_AGENTS'));
    $detail = $this->getJson(DEMANDES."/{$demande->uuid}")->json();

    $corrections = $detail['donnees'];
    $corrections['identite']['prenom'] = 'Grâce Esther';
    $corrections['comptes_bancaires'][0]['numero'] = '•••• 4821';

    $this->patchJson(DEMANDES."/{$demande->uuid}", ['corrections' => $corrections, 'commentaire' => 'Prénom complet'])
        ->assertStatus(428);
    $this->patchJson(DEMANDES."/{$demande->uuid}", ['corrections' => $corrections, 'commentaire' => 'Prénom complet'],
        ['If-Match' => '"'.$demande->refresh()->version.'"'])
        ->assertOk()
        ->assertJsonPath('nom_complet', 'MBUYI TSHALA Grâce Esther')
        ->assertJsonPath('donnees.comptes_bancaires.0.numero', '0001234567894821');

    $historique = $this->getJson(DEMANDES."/{$demande->uuid}/historique")->json();
    expect($historique[0]['commentaire'])->toBe('Prénom complet')
        ->and($historique[0]['corrections'])->toEqual(['identite.prenom' => ['avant' => 'Grâce', 'apres' => 'Grâce Esther']]);

    $this->patchJson(DEMANDES."/{$demande->uuid}", ['corrections' => $corrections, 'commentaire' => 'Sans changement'],
        ['If-Match' => '"'.$demande->refresh()->version.'"'])
        ->assertUnprocessable();
});

it('signale les agents et demandes ressemblants, classés par score', function () {
    $demande = creerDemande();
    $agent = creerAgent('BUR-SR-PRIM', 'AA1', ['matricule' => '1234567', 'nom' => 'MBUYI', 'postnom' => 'TSHALA', 'prenom' => 'Grace']);
    creerDemande(['administratif.matricule' => 'N.U', 'identite.telephone' => '0999 000 111', 'identite.email' => 'x@example.cd']);
    creerAgent('BUR-SR-PRIM', 'AA1', ['date_naissance' => '1990-04-12']);

    $this->actingAs(compteAvecRole('GEST_AGENTS'));
    $candidats = $this->getJson(DEMANDES."/{$demande->uuid}/doublons")->assertOk()->json();

    expect($candidats)->toHaveCount(2)
        ->and($candidats[0]['uuid'])->toBe($agent->uuid)
        ->and($candidats[0]['criteres'])->toContain('MATRICULE', 'NOM_PROCHE')
        ->and($candidats[1]['type'])->toBe('DEMANDE')
        ->and($candidats[1]['criteres'])->toBe(['NOM_PROCHE', 'DATE_NAISSANCE']);
});

it('ne sert une photo que saine, par un lien signé de courte durée', function () {
    $demande = creerDemande();
    Storage::disk('local')->put('demandes/photo.jpg', 'contenu-image');
    $document = Document::query()->create([
        'uuid' => (string) Str::uuid(), 'disque' => 'local', 'chemin' => 'demandes/photo.jpg',
        'nom_original' => 'photo.jpg', 'type_mime' => 'image/jpeg', 'taille' => 13,
        'empreinte_sha256' => hash('sha256', 'contenu-image'),
    ]);
    DemandePiece::query()->create(['demande_id' => $demande->id, 'document_id' => $document->id, 'nature' => 'PHOTO']);

    $this->actingAs(compteAvecRole('CHEF_DIVISION', 'DIV-RB'));
    $this->getJson(DEMANDES."/{$demande->uuid}")->assertJsonPath('photo_uuid', $document->uuid);
    $this->getJson("/api/v1/noyau/documents/{$document->uuid}/lien")->assertStatus(409);

    app()->instance(Antivirus::class, new class implements Antivirus
    {
        public function estSain(string $contenu): bool
        {
            return true;
        }
    });
    expect(app(AnalyseDocuments::class)->executer())->toMatchArray(['sains' => 1]);

    $url = $this->getJson("/api/v1/noyau/documents/{$document->uuid}/lien")->assertOk()->json('url');
    $this->get($url)->assertOk()->assertHeader('Cache-Control', 'no-store, private');
    $this->get($url.'x')->assertForbidden();

    $this->actingAs(compteAvecRole('CHEF_DIVISION', 'DIV-SSEI'));
    $this->getJson("/api/v1/noyau/documents/{$document->uuid}/lien")->assertNotFound();
});

it('efface un fichier déclaré infecté', function () {
    Storage::disk('local')->put('demandes/virus.png', 'X5O!P%@AP');
    $document = Document::query()->create([
        'uuid' => (string) Str::uuid(), 'disque' => 'local', 'chemin' => 'demandes/virus.png',
        'type_mime' => 'image/png', 'taille' => 9, 'empreinte_sha256' => str_repeat('0', 64),
    ]);
    app()->instance(Antivirus::class, new class implements Antivirus
    {
        public function estSain(string $contenu): bool
        {
            return false;
        }
    });

    expect(app(AnalyseDocuments::class)->executer())->toMatchArray(['infectes' => 1])
        ->and($document->refresh()->statut_analyse)->toBe('INFECTE');
    Storage::disk('local')->assertMissing('demandes/virus.png');
});

it('clôt les demandes non complétées, purge les rejets anciens et alerte les gestionnaires', function () {
    $incomplete = creerDemande([], StatutDemande::ACompleter);
    $incomplete->update(['jeton_complement' => str_repeat('a', 64), 'jeton_complement_expire_le' => now()->subDay()]);

    $rejetee = creerDemande(['identite.email' => 'ancien@example.cd'], StatutDemande::Rejetee);
    $rejetee->update(['traitee_le' => now()->subMonths(4)]);

    $enRetard = creerDemande(['identite.email' => 'lent@example.cd']);
    $enRetard->update(['soumise_le' => now()->subDays(12)]);
    $gestionnaire = compteAvecRole('GEST_AGENTS', 'DIV-RB');
    compteAvecRole('GEST_AGENTS', 'DIV-SSEI');

    $this->artisan('noyau:echeances-demandes')->assertSuccessful();

    expect($incomplete->refresh()->statut)->toBe(StatutDemande::Rejetee)
        ->and($incomplete->motif_decision)->toBe(EcheancesDemandes::MOTIF_CLOTURE)
        ->and(DemandeEnregistrement::query()->whereKey($rejetee->id)->exists())->toBeFalse()
        ->and(EvenementAudit::query()->where('action', 'noyau.demande.purger')->count())->toBe(1);

    Mail::assertSent(AlerteDemandes::class, 1);
    Mail::assertSent(AlerteDemandes::class, fn (AlerteDemandes $m) => $m->hasTo($gestionnaire->agent->email)
        && $m->demandes[0]['numero_suivi'] === $enRetard->numero_suivi);
});

it('vérifie au déploiement que l\'antivirus répond et détecte EICAR', function () {
    app()->instance(Antivirus::class, new class implements Antivirus
    {
        public function estSain(string $contenu): bool
        {
            return ! str_contains($contenu, 'EICAR-STANDARD-ANTIVIRUS-TEST-FILE');
        }
    });
    $this->artisan('noyau:verifier-antivirus')->assertSuccessful();

    app()->instance(Antivirus::class, new class implements Antivirus
    {
        public function estSain(string $contenu): bool
        {
            return true;
        }
    });
    $this->artisan('noyau:verifier-antivirus')->assertFailed();
});
