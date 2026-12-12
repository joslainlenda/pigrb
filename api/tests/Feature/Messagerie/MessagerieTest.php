<?php

use App\Modules\Noyau\Enums\StatutCompte;
use App\Modules\Noyau\Models\CompteUtilisateur;
use App\Modules\Noyau\Models\Document;
use App\Modules\Noyau\Models\EvenementAudit;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

const MESSAGERIE = '/api/v1/messagerie';

function ecrire(CompteUtilisateur $a, array $destinataires, string $sujet = 'Réunion du bureau', string $corps = 'Bonjour, la réunion est déplacée à 10 heures.'): string
{
    test()->actingAs($a);

    return test()->postJson(MESSAGERIE.'/conversations', [
        'destinataires' => array_map(fn (CompteUtilisateur $c) => $c->uuid, $destinataires),
        'sujet' => $sujet,
        'corps' => $corps,
    ])->assertCreated()->json('uuid');
}

it('exige une session', function () {
    $this->getJson(MESSAGERIE.'/conversations')->assertUnauthorized();
});

it('envoie un message à plusieurs comptes, compte les non-lus et les marque lus à la lecture', function () {
    $auteur = creerCompte();
    $b = creerCompte();
    $c = creerCompte();
    $uuid = ecrire($auteur, [$b, $c]);

    $this->getJson(MESSAGERIE."/conversations/{$uuid}")->assertOk()
        ->assertJsonPath('sujet', 'Réunion du bureau')
        ->assertJsonCount(3, 'participants')
        ->assertJsonCount(2, 'correspondants')
        ->assertJsonPath('messages.0.auteur.moi', true)
        ->assertJsonPath('non_lus', 0);
    $this->getJson(MESSAGERIE.'/non-lues')->assertJsonPath('conversations', 0);

    $this->actingAs($b);
    $this->getJson(MESSAGERIE.'/non-lues')->assertJsonPath('conversations', 1);
    $this->getJson(MESSAGERIE.'/conversations?boite=non_lues')->assertJsonPath('meta.total', 1)
        ->assertJsonPath('donnees.0.non_lus', 1)
        ->assertJsonPath('donnees.0.dernier_message.extrait', 'Bonjour, la réunion est déplacée à 10 heures.');
    $this->getJson(MESSAGERIE."/conversations/{$uuid}")->assertOk();
    $this->getJson(MESSAGERIE.'/non-lues')->assertJsonPath('conversations', 0);

    // Réponse de B : A et C ont un message non lu ; B l'a lu.
    $this->postJson(MESSAGERIE."/conversations/{$uuid}/messages", ['corps' => 'Bien reçu.'])->assertCreated()
        ->assertJsonCount(2, 'messages')->assertJsonPath('non_lus', 0);
    $this->actingAs($auteur);
    $this->getJson(MESSAGERIE.'/conversations')->assertJsonPath('donnees.0.non_lus', 1)
        ->assertJsonPath('donnees.0.dernier_message.auteur', $b->agent->nomComplet());
});

it('réserve la conversation à ses participants, même pour un administrateur', function () {
    $a = creerCompte();
    $b = creerCompte();
    $uuid = ecrire($a, [$b]);

    $this->actingAs(compteAvecRole('ADMIN_GENERAL'));
    $this->getJson(MESSAGERIE."/conversations/{$uuid}")->assertNotFound();
    $this->postJson(MESSAGERIE."/conversations/{$uuid}/messages", ['corps' => 'Intrusion'])->assertNotFound();
    $this->getJson(MESSAGERIE.'/conversations')->assertJsonPath('meta.total', 0);
});

it('refuse un destinataire inactif, inconnu ou soi-même seul, et un message vide', function () {
    $a = creerCompte();
    $desactive = creerCompte(statut: StatutCompte::Desactive);
    $this->actingAs($a);

    $this->postJson(MESSAGERIE.'/conversations', ['destinataires' => [$desactive->uuid], 'sujet' => 'x', 'corps' => 'y'])
        ->assertUnprocessable()->assertJsonValidationErrors(['destinataires'], 'erreurs');
    $this->postJson(MESSAGERIE.'/conversations', ['destinataires' => [$a->uuid], 'sujet' => 'x', 'corps' => 'y'])
        ->assertUnprocessable()->assertJsonValidationErrors(['destinataires'], 'erreurs');
    $this->postJson(MESSAGERIE.'/conversations', ['destinataires' => [creerCompte()->uuid], 'sujet' => '', 'corps' => '  '])
        ->assertUnprocessable()->assertJsonValidationErrors(['sujet', 'corps'], 'erreurs');
});

it('archive pour soi seul et ramène la conversation à un nouveau message', function () {
    $a = creerCompte();
    $b = creerCompte();
    $uuid = ecrire($a, [$b]);

    $this->actingAs($b);
    $this->putJson(MESSAGERIE."/conversations/{$uuid}/archive", ['archivee' => true])->assertOk()->assertJsonPath('archivee', true);
    $this->getJson(MESSAGERIE.'/conversations')->assertJsonPath('meta.total', 0);
    $this->getJson(MESSAGERIE.'/conversations?boite=archivees')->assertJsonPath('meta.total', 1);

    $this->actingAs($a);
    $this->getJson(MESSAGERIE.'/conversations')->assertJsonPath('meta.total', 1);
    $this->postJson(MESSAGERIE."/conversations/{$uuid}/messages", ['corps' => 'Relance'])->assertCreated();

    $this->actingAs($b);
    $this->getJson(MESSAGERIE.'/conversations')->assertJsonPath('meta.total', 1)->assertJsonPath('donnees.0.archivee', false);
});

it('cherche par objet, contenu ou correspondant', function () {
    $a = creerCompte();
    $b = creerCompte(creerAgent(attributs: ['nom' => 'KALALA']));
    ecrire($a, [$b], 'Budget 2027', 'Projet de note');
    ecrire($a, [creerCompte()], 'Congés', 'Planning annuel');

    $this->actingAs($a);
    $this->getJson(MESSAGERIE.'/conversations?q=budget')->assertJsonPath('meta.total', 1);
    $this->getJson(MESSAGERIE.'/conversations?q=planning')->assertJsonPath('meta.total', 1)->assertJsonPath('donnees.0.sujet', 'Congés');
    $this->getJson(MESSAGERIE.'/conversations?q=kalala')->assertJsonPath('meta.total', 1);
});

it('propose les comptes actifs comme destinataires, sauf soi', function () {
    $a = creerCompte(creerAgent(attributs: ['nom' => 'MBUYI']));
    creerCompte(creerAgent(attributs: ['nom' => 'MBUYAMBA']));
    creerCompte(creerAgent(attributs: ['nom' => 'MBUYISSIMO']), StatutCompte::Revoque);
    $this->actingAs($a);

    $liste = $this->getJson(MESSAGERIE.'/destinataires?q=mbuy')->assertOk()->json();
    expect(collect($liste)->pluck('nom_complet')->all())->toHaveCount(1)
        ->and($liste[0]['nom_complet'])->toStartWith('MBUYAMBA');
    $this->getJson(MESSAGERIE.'/destinataires?q=m')->assertUnprocessable();
});

it('joint des fichiers, servis par lien signé une fois sains et aux seuls participants', function () {
    Storage::fake('local');
    $a = creerCompte();
    $b = creerCompte();
    $this->actingAs($a);

    $this->post(MESSAGERIE.'/conversations', [
        'destinataires' => [$b->uuid], 'sujet' => 'Pièce', 'corps' => 'Voir le fichier',
        'pieces_jointes' => [UploadedFile::fake()->create('virus.exe', 10, 'application/x-msdownload')],
    ], ['Accept' => 'application/json'])->assertUnprocessable();

    $reponse = $this->post(MESSAGERIE.'/conversations', [
        'destinataires' => [$b->uuid], 'sujet' => 'Pièce', 'corps' => 'Voir le fichier',
        'pieces_jointes' => [UploadedFile::fake()->create('note.pdf', 120, 'application/pdf')],
    ], ['Accept' => 'application/json'])->assertCreated();
    $piece = $reponse->json('messages.0.pieces_jointes.0');
    expect($piece['nom'])->toBe('note.pdf');

    Document::query()->where('nom_original', 'note.pdf')->update(['statut_analyse' => 'EN_ATTENTE']);
    $this->getJson(MESSAGERIE."/pieces-jointes/{$piece['uuid']}/lien")->assertStatus(409);
    Document::query()->where('nom_original', 'note.pdf')->update(['statut_analyse' => 'SAIN']);

    $this->actingAs($b);
    $this->getJson(MESSAGERIE."/pieces-jointes/{$piece['uuid']}/lien")->assertOk()->assertJsonStructure(['url', 'expire_le']);
    $this->actingAs(creerCompte());
    $this->getJson(MESSAGERIE."/pieces-jointes/{$piece['uuid']}/lien")->assertNotFound();
});

it('n\'inscrit pas le contenu des messages au journal d\'audit', function () {
    ecrire(creerCompte(), [creerCompte()], 'Confidentiel', 'Texte privé');

    expect(EvenementAudit::query()->where('apres', 'like', '%Texte privé%')->exists())->toBeFalse();
});
