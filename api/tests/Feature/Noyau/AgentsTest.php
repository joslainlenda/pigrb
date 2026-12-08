<?php

it('liste les agents du périmètre seulement, triés par nom', function () {
    $chef = compteAvecRole('CHEF_DIVISION', 'DIV-RB');
    creerAgent('BUR-RB-MACRO', 'ATA1', ['nom' => 'ZOLA']);
    creerAgent('BUR-RB-SPEC', 'AGA1', ['nom' => 'AMISI']);
    creerAgent('BUR-SR-PRIM', 'ATA1', ['nom' => 'HORS']);
    $this->actingAs($chef);

    $reponse = $this->getJson('/api/v1/noyau/agents')->assertOk();

    expect(collect($reponse->json('donnees'))->pluck('nom_complet')->map(fn ($n) => explode(' ', $n)[0])->all())
        ->toBe(['AMISI', 'FICTIF', 'ZOLA'])
        ->and($reponse->json('meta.total'))->toBe(3);
});

it('filtre par nom, matricule, structure, grade, statut et compte', function () {
    $this->actingAs(compteAvecRole('ADMIN_GENERAL'));
    $cible = creerAgent('BUR-AMB-REC', 'CB', ['nom' => 'MBUYI', 'prenom' => 'Ruth', 'matricule' => '1357913']);
    creerAgent('BUR-AMB-DEP', 'ATA2', ['nom' => 'MBUYI', 'statut' => 'INACTIF']);

    $uuids = fn (string $requete) => collect($this->getJson('/api/v1/noyau/agents?'.$requete)->assertOk()->json('donnees'))->pluck('uuid')->all();

    expect($uuids('q=mbuyi ruth'))->toBe([$cible->uuid])
        ->and($uuids('q=1 357 913'))->toBe([$cible->uuid])
        ->and($uuids('structure='.structure('BUR-AMB-REC')->uuid))->toBe([$cible->uuid])
        ->and($uuids('grade=CB'))->toBe([$cible->uuid])
        ->and($uuids('statut=INACTIF'))->not->toContain($cible->uuid)->toHaveCount(1)
        ->and(count($uuids('structure='.structure('DIV-AMB')->uuid)))->toBe(2)
        ->and($uuids('avec_compte=true'))->not->toContain($cible->uuid);
});

it('renvoie la fiche simplifiée avec son ETag', function () {
    $this->actingAs(compteAvecRole('ADMIN_GENERAL'));
    $agent = creerAgent('BUR-RB-MODEL', 'ATA1', ['matricule' => '246810', 'telephone' => '+243812345678']);
    creerCompte($agent);

    $this->getJson("/api/v1/noyau/agents/{$agent->uuid}")
        ->assertOk()
        ->assertHeader('ETag', '"1"')
        ->assertJsonPath('matricule', '246 810')
        ->assertJsonPath('grade', 'ATA1')
        ->assertJsonPath('bureau.code', 'BUR-RB-MODEL')
        ->assertJsonPath('identite.telephone', '+243 812 345 678')
        ->assertJsonPath('affectation_en_cours.date_debut', '2020-01-01')
        ->assertJsonPath('compte_utilisateur.statut', 'ACTIF')
        ->assertJsonPath('a_un_compte', true);
});

it('cache l\'existence d\'un agent hors périmètre (404)', function () {
    $this->actingAs(compteAvecRole('CHEF_DIVISION', 'DIV-RB'));

    $this->getJson('/api/v1/noyau/agents/'.creerAgent('BUR-SR-PRIM')->uuid)->assertNotFound();
});

it('refuse la liste sans la permission noyau.agent.consulter', function () {
    $this->actingAs(compteAvecRole('ADMIN_TECHNIQUE'));

    $this->getJson('/api/v1/noyau/agents')->assertForbidden();
});
