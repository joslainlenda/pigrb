<?php

use App\Modules\Noyau\Models\Agent;
use App\Modules\Noyau\Models\AgentCompteBancaire;
use App\Modules\Noyau\Models\EvenementAudit;
use App\Modules\Noyau\Models\ValeurReferentiel;
use App\Modules\Noyau\Reprise\LecteurDump;
use App\Modules\Noyau\Reprise\RepriseAncienne;

/** Dump et correspondances FICTIFS. */
const DUMP_FICTIF = __DIR__.'/../../Fixtures/reprise/ancienne_base_fictive.sql';
const CORRESPONDANCES_FICTIVES = __DIR__.'/../../Fixtures/reprise/correspondances.json';

function codeReferentiel(string $table, ?int $id): ?string
{
    return $id === null ? null : ValeurReferentiel::codes($table)[$id];
}

it('lit les INSERT du dump, avec ou sans liste de colonnes, et leurs échappements', function () {
    $tables = LecteurDump::lire(DUMP_FICTIF, ['agents', 'enfants', 'divisions']);

    expect($tables['agents'])->toHaveCount(5)
        ->and($tables['agents'][0]['name'])->toBe("n'fictif")
        ->and($tables['agents'][0]['address'])->toBe("Avenue Fictive 1;\nGombe")
        ->and($tables['agents'][0]['prime_direction'])->toBeNull()
        ->and($tables['enfants'])->toHaveCount(3)
        ->and($tables['enfants'][2]['agent_id'])->toBe('11')
        ->and($tables['divisions'][1]['description'])->toBe('Risques budgétaires');
});

it('n\'écrit rien à blanc et signale ce qu\'il ne reconnaît pas', function () {
    $avant = Agent::query()->count();

    $this->artisan('noyau:reprise', ['dump' => DUMP_FICTIF])
        ->expectsOutputToContain('Exécution à blanc')
        ->expectsOutputToContain('Bureau X')
        ->expectsOutputToContain('« Attaché 1ère cl. » (1)')
        ->assertSuccessful();

    expect(Agent::query()->count())->toBe($avant)
        ->and(EvenementAudit::query()->where('action', 'noyau.reprise.executer')->exists())->toBeFalse();
});

it('reprend les agents, leur affectation, leur famille, leurs éléments perçus et leur compte', function () {
    $rapport = app(RepriseAncienne::class)->executer(DUMP_FICTIF, null, true);

    expect($rapport->compteurs)->toMatchArray([
        'agents_lus' => 5, 'agents_crees' => 2, 'agents_ignores' => 3, 'enfants' => 2,
        'elements_remuneration' => 5, 'comptes_bancaires' => 1, 'transferts' => 1, 'photos_non_reprises' => 1,
    ])
        ->and($rapport->ignores)->toMatchArray([
            'structure non reconnue' => ['13', '15'],
            'matricule déjà présent dans la nouvelle base' => ['14'],
        ])
        ->and($rapport->structuresInconnues)->toBe(['divisions' => ['3' => 'Division fantôme'], 'bureaux' => ['9' => 'Bureau X']]);

    $agent = Agent::query()->where('id_ancien', '11')->firstOrFail();
    expect($agent->only(['matricule', 'nom', 'postnom', 'prenom', 'sexe', 'telephone', 'email', 'contact_famille', 'nombre_enfants']))->toBe([
        'matricule' => '123456', 'nom' => "N'FICTIF", 'postnom' => 'TESTEUR', 'prenom' => 'Jean-Paul', 'sexe' => 'M',
        'telephone' => '+243812345678', 'email' => 'jp.fictif@exemple.test', 'contact_famille' => '+243990000001', 'nombre_enfants' => 2,
    ])
        ->and($agent->date_naissance?->toDateString())->toBe('1980-03-15')
        ->and(codeReferentiel('grade', $agent->grade_id))->toBe('CB')
        ->and(codeReferentiel('grade', $agent->grade_engagement_id))->toBe('ATA2')
        ->and(codeReferentiel('niveau_etudes', $agent->niveau_etudes_id))->toBe('LICENCE')
        ->and(codeReferentiel('etat_civil', $agent->etat_civil_id))->toBe('MARIE')
        ->and(codeReferentiel('position_administrative', $agent->position_administrative_id))->toBe('ACTIVITE')
        ->and($agent->besoin_formation)->toBeTrue()
        ->and($agent->affectationEnCours?->structure->code)->toBe('BUR-SR-PRIM')
        ->and($agent->affectationEnCours?->date_debut->toDateString())->toBe('2011-05-02')
        ->and($agent->enfants->pluck('nom_complet')->sort()->values()->all())->toBe(['ENFANT FICTIF DEUX', 'ENFANT FICTIF UN'])
        ->and($agent->elementsEnCours->map(fn ($e) => codeReferentiel('type_element_remuneration', $e->type_id))->sort()->values()->all())
        ->toBe(['FRAP', 'SALAIRE_BASE']);

    /** @var AgentCompteBancaire $compte */
    $compte = $agent->comptesBancaires->first();
    expect($compte->numero())->toBe('000123456789')
        ->and($compte->principal)->toBeTrue()
        ->and($agent->transferts()->first()?->commentaire)->toContain('mobilité : Oui');

    $deux = Agent::query()->where('id_ancien', '12')->firstOrFail();
    expect($deux->matricule_statut)->toBe('NON_ATTRIBUE')
        ->and($deux->statut->value)->toBe('INACTIF')
        ->and($deux->date_naissance)->toBeNull()
        ->and($deux->telephone)->toBeNull()
        ->and($deux->grade_id)->toBeNull()
        ->and($deux->affectationEnCours?->structure->code)->toBe('DIV-RB')
        ->and($deux->transferts()->exists())->toBeFalse()
        ->and($rapport->valeursInconnues['grade'])->toBe(['Attaché 1ère cl.' => 1])
        ->and($rapport->avertissements['date de naissance illisible, non reprise'])->toBe(['12'])
        ->and(EvenementAudit::query()->where('action', 'noyau.reprise.executer')->count())->toBe(1);
});

it('est idempotente et complète les écartés grâce au fichier de correspondances', function () {
    $reprise = app(RepriseAncienne::class);
    $reprise->executer(DUMP_FICTIF, null, true);

    $rapport = $reprise->executer(DUMP_FICTIF, CORRESPONDANCES_FICTIVES, true);

    expect($rapport->compteurs)->toMatchArray(['agents_deja_repris' => 2, 'agents_crees' => 1, 'agents_ignores' => 2])
        ->and(Agent::query()->where('id_ancien', '15')->firstOrFail()->affectationEnCours?->structure->code)->toBe('BUR-SR-SEC')
        ->and(Agent::query()->whereIn('id_ancien', ['11', '12', '15'])->count())->toBe(3);
});

it('refuse un fichier introuvable sans rien écrire', function () {
    $this->artisan('noyau:reprise', ['dump' => '/inexistant.sql', '--executer' => true])
        ->expectsOutputToContain('Fichier illisible')
        ->assertFailed();
});
