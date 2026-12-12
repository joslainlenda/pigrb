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
use App\Modules\Pigrb\Donnees\CycleJeu;
use App\Modules\Pigrb\Donnees\DonneesRetenues;
use App\Modules\Pigrb\Drb\CycleDrb;
use App\Modules\Pigrb\Evaluation\CycleEvaluation;
use App\Modules\Pigrb\Mesures\GestionMesures;
use App\Modules\Pigrb\Models\Drb;
use App\Modules\Pigrb\Models\FicheRisque;
use App\Modules\Pigrb\Models\JeuDonnees;
use App\Modules\Pigrb\Models\ModeleSimulation;
use App\Modules\Pigrb\Models\PassifEventuel;
use App\Modules\Pigrb\Models\VariableEconomique;
use App\Modules\Pigrb\Passifs\GestionPassifs;
use App\Modules\Pigrb\Registre\CycleFiche;
use App\Modules\Pigrb\Registre\SourcesFiche;
use App\Modules\Pigrb\Simulations\CycleSimulation;
use App\Modules\Pigrb\Simulations\GestionModeles;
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
        private readonly CycleJeu $jeux,
        private readonly DonneesRetenues $retenues,
        private readonly GestionModeles $modeles,
        private readonly CycleSimulation $simulations,
        private readonly GestionPassifs $passifs,
        private readonly CycleDrb $drb,
    ) {}

    public function dejaCharge(): bool
    {
        return Agent::query()->where('email', 'like', '%@'.self::DOMAINE)->exists();
    }

    /** Données économiques de démonstration absentes (jeu de risques chargé avant l'étape 5e). */
    public function donneesManquantes(): bool
    {
        return $this->dejaCharge() && ! JeuDonnees::query()->where('description', 'like', 'Valeurs inventées pour la démonstration%')->exists();
    }

    /** Charge les seules données économiques, au nom des comptes de démonstration existants. */
    public function chargerDonnees(): int
    {
        $comptes = [];
        foreach (['analyste', 'superviseur'] as $prenom) {
            $comptes[] = CompteUtilisateur::query()->whereHas('agent', fn ($q) => $q->where('email', $prenom.'@'.self::DOMAINE))->firstOrFail();
        }
        $precedent = Auth::user();
        $jeux = DB::transaction(fn (): int => $this->donnees(...$comptes));
        $precedent === null ? Auth::forgetUser() : Auth::setUser($precedent);

        return $jeux;
    }

    /** Modèle et simulations de démonstration absents (jeu chargé avant l'étape 5f). */
    public function simulationsManquantes(): bool
    {
        return $this->dejaCharge() && ! ModeleSimulation::query()->where('code', JeuDemonstration::MODELE['code'])->exists();
    }

    /** Charge le seul modèle et les simulations, au nom des comptes de démonstration (créés au besoin). */
    public function chargerSimulations(): int
    {
        $comptes = [];
        foreach ([['PIGRB_ADMIN', 'Administrateur', 'DIV-RB', 'CB'], ['PIGRB_ANALYSTE', 'Analyste', 'BUR-RB-SPEC', 'CB'], ['PIGRB_SUPERVISEUR', 'Superviseur', 'DIV-RB', 'CD']] as [$role, $prenom, $structure, $grade]) {
            $comptes[] = CompteUtilisateur::query()->whereHas('agent', fn ($q) => $q->where('email', strtolower($prenom).'@'.self::DOMAINE))->first()
                ?? $this->compte($role, $prenom, $structure, $grade);
        }
        $precedent = Auth::user();
        $nombre = DB::transaction(fn (): int => $this->simulations(...$comptes));
        $precedent === null ? Auth::forgetUser() : Auth::setUser($precedent);

        return $nombre;
    }

    /** Passifs éventuels de démonstration absents (jeu chargé avant l'étape 5g). */
    public function passifsManquants(): bool
    {
        return $this->dejaCharge() && ! PassifEventuel::query()->where('intitule', JeuDemonstration::PASSIFS[0]['intitule'])->exists();
    }

    /** Charge les seuls passifs éventuels, au nom de l'analyste de démonstration (créé au besoin). */
    public function chargerPassifs(): int
    {
        $analyste = CompteUtilisateur::query()->whereHas('agent', fn ($q) => $q->where('email', 'analyste@'.self::DOMAINE))->first()
            ?? $this->compte('PIGRB_ANALYSTE', 'Analyste', 'BUR-RB-SPEC', 'CB');
        $precedent = Auth::user();
        $nombre = DB::transaction(fn (): int => $this->passifsEventuels($analyste));
        $precedent === null ? Auth::forgetUser() : Auth::setUser($precedent);

        return $nombre;
    }

    /** DRB de démonstration absente (jeu chargé avant l'étape 5h). */
    public function drbManquante(): bool
    {
        return $this->dejaCharge() && ! Drb::query()->where('intitule', JeuDemonstration::DRB['intitule'])->exists();
    }

    /** Charge la seule DRB, au nom de l'analyste et du superviseur de démonstration (créés au besoin). */
    public function chargerDrb(): string
    {
        $comptes = [];
        foreach ([['PIGRB_ANALYSTE', 'Analyste', 'BUR-RB-SPEC', 'CB'], ['PIGRB_SUPERVISEUR', 'Superviseur', 'DIV-RB', 'CD']] as [$role, $prenom, $structure, $grade]) {
            $comptes[] = CompteUtilisateur::query()->whereHas('agent', fn ($q) => $q->where('email', strtolower($prenom).'@'.self::DOMAINE))->first()
                ?? $this->compte($role, $prenom, $structure, $grade);
        }
        $precedent = Auth::user();
        $reference = DB::transaction(fn (): string => $this->declaration(...$comptes));
        $precedent === null ? Auth::forgetUser() : Auth::setUser($precedent);

        return $reference;
    }

    /** @return array{fiches: int, evaluations: int, mesures: int, alertes: int, jeux: int, simulations: int, passifs: int, drb: string} */
    public function charger(): array
    {
        $bilan = ['fiches' => 0, 'evaluations' => 0, 'mesures' => 0, 'alertes' => 0, 'jeux' => 0, 'simulations' => 0, 'passifs' => 0, 'drb' => ''];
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

            // L'agent de saisie est limité au registre : jeux et passifs sont saisis par l'analyste.
            $bilan['jeux'] = $this->donnees($analyste, $superviseur);
            $administrateur = $this->compte('PIGRB_ADMIN', 'Administrateur', 'DIV-RB', 'CB');
            $bilan['simulations'] = $this->simulations($administrateur, $analyste, $superviseur);
            $bilan['passifs'] = $this->passifsEventuels($analyste);
            $bilan['drb'] = $this->declaration($analyste, $superviseur);
        });

        $bilan['alertes'] = $this->alertes->executer()['nouvelles'];
        $precedent === null ? Auth::forgetUser() : Auth::setUser($precedent);

        return $bilan;
    }

    /** Données économiques : deux jeux validés (dont un divergent, arbitré en partie) et un soumis. */
    private function donnees(CompteUtilisateur $analyste, CompteUtilisateur $superviseur): int
    {
        $jeux = [
            ['MIN_BUDGET', 'Cadrage macroéconomique et TOFE (démonstration)', JeuDemonstration::SERIES, true],
            ['FMI', 'Perspectives économiques, édition d\'octobre (démonstration)', JeuDemonstration::SECONDE_SOURCE, true],
            ['BCC', 'Cours des matières premières (démonstration)', JeuDemonstration::EN_ATTENTE, false],
        ];
        foreach ($jeux as [$source, $libelle, $series, $valider]) {
            $observations = [];
            foreach ($series as $variable => $valeurs) {
                foreach ($valeurs as $annee => $valeur) {
                    $observations[] = [
                        'variable' => $variable, 'periode' => (string) $annee, 'valeur' => $valeur,
                        'nature' => $annee >= 2026 ? 'PREVISION' : ($annee === 2025 ? 'ESTIMATION' : 'REALISATION'),
                    ];
                }
            }
            Auth::setUser($analyste);
            $jeu = $this->jeux->creer($analyste, [
                'source_code' => $source, 'libelle' => $libelle, 'date_publication' => '2026-10-15',
                'description' => 'Valeurs inventées pour la démonstration ; elles ne proviennent pas de la source citée.',
                'observations' => $observations,
            ]);
            $this->jeux->transition($analyste, $jeu, 'soumettre', null);
            if ($valider) {
                Auth::setUser($superviseur);
                $this->jeux->transition($superviseur, $jeu->refresh(), 'valider', null);
            }
        }

        // La dette 2025 est arbitrée ; le PIB nominal 2025 reste à arbitrer.
        Auth::setUser($superviseur);
        $dette = VariableEconomique::query()->where('code', 'DETTE_PUBLIQUE')->firstOrFail();
        $retenue = collect($this->retenues->pour($dette->id, '2025')['candidates'])->first(fn ($o) => $o->jeu->source->code === 'MIN_BUDGET');
        if ($retenue !== null) {
            $this->retenues->arbitrer($superviseur, $dette, '2025', [
                'observation_uuid' => $retenue->uuid,
                'justification' => 'Encours arrêté par la DGDP, plus récent que l\'estimation de la seconde source (démonstration).',
            ]);
        }

        return count($jeux);
    }

    /** Modèle de transmission fictif et simulations exécutées (l'une validée, l'autre en brouillon). */
    private function simulations(CompteUtilisateur $administrateur, CompteUtilisateur $analyste, CompteUtilisateur $superviseur): int
    {
        Auth::setUser($administrateur);
        $this->modeles->creer($administrateur, JeuDemonstration::MODELE);

        foreach (JeuDemonstration::SIMULATIONS as $s) {
            $hypotheses = [];
            // Les deux simulations couvrent 2026-2028 : les hypothèses (2027 et 2028) sont toutes dans la période.
            foreach (JeuDemonstration::HYPOTHESES as $variable => $valeurs) {
                foreach ($valeurs as $annee => $valeur) {
                    $hypotheses[] = ['variable' => $variable, 'annee' => $annee, 'valeur' => $valeur, 'justification' => 'Hypothèse fictive au-delà des séries (démonstration).'];
                }
            }
            $risque = FicheRisque::query()->where('intitule', $s['risque'])->where('statut_circuit', '!=', 'BROUILLON')->value('uuid');
            Auth::setUser($analyste);
            $simulation = $this->simulations->creer($analyste, [
                'intitule' => $s['intitule'],
                'description' => $s['description'].' Données de démonstration fictives.',
                'type' => $s['type'],
                'modele_code' => JeuDemonstration::MODELE['code'],
                'annee_debut' => $s['debut'],
                'annee_fin' => $s['fin'],
                'chocs' => $s['chocs'],
                'hypotheses' => $hypotheses,
                'risques' => $risque === null ? [] : [$risque],
            ]);
            $this->simulations->executer($analyste, $simulation->refresh());
            if ($s['valider']) {
                $this->simulations->transition($analyste, $simulation->refresh(), 'soumettre', null);
                Auth::setUser($superviseur);
                $this->simulations->transition($superviseur, $simulation->refresh(), 'valider', null);
            }
        }

        return count(JeuDemonstration::SIMULATIONS);
    }

    /** Passifs éventuels fictifs : garanties, PPP et contentieux, dont un appelé en partie et un éteint. */
    private function passifsEventuels(CompteUtilisateur $auteur): int
    {
        Auth::setUser($auteur);
        foreach (JeuDemonstration::PASSIFS as $p) {
            $fiche = $p['risque'] === null ? null
                : FicheRisque::query()->where('intitule', $p['risque'])->where('statut_circuit', '!=', 'BROUILLON')->value('uuid');
            $passif = $this->passifs->creer($auteur, [
                'intitule' => $p['intitule'],
                'nature' => $p['nature'],
                'description' => $p['description'].' Données de démonstration fictives.',
                'beneficiaire' => $p['beneficiaire'],
                'institution' => $p['institution'],
                'fondement' => $p['fondement'],
                'date_octroi' => $p['date_octroi'],
                'date_echeance' => $p['date_echeance'],
                'montant_maximal' => $p['montant_maximal'],
                'probabilite_appel' => $p['probabilite_appel'],
                'justification_probabilite' => $p['justification_probabilite'],
                'source' => 'Valeurs inventées pour la démonstration',
                'periode_reference' => JeuDemonstration::PERIODE,
                'fiche_uuid' => $fiche,
            ]);
            if ($p['appel'] !== null) {
                $this->passifs->transition($auteur, $passif->refresh(), 'appeler', 'Premier appel partiel de la garantie (démonstration).', $p['appel']);
            }
            if ($p['eteindre']) {
                $this->passifs->transition($auteur, $passif->refresh(), 'eteindre', 'Crédit remboursé à l\'échéance (démonstration).', null);
            }
        }

        return count(JeuDemonstration::PASSIFS);
    }

    /** DRB fictive : sélection des critères plus un ajout motivé, produite, soumise et validée. */
    private function declaration(CompteUtilisateur $analyste, CompteUtilisateur $superviseur): string
    {
        Auth::setUser($analyste);
        $drb = $this->drb->creer($analyste, [
            'exercice' => JeuDemonstration::DRB['exercice'],
            'intitule' => JeuDemonstration::DRB['intitule'],
            'synthese' => JeuDemonstration::DRB['synthese'],
        ]);
        $ajout = FicheRisque::query()->where('intitule', JeuDemonstration::DRB['ajout'])->where('statut_circuit', 'VALIDE')->value('uuid');
        if (is_string($ajout)) {
            $this->drb->decider($analyste, $drb, $ajout, true, JeuDemonstration::DRB['motif_ajout']);
        }
        $this->drb->produire($analyste, $drb->refresh());
        $this->drb->transition($analyste, $drb->refresh(), 'soumettre', null);
        Auth::setUser($superviseur);
        $this->drb->transition($superviseur, $drb->refresh(), 'valider', null);

        return $drb->reference;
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
