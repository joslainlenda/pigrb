<?php

use App\Modules\Noyau\Demandes\SaisieDemande;
use App\Modules\Noyau\Enums\StatutCompte;
use App\Modules\Noyau\Enums\StatutDemande;
use App\Modules\Noyau\Models\Agent;
use App\Modules\Noyau\Models\AgentAffectation;
use App\Modules\Noyau\Models\AttributionRole;
use App\Modules\Noyau\Models\CompteUtilisateur;
use App\Modules\Noyau\Models\DemandeEnregistrement;
use App\Modules\Noyau\Models\DemandeHistorique;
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

/** Saisie complète et valide du formulaire public (personne FICTIVE). */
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

/**
 * Demande créée directement en base (sans passer par le formulaire public et son défi).
 *
 * @param  array<string, mixed>  $remplacements
 */
function creerDemande(array $remplacements = [], StatutDemande $statut = StatutDemande::EnAttente): DemandeEnregistrement
{
    ['donnees' => $donnees, 'bureau' => $bureau] = app(SaisieDemande::class)->valider(saisieDemande($remplacements));

    $demande = DemandeEnregistrement::query()->create([
        'uuid' => (string) Str::uuid(),
        'numero_suivi' => 'DE-2026-'.strtoupper(Str::random(4)).'-'.strtoupper(Str::random(4)),
        'statut' => $statut,
        'cle_idempotence' => (string) Str::uuid(),
        'soumise_le' => now(),
    ] + SaisieDemande::colonnes($donnees, $bureau));

    DemandeHistorique::query()->create([
        'demande_id' => $demande->id,
        'statut_apres' => StatutDemande::EnAttente,
        'commentaire' => 'Demande soumise par le formulaire public.',
        'cree_par' => null,
    ]);

    return $demande;
}
