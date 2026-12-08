<?php

use App\Modules\Noyau\Enums\StatutCompte;
use App\Modules\Noyau\Models\Agent;
use App\Modules\Noyau\Models\AgentAffectation;
use App\Modules\Noyau\Models\AttributionRole;
use App\Modules\Noyau\Models\CompteUtilisateur;
use App\Modules\Noyau\Models\Role;
use App\Modules\Noyau\Models\Structure;
use App\Modules\Noyau\Models\ValeurReferentiel;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

pest()->extend(TestCase::class)->use(RefreshDatabase::class)->in('Feature');

/*
 * Fabriques de données FICTIVES pour les tests.
 */

const MOT_DE_PASSE_TEST = 'MotDePasse2026';

function structure(string $code): Structure
{
    return Structure::query()->where('code', $code)->firstOrFail();
}

/** @param array<string, mixed> $attributs */
function creerAgent(string $structure = 'BUR-RB-MACRO', string $grade = 'ATA1', array $attributs = []): Agent
{
    static $numero = 100000;
    $numero++;

    $agent = Agent::query()->create($attributs + [
        'uuid' => (string) Str::uuid(),
        'matricule' => (string) $numero,
        'matricule_statut' => 'ATTRIBUE',
        'nom' => 'FICTIF',
        'postnom' => 'TEST',
        'prenom' => 'Agent'.$numero,
        'sexe' => 'M',
        'email' => "agent{$numero}@agents.pigrb.test",
        'grade_id' => array_flip(ValeurReferentiel::codes('grade'))[$grade],
        'statut' => 'ACTIF',
    ]);

    AgentAffectation::query()->create([
        'agent_id' => $agent->id,
        'structure_id' => structure($structure)->id,
        'date_debut' => '2020-01-01',
    ]);

    return $agent;
}

function creerCompte(?Agent $agent = null, StatutCompte $statut = StatutCompte::Actif, ?string $motDePasse = MOT_DE_PASSE_TEST): CompteUtilisateur
{
    $agent ??= creerAgent();

    return CompteUtilisateur::query()->create([
        'uuid' => (string) Str::uuid(),
        'agent_id' => $agent->id,
        'identifiant' => $agent->matricule ?? 'NU-'.str_pad((string) $agent->id, 6, '0', STR_PAD_LEFT),
        'mot_de_passe' => $motDePasse,
        'statut' => $statut,
    ]);
}

function attribuer(CompteUtilisateur $compte, string $role, string $perimetre = 'DEAMB', bool $sousStructures = true, string $debut = '2026-01-01', ?string $fin = null): AttributionRole
{
    return AttributionRole::query()->create([
        'uuid' => (string) Str::uuid(),
        'compte_id' => $compte->id,
        'role_id' => Role::query()->where('code', $role)->value('id'),
        'structure_id' => structure($perimetre)->id,
        'inclut_sous_structures' => $sousStructures,
        'date_debut' => $debut,
        'date_fin' => $fin,
    ]);
}

/** Compte actif d'un agent affecté à $structure, titulaire de $role sur $perimetre. */
function compteAvecRole(string $role, string $perimetre = 'DEAMB', ?string $structure = null): CompteUtilisateur
{
    $compte = creerCompte(creerAgent($structure ?? ($perimetre === 'DEAMB' ? 'DEAMB' : $perimetre)));
    attribuer($compte, $role, $perimetre);

    return $compte;
}
