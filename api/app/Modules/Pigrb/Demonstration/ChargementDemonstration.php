<?php

namespace App\Modules\Pigrb\Demonstration;

use App\Modules\Noyau\Enums\StatutCompte;
use App\Modules\Noyau\Models\Agent;
use App\Modules\Noyau\Models\AgentAffectation;
use App\Modules\Noyau\Models\AttributionRole;
use App\Modules\Noyau\Models\CompteUtilisateur;
use App\Modules\Noyau\Models\Role;
use App\Modules\Noyau\Models\Structure;
use App\Modules\Noyau\Models\ValeurReferentiel;
use App\Modules\Pigrb\Alertes\ControleAlertes;
use App\Modules\Pigrb\Evaluation\CycleEvaluation;
use App\Modules\Pigrb\Mesures\GestionMesures;
use App\Modules\Pigrb\Registre\CycleFiche;
use App\Modules\Pigrb\Registre\SourcesFiche;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Charge le jeu de démonstration FICTIF en passant par les services du module (circuit,
 * calcul, mesures, alertes) : les données sont celles qu'aurait produites l'application.
 * Les actions sont faites par quatre comptes de démonstration sans mot de passe (ils ne
 * peuvent pas se connecter), rattachés à des agents fictifs créés pour l'occasion.
 */
final class ChargementDemonstration
{
    /** Domaine des adresses des agents de démonstration : sert aussi à reconnaître le jeu chargé. */
    public const DOMAINE = 'demonstration.pigrb.test';

    public function __construct(
        private readonly CycleFiche $fiches,
        private readonly SourcesFiche $sources,
        private readonly CycleEvaluation $evaluations,
        private readonly GestionMesures $mesures,
        private readonly ControleAlertes $alertes,
    ) {}

    public function dejaCharge(): bool
    {
        return Agent::query()->where('email', 'like', '%@'.self::DOMAINE)->exists();
    }

    /** @return array{fiches: int, evaluations: int, mesures: int, alertes: int} */
    public function charger(): array
    {
        $bilan = ['fiches' => 0, 'evaluations' => 0, 'mesures' => 0, 'alertes' => 0];
        $precedent = Auth::user();

        DB::transaction(function () use (&$bilan): void {
            $saisie = $this->compte('PIGRB_SAISIE', 'Saisie', 'BUR-RB-MACRO', 'ATA1');
            $analyste = $this->compte('PIGRB_ANALYSTE', 'Analyste', 'BUR-RB-SPEC', 'CB');
            $superviseur = $this->compte('PIGRB_SUPERVISEUR', 'Superviseur', 'DIV-RB', 'CD');

            foreach (JeuDemonstration::risques() as $risque) {
                Auth::setUser($saisie);
                $fiche = $this->fiches->creer($saisie, [
                    'intitule' => $risque['intitule'],
                    'description' => $risque['description'].' Données de démonstration fictives.',
                    'date_identification' => $risque['identifie_le'],
                    'structure_uuid' => Structure::query()->where('code', $risque['structure'])->value('uuid'),
                    'origine_identification' => 'Veille de la division Risques budgétaires (démonstration)',
                    'famille_code' => $risque['famille'],
                    'categorie_code' => $risque['categorie'],
                    'nature_origine_code' => $risque['origine'],
                    'nature_mode_code' => $risque['mode'],
                    'nature_caractere_code' => $risque['caractere'],
                    'horizon_temporel' => $risque['horizon'],
                    'periode_reference' => JeuDemonstration::PERIODE,
                    'tendance' => $risque['tendance'],
                    'facteurs_declencheurs' => $risque['facteurs'],
                    'canaux_transmission' => $risque['canaux'],
                ]);
                $bilan['fiches']++;
                $this->sources->ajouter($saisie, $fiche, [
                    'type' => 'EN_LIGNE',
                    'institution' => 'Source fictive de démonstration',
                    'url' => 'https://exemple.cd/demonstration',
                    'date_consultation' => $risque['identifie_le'],
                ], null);

                $cloturer = $risque['etat'] === 'CLOTURE';
                $etapes = match ($risque['etat']) {
                    'BROUILLON' => [],
                    'SOUMIS' => [[$saisie, 'soumettre', null]],
                    'A_CORRIGER' => [[$saisie, 'soumettre', null], [$analyste, 'demander_correction', 'Précisez les canaux de transmission et ajoutez une source chiffrée.']],
                    'VALIDE_TECHNIQUE' => [[$saisie, 'soumettre', null], [$analyste, 'valider_technique', null]],
                    default => [[$saisie, 'soumettre', null], [$analyste, 'valider_technique', null], [$superviseur, 'valider', null]],
                };
                foreach ($etapes as [$acteur, $action, $motif]) {
                    Auth::setUser($acteur);
                    $this->fiches->transition($acteur, $fiche->refresh(), $action, $motif);
                }

                foreach ($risque['evaluations'] as [$date, $probabilite, $impacts, $statut, $residuel, $type]) {
                    Auth::setUser($analyste);
                    $evaluation = $this->evaluations->creer($analyste, $fiche->refresh(), array_filter([
                        'type' => $type,
                        'periode' => JeuDemonstration::PERIODE,
                        'date_evaluation' => $date,
                        'evenement_declencheur' => $type === 'EVENEMENTIELLE' ? 'Évolution défavorable observée en cours d\'année (démonstration).' : null,
                        'probabilite' => $probabilite,
                        'methode_estimation' => 'Jugement d\'experts',
                        'source_probabilite' => 'Atelier de la division RB (démonstration)',
                        'niveau_confiance' => 'MOYEN',
                        'justification' => 'Estimation de démonstration, fondée sur des montants fictifs.',
                        'impacts' => array_map(fn (string $nature, float|int $montant) => [
                            'nature' => $nature, 'montant' => $montant, 'pib' => JeuDemonstration::PIB,
                            'periode_pib' => JeuDemonstration::PERIODE, 'sens' => 'DEFAVORABLE',
                        ], array_keys($impacts), array_values($impacts)),
                        'probabilite_residuelle' => $residuel[0] ?? null,
                        'justification_probabilite_residuelle' => $residuel === null ? null : 'Effet attendu des mesures d\'atténuation (démonstration).',
                        'montant_residuel' => $residuel[1] ?? null,
                        'justification_impact_residuel' => $residuel === null ? null : 'Exposition réduite par les mesures (démonstration).',
                        'sources' => [],
                    ], fn ($v) => $v !== null));
                    $bilan['evaluations']++;
                    $this->evaluations->transition($analyste, $evaluation, 'soumettre', null);
                    if ($statut === 'VALIDEE') {
                        Auth::setUser($superviseur);
                        $this->evaluations->transition($superviseur, $evaluation->refresh(), 'valider', null);
                    }
                }

                foreach ($risque['mesures'] as $m) {
                    Auth::setUser($analyste);
                    $mesure = $this->mesures->creer($analyste, $fiche->refresh(), [
                        'intitule' => $m['intitule'],
                        'description' => $m['description'],
                        'responsable' => 'Direction fictive',
                        'institution' => 'Ministère du Budget (démonstration)',
                        'date_debut' => $m['debut'],
                        'date_fin_prevue' => $m['fin'],
                        'cout_estime' => $m['cout'],
                        'periode_cout' => JeuDemonstration::PERIODE,
                        'statut' => $m['suivis'] === [] ? 'PLANIFIEE' : 'EN_COURS',
                    ]);
                    $bilan['mesures']++;
                    foreach ($m['suivis'] as [$date, $statut, $avancement, $cout, $commentaire]) {
                        $this->mesures->suivre($analyste, $mesure->refresh(), [
                            'date_suivi' => $date, 'statut' => $statut, 'avancement' => $avancement,
                            'cout_execute' => $cout, 'commentaire' => $commentaire,
                        ]);
                    }
                }

                if ($cloturer) {
                    Auth::setUser($superviseur);
                    $this->fiches->transition($superviseur, $fiche->refresh(), 'cloturer', 'Événement passé : risque éteint (démonstration).');
                }
            }
        });

        $bilan['alertes'] = $this->alertes->executer()['nouvelles'];
        $precedent === null ? Auth::forgetUser() : Auth::setUser($precedent);

        return $bilan;
    }

    /** Compte de démonstration titulaire de $role sur toute la DEAMB. */
    private function compte(string $role, string $prenom, string $structure, string $grade): CompteUtilisateur
    {
        $agent = Agent::query()->create([
            'uuid' => (string) Str::uuid(),
            'matricule' => null,
            'matricule_statut' => 'NON_ATTRIBUE',
            'nom' => 'DEMONSTRATION',
            'postnom' => 'PIGRB',
            'prenom' => $prenom,
            'sexe' => 'F',
            'email' => strtolower($prenom).'@'.self::DOMAINE,
            'grade_id' => array_flip(ValeurReferentiel::codes('grade'))[$grade],
            'statut' => 'ACTIF',
        ]);
        AgentAffectation::query()->create([
            'agent_id' => $agent->id,
            'structure_id' => Structure::query()->where('code', $structure)->value('id'),
            'date_debut' => '2026-01-01',
        ]);
        $compte = CompteUtilisateur::query()->create([
            'uuid' => (string) Str::uuid(),
            'agent_id' => $agent->id,
            'identifiant' => 'NU-'.str_pad((string) $agent->id, 6, '0', STR_PAD_LEFT),
            'mot_de_passe' => null,
            'statut' => StatutCompte::Actif,
        ]);
        AttributionRole::query()->create([
            'uuid' => (string) Str::uuid(),
            'compte_id' => $compte->id,
            'role_id' => Role::query()->where('code', $role)->value('id'),
            'structure_id' => Structure::query()->where('code', 'DEAMB')->value('id'),
            'inclut_sous_structures' => true,
            'date_debut' => '2026-01-01',
        ]);

        return $compte;
    }
}
