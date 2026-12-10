<?php

use App\Modules\Noyau\Enums\StatutDemande;
use Illuminate\Support\Facades\DB;

/*
 * Statistiques du tableau de bord et effectif des structures (données FICTIVES).
 */

const STATISTIQUES = '/api/v1/noyau/statistiques';

it('ne renvoie que les rubriques permises', function () {
    $this->actingAs(compteAvecRole('GEST_AGENTS'));
    $reponse = $this->getJson(STATISTIQUES)->assertOk();

    expect($reponse->json())->toHaveKeys(['demandes', 'agents'])->not->toHaveKeys(['comptes', 'journal']);

    $this->actingAs(compteAvecRole('PIGRB_LECTEUR'));
    expect(array_keys($this->getJson(STATISTIQUES)->assertOk()->json()))->toBe(['genere_le']);
});

it('compte demandes, agents acceptés, comptes et journal dans le périmètre', function () {
    $admin = compteAvecRole('ADMIN_GENERAL', 'BUR-SR-PRIM');
    $this->actingAs($admin);
    $avant = $this->getJson(STATISTIQUES)->assertOk()->json();

    creerDemande(['administratif.bureau_uuid' => structure('BUR-SR-PRIM')->uuid]);
    $ancienne = creerDemande(['administratif.bureau_uuid' => structure('BUR-SR-PRIM')->uuid]);
    $ancienne->forceFill(['soumise_le' => now()->subDays(15)])->save();
    creerDemande(['administratif.bureau_uuid' => structure('BUR-SR-PRIM')->uuid], StatutDemande::Acceptee)
        ->forceFill(['traitee_le' => now()])->save();
    // Hors périmètre : ignorée.
    creerDemande(['administratif.bureau_uuid' => structure('BUR-RB-MACRO')->uuid]);
    creerAgent('BUR-SR-PRIM');
    creerAgent('BUR-RB-MACRO');
    DB::table('audit.connexion')->insert(['compte_id' => $admin->id, 'identifiant_saisi' => $admin->identifiant, 'resultat' => 'SUCCES']);

    $apres = $this->getJson(STATISTIQUES)->assertOk()->json();

    expect($apres['demandes']['total'] - $avant['demandes']['total'])->toBe(3)
        ->and($apres['demandes']['par_statut']['EN_ATTENTE'] - $avant['demandes']['par_statut']['EN_ATTENTE'])->toBe(2)
        ->and($apres['demandes']['en_retard'] - $avant['demandes']['en_retard'])->toBe(1)
        ->and($apres['demandes']['recues']['aujourdhui'] - $avant['demandes']['recues']['aujourdhui'])->toBe(2)
        ->and($apres['agents']['total'] - $avant['agents']['total'])->toBe(1)
        ->and($apres['agents']['acceptes']['total'] - $avant['agents']['acceptes']['total'])->toBe(1)
        ->and($apres['agents']['acceptes']['aujourdhui'] - $avant['agents']['acceptes']['aujourdhui'])->toBe(1)
        ->and($apres['comptes']['connectes_aujourdhui'])->toBe(1)
        ->and($apres['journal']['par_jour'])->toHaveCount(30)
        ->and($apres['demandes']['par_jour'])->toHaveCount(30)
        ->and(end($apres['demandes']['par_jour'])['nombre'] - end($avant['demandes']['par_jour'])['nombre'])->toBe(2)
        ->and(end($apres['journal']['par_jour'])['date'])->toBe(now('Africa/Kinshasa')->toDateString());
});

it('donne l\'effectif de chaque structure', function () {
    $this->actingAs(compteAvecRole('GEST_AGENTS'));
    $effectif = fn () => collect($this->getJson('/api/v1/noyau/structures')->assertOk()->json('enfants'))
        ->firstWhere('code', 'DIV-SR')['enfants'];
    $avant = collect($effectif())->firstWhere('code', 'BUR-SR-SEC')['effectif'];

    creerAgent('BUR-SR-SEC');
    creerAgent('BUR-SR-SEC', 'ATA1', ['statut' => 'INACTIF']);

    expect(collect($effectif())->firstWhere('code', 'BUR-SR-SEC')['effectif'])->toBe($avant + 1);
});

it('présente les premiers agents de chaque structure, dans le périmètre seulement', function () {
    $bureau = fn () => collect(collect($this->getJson('/api/v1/noyau/structures')->assertOk()->json('enfants'))
        ->firstWhere('code', 'DIV-SR')['enfants'])->firstWhere('code', 'BUR-SR-TERT');
    foreach (range(1, 12) as $i) {
        creerAgent('BUR-SR-TERT');
    }
    $chef = creerAgent('BUR-SR-TERT', 'CB');

    $this->actingAs(compteAvecRole('GEST_AGENTS'));
    $apercu = $bureau()['apercu_agents'];
    expect($apercu)->toHaveCount(10)
        ->and($apercu[0]['uuid'])->toBe($chef->uuid)
        ->and($apercu[0])->toHaveKeys(['nom_complet', 'photo_url'])
        ->and($bureau()['effectif'])->toBeGreaterThanOrEqual(13);

    // Sans la consultation des agents sur ce bureau : l'effectif reste, pas les noms ni les photos.
    $this->actingAs(compteAvecRole('GEST_AGENTS', 'DIV-SSEI'));
    expect($bureau()['apercu_agents'])->toBe([]);
});

it('répartit les agents actifs par division et filtre par structure', function () {
    $this->actingAs(compteAvecRole('GEST_AGENTS'));
    $division = fn (array $stats, string $code) => collect($stats['agents']['par_division'])->firstWhere('code', $code);
    $avant = $this->getJson(STATISTIQUES)->assertOk()->json();

    creerCompte(creerAgent('BUR-SR-TERT'));
    creerAgent('BUR-SR-PRIM');
    creerAgent('DIV-SR');
    creerAgent('BUR-SR-SEC', 'ATA1', ['statut' => 'INACTIF']);
    creerDemande(['administratif.bureau_uuid' => structure('BUR-SR-PRIM')->uuid]);
    creerDemande(['administratif.bureau_uuid' => structure('BUR-RB-MACRO')->uuid]);

    $apres = $this->getJson(STATISTIQUES)->assertOk()->json();
    expect($division($apres, 'DIV-SR')['actifs'] - ($division($avant, 'DIV-SR')['actifs'] ?? 0))->toBe(3)
        ->and($division($apres, 'DIV-SR')['avec_compte'] - ($division($avant, 'DIV-SR')['avec_compte'] ?? 0))->toBe(1)
        ->and($division($apres, 'DIV-SR')['libelle'])->toBe('Sources des Recettes');

    // Filtre sur la division SR : les autres divisions disparaissent, le journal ne dépend pas du filtre.
    $filtre = $this->getJson(STATISTIQUES.'?structure='.structure('DIV-SR')->uuid)->assertOk()->json();
    expect(collect($filtre['agents']['par_division'])->pluck('code')->all())->toBe(['DIV-SR'])
        ->and($filtre['demandes']['total'])->toBeLessThan($apres['demandes']['total']);

    $this->getJson(STATISTIQUES.'?structure=pas-un-uuid')->assertUnprocessable();
});
