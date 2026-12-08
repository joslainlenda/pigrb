<?php

use App\Modules\Noyau\Audit\Journal;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

function periode(): string
{
    $jour = now('Africa/Kinshasa')->toDateString();

    return "du={$jour}&au={$jour}";
}

it('enregistre des événements chaînés et vérifie l\'intégrité', function () {
    $journal = app(Journal::class);
    $journal->enregistrer('essai.un', 'essai', null, null, ['b' => 2, 'a' => ['z' => 1, 'y' => 'été']]);
    $journal->enregistrer('essai.deux', 'essai', null, ['statut' => 'ACTIF'], ['statut' => 'DESACTIVE']);

    $evenements = DB::table('audit.evenement')->orderBy('id')->get();
    expect($evenements)->toHaveCount(2)
        ->and($evenements[0]->empreinte_precedente)->toBe(Journal::EMPREINTE_INITIALE)
        ->and($evenements[1]->empreinte_precedente)->toBe($evenements[0]->empreinte);

    $this->actingAs(compteAvecRole('AUDITEUR'));
    $this->getJson('/api/v1/noyau/audit/integrite?'.periode())
        ->assertOk()
        ->assertExactJson(['intacte' => true, 'premier_evenement_rompu' => null]);
});

it('refuse toute modification ou suppression du journal', function (string $requete) {
    app(Journal::class)->enregistrer('essai', 'essai');

    DB::statement($requete);
})->with([
    "UPDATE audit.evenement SET action = 'falsifie'",
    'DELETE FROM audit.evenement',
    'DELETE FROM audit.evenement_2026',
    'TRUNCATE audit.evenement',
    "UPDATE audit.connexion SET resultat = 'SUCCES'",
])->throws(QueryException::class, 'ajout seul');

it('détecte une falsification', function () {
    $journal = app(Journal::class);
    $journal->enregistrer('essai.un', 'essai');
    $journal->enregistrer('essai.deux', 'essai', null, null, ['montant' => 10]);
    $journal->enregistrer('essai.trois', 'essai');

    // Seul un administrateur de la base pourrait faire ceci ; la chaîne le révèle.
    DB::statement('ALTER TABLE audit.evenement DISABLE TRIGGER USER');
    DB::statement("UPDATE audit.evenement SET apres = '{\"montant\": 99}' WHERE action = 'essai.deux'");
    DB::statement('ALTER TABLE audit.evenement ENABLE TRIGGER USER');

    $idFalsifie = DB::table('audit.evenement')->where('action', 'essai.deux')->value('id');

    expect(app(Journal::class)->verifier(now('Africa/Kinshasa')->toDateString(), now('Africa/Kinshasa')->toDateString()))
        ->toBe(['intacte' => false, 'premier_evenement_rompu' => $idFalsifie]);
});

it('filtre le journal et le réserve aux titulaires de noyau.audit.consulter', function () {
    $this->actingAs(compteAvecRole('GEST_UTILISATEURS'));
    $this->getJson('/api/v1/noyau/audit/evenements')->assertForbidden();

    app(Journal::class)->enregistrer('noyau.compte.desactiver', 'compte');
    app(Journal::class)->enregistrer('noyau.attribution.creer', 'attribution');

    $this->actingAs(compteAvecRole('AUDITEUR'));
    $this->getJson('/api/v1/noyau/audit/evenements?action=noyau.compte.desactiver&'.periode())
        ->assertOk()
        ->assertJsonPath('meta.total', 1)
        ->assertJsonPath('donnees.0.objet_type', 'compte');
});
