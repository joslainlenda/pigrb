<?php

namespace App\Modules\Noyau\Demandes;

use App\Modules\Noyau\Audit\Journal;
use App\Modules\Noyau\Enums\StatutAgent;
use App\Modules\Noyau\Enums\StatutDemande;
use App\Modules\Noyau\Mail\ComplementDemande;
use App\Modules\Noyau\Models\Agent;
use App\Modules\Noyau\Models\AgentAffectation;
use App\Modules\Noyau\Models\CompteUtilisateur;
use App\Modules\Noyau\Models\DemandeEnregistrement;
use App\Modules\Noyau\Models\DemandeHistorique;
use App\Modules\Noyau\Models\ValeurReferentiel;
use App\Modules\Noyau\Support\Dates;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

/**
 * Cycle de vie d'une demande :
 * EN_ATTENTE → EN_VERIFICATION (prise en charge) → A_COMPLETER (complément) | ACCEPTEE | REJETEE.
 * Le demandeur qui complète la ramène à EN_ATTENTE. Toute étape est inscrite à l'historique
 * de la demande et au journal d'audit.
 */
final class CycleDemande
{
    /** Statuts de départ autorisés pour chaque action. */
    public const DEPARTS = [
        'prendre_en_charge' => [StatutDemande::EnAttente],
        'demander_complement' => [StatutDemande::EnVerification],
        'accepter' => [StatutDemande::EnVerification],
        'rejeter' => [StatutDemande::EnAttente, StatutDemande::EnVerification, StatutDemande::ACompleter],
    ];

    public function __construct(
        private readonly Journal $journal,
        private readonly SaisieDemande $saisie,
    ) {}

    public function prendreEnCharge(DemandeEnregistrement $demande): void
    {
        $this->exigerDepart($demande, 'prendre_en_charge');
        $this->changerStatut($demande, StatutDemande::EnVerification, 'prendre_en_charge', 'Demande prise en charge.');
    }

    /** Envoie au demandeur un lien de complément valable 20 jours, à usage unique. */
    public function demanderComplement(DemandeEnregistrement $demande, string $motif): void
    {
        $this->exigerDepart($demande, 'demander_complement');

        $jeton = Str::random(64);
        $jours = (int) (is_numeric(config('noyau.demandes.jours_complement')) ? config('noyau.demandes.jours_complement') : 20);
        $expire = now()->addDays($jours);

        $this->changerStatut($demande, StatutDemande::ACompleter, 'demander_complement', $motif, [
            'motif_decision' => $motif,
            'jeton_complement' => hash('sha256', $jeton),
            'jeton_complement_expire_le' => $expire,
        ]);

        $base = config('app.frontend_url');
        $lien = (is_string($base) ? rtrim($base, '/') : '').'/enregistrement?jeton='.$jeton;
        Mail::to($demande->email)->send(new ComplementDemande(
            $demande->nomComplet(), $demande->numero_suivi, $motif, $lien, $expire->setTimezone(Dates::FUSEAU)->format('d/m/Y'),
        ));
    }

    public function rejeter(CompteUtilisateur $moi, DemandeEnregistrement $demande, string $motif): void
    {
        $this->exigerDepart($demande, 'rejeter');
        $this->exigerSeparation($moi, $demande);
        $this->changerStatut($demande, StatutDemande::Rejetee, 'rejeter', $motif, [
            'motif_decision' => $motif,
            'jeton_complement' => null,
            'jeton_complement_expire_le' => null,
            'traitee_par' => $moi->id,
            'traitee_le' => now(),
        ]);
    }

    /**
     * Accepte la demande : CREATION crée la fiche agent et son affectation ; FUSION complète une
     * fiche existante sans rien écraser. Les blocs que la fiche simplifiée ne porte pas encore
     * (formation, famille, rémunération, comptes) restent dans la demande pour le module Agents.
     */
    public function accepter(CompteUtilisateur $moi, DemandeEnregistrement $demande, string $decision, ?Agent $cible): Agent
    {
        $this->exigerDepart($demande, 'accepter');
        $this->exigerSeparation($moi, $demande);

        return DB::transaction(function () use ($moi, $demande, $decision, $cible): Agent {
            [$agent, $commentaire] = $decision === 'FUSION' && $cible !== null
                ? $this->fusionner($demande, $cible)
                : [$this->creerAgent($demande), 'Fiche agent créée.'];

            $this->changerStatut($demande, StatutDemande::Acceptee, 'accepter', $commentaire, [
                'decision' => $decision,
                'agent_id' => $agent->id,
                'motif_decision' => null,
                'traitee_par' => $moi->id,
                'traitee_le' => now(),
            ], ['decision' => $decision, 'agent' => $agent->uuid]);

            return $agent;
        });
    }

    /**
     * Corrige une demande en vérification. La valeur soumise et la valeur corrigée sont gardées
     * dans l'historique (les numéros de compte n'y figurent que par leurs 4 derniers chiffres).
     *
     * @param  array<mixed>  $corrections
     */
    public function corriger(DemandeEnregistrement $demande, array $corrections, string $commentaire, bool $gereSensible): void
    {
        if ($demande->statut !== StatutDemande::EnVerification) {
            throw new ConflictHttpException('Seule une demande en vérification peut être corrigée.');
        }

        $corrections['comptes_bancaires'] = $this->comptesCorriges($demande, $corrections['comptes_bancaires'] ?? [], $gereSensible);
        ['donnees' => $donnees, 'bureau' => $bureau] = $this->saisie->valider($corrections);

        $ecarts = self::ecarts(self::comparable($demande->donnees), self::comparable($donnees));
        if ($ecarts === []) {
            throw ValidationException::withMessages(['corrections' => 'Aucune valeur n\'a été modifiée.']);
        }

        DB::transaction(function () use ($demande, $donnees, $bureau, $ecarts, $commentaire): void {
            $demande->fill(SaisieDemande::colonnes($donnees, $bureau))->save();
            DemandeHistorique::query()->create([
                'demande_id' => $demande->id,
                'statut_avant' => $demande->statut,
                'statut_apres' => $demande->statut,
                'commentaire' => $commentaire,
                'corrections' => $ecarts,
            ]);
            $this->journal->enregistrer('noyau.demande.corriger', 'demande', $demande->uuid,
                ['champs' => array_keys($ecarts)], ['commentaire' => $commentaire]);
        });
    }

    /**
     * Comptes à valider : un numéro laissé masqué (« •••• 4821 ») garde sa valeur chiffrée ;
     * sans noyau.agent.gerer_sensible, les comptes soumis sont conservés tels quels.
     *
     * @return list<array<string, mixed>>
     */
    private function comptesCorriges(DemandeEnregistrement $demande, mixed $saisis, bool $gereSensible): array
    {
        /** @var list<array<string, mixed>> $existants */
        $existants = $demande->donnees['comptes_bancaires'] ?? [];
        $enClair = array_map(fn (array $c) => [
            'banque_code' => $c['banque_code'] ?? null,
            'numero' => PresentationDemande::numeroEnClair($c),
            'principal' => (bool) ($c['principal'] ?? false),
        ], $existants);

        if (! $gereSensible || ! is_array($saisis)) {
            return $enClair;
        }

        $resultat = [];
        foreach ($saisis as $compte) {
            if (! is_array($compte)) {
                continue;
            }
            $numero = $compte['numero'] ?? null;
            if (is_string($numero) && str_starts_with($numero, '•')) {
                $fin = substr(preg_replace('/\D/', '', $numero) ?? '', -4);
                $origine = array_values(array_filter($existants, fn (array $c) => ($c['numero_fin'] ?? null) === $fin))[0] ?? null;
                $compte['numero'] = $origine !== null ? PresentationDemande::numeroEnClair($origine) : '';
            }
            $resultat[] = [
                'banque_code' => $compte['banque_code'] ?? null,
                'numero' => $compte['numero'] ?? null,
                'principal' => $compte['principal'] ?? false,
            ];
        }

        return $resultat;
    }

    /** @return array{0: Agent, 1: string} */
    private function fusionner(DemandeEnregistrement $demande, Agent $agent): array
    {
        $identite = (array) ($demande->donnees['identite'] ?? []);
        $administratif = (array) ($demande->donnees['administratif'] ?? []);

        if ($demande->matricule !== null && $agent->matricule !== null && $agent->matricule !== $demande->matricule) {
            throw ValidationException::withMessages(['agent_uuid' => 'Le matricule de la fiche choisie diffère de celui de la demande.']);
        }

        $repris = [];
        $candidats = [
            'date_naissance' => $demande->date_naissance->toDateString(),
            'ville_naissance' => $identite['ville_naissance'] ?? null,
            'pays_naissance' => $identite['pays_naissance'] ?? null,
            'telephone' => $demande->telephone,
            'email' => $demande->email,
            'adresse' => $identite['adresse'] ?? null,
            'grade_id' => $this->grade($administratif['grade_actuel_code'] ?? null),
        ];
        foreach ($candidats as $colonne => $valeur) {
            if ($valeur !== null && $agent->getAttribute($colonne) === null) {
                $agent->setAttribute($colonne, $valeur);
                $repris[] = $colonne;
            }
        }
        if ($agent->matricule === null && $demande->matricule !== null) {
            $this->exigerMatriculeLibre($demande->matricule, $agent->id);
            $agent->matricule = $demande->matricule;
            $agent->matricule_statut = 'ATTRIBUE';
            $repris[] = 'matricule';
        }
        $agent->save();

        if ($agent->affectationEnCours === null) {
            $this->affecter($agent, $demande);
            $repris[] = 'affectation';
        }

        return [$agent, $repris === []
            ? 'Rattachée à une fiche existante ; aucune donnée nouvelle.'
            : 'Rattachée à une fiche existante ; repris : '.implode(', ', $repris).'.'];
    }

    private function creerAgent(DemandeEnregistrement $demande): Agent
    {
        if ($demande->matricule !== null) {
            $this->exigerMatriculeLibre($demande->matricule, null);
        }
        $identite = (array) ($demande->donnees['identite'] ?? []);
        $administratif = (array) ($demande->donnees['administratif'] ?? []);

        $agent = Agent::query()->create([
            'uuid' => (string) Str::uuid(),
            'matricule' => $demande->matricule,
            'matricule_statut' => $demande->matricule === null ? 'NON_ATTRIBUE' : 'ATTRIBUE',
            'nom' => $demande->nom,
            'postnom' => $demande->postnom,
            'prenom' => $demande->prenom,
            'sexe' => $identite['sexe'] ?? 'M',
            'date_naissance' => $demande->date_naissance->toDateString(),
            'ville_naissance' => $identite['ville_naissance'] ?? null,
            'pays_naissance' => $identite['pays_naissance'] ?? null,
            'telephone' => $demande->telephone,
            'email' => $demande->email,
            'adresse' => $identite['adresse'] ?? null,
            'grade_id' => $this->grade($administratif['grade_actuel_code'] ?? null),
            'statut' => StatutAgent::Actif,
            'statut_date' => Dates::aujourdhui(),
        ]);
        $this->affecter($agent, $demande);

        return $agent;
    }

    private function affecter(Agent $agent, DemandeEnregistrement $demande): void
    {
        $administratif = (array) ($demande->donnees['administratif'] ?? []);
        $date = $administratif['date_commission_affectation'] ?? null;

        AgentAffectation::query()->create([
            'agent_id' => $agent->id,
            'structure_id' => $demande->bureau_id,
            'reference_commission' => $administratif['reference_commission_affectation'] ?? null,
            'date_commission' => $date,
            'date_debut' => is_string($date) ? $date : Dates::aujourdhui(),
        ]);
    }

    private function exigerMatriculeLibre(string $matricule, ?int $saufAgent): void
    {
        $pris = Agent::query()->where('matricule', $matricule)
            ->when($saufAgent !== null, fn ($q) => $q->where('id', '<>', $saufAgent))
            ->exists();
        if ($pris) {
            throw new ConflictHttpException('Un agent porte déjà ce matricule : rattachez la demande à sa fiche (FUSION).');
        }
    }

    private function grade(mixed $code): ?int
    {
        if (! is_string($code)) {
            return null;
        }
        $id = array_search($code, ValeurReferentiel::codes('grade'), true);

        return is_int($id) ? $id : null;
    }

    private function exigerDepart(DemandeEnregistrement $demande, string $action): void
    {
        if (! in_array($demande->statut, self::DEPARTS[$action], true)) {
            throw new ConflictHttpException("Action « {$action} » impossible sur une demande au statut {$demande->statut->value}.");
        }
    }

    /**
     * Séparation des fonctions : la décision ne revient ni à qui a traité la demande
     * (prise en charge, correction, complément), ni au demandeur lui-même.
     */
    private function exigerSeparation(CompteUtilisateur $moi, DemandeEnregistrement $demande): void
    {
        $aTraite = $demande->historique()->where('cree_par', $moi->id)->exists();
        if ($aTraite) {
            throw new AuthorizationException('Vous avez traité cette demande : la décision revient à une autre personne.');
        }

        $agent = $moi->agent;
        $estLeDemandeur = ($demande->matricule !== null && $demande->matricule === $agent->matricule)
            || ($agent->email !== null && mb_strtolower($agent->email) === mb_strtolower($demande->email));
        if ($estLeDemandeur) {
            throw new AuthorizationException('Vous ne pouvez pas décider de votre propre demande.');
        }
    }

    /**
     * @param  array<string, mixed>  $champs
     * @param  array<string, mixed>  $journal
     */
    private function changerStatut(DemandeEnregistrement $demande, StatutDemande $nouveau, string $action,
        string $commentaire, array $champs = [], array $journal = []): void
    {
        DB::transaction(function () use ($demande, $nouveau, $action, $commentaire, $champs, $journal): void {
            $avant = $demande->statut;
            $demande->fill(['statut' => $nouveau] + $champs)->save();
            DemandeHistorique::query()->create([
                'demande_id' => $demande->id,
                'statut_avant' => $avant,
                'statut_apres' => $nouveau,
                'commentaire' => $commentaire,
            ]);
            $this->journal->enregistrer('noyau.demande.'.$action, 'demande', $demande->uuid,
                ['statut' => $avant->value], ['statut' => $nouveau->value, 'commentaire' => $commentaire] + $journal);
        });
    }

    /**
     * Données comparables : les numéros chiffrés (aléatoires à chaque chiffrement) sont remplacés
     * par leurs 4 derniers chiffres.
     *
     * @param  array<string, mixed>  $donnees
     * @return array<string, mixed>
     */
    private static function comparable(array $donnees): array
    {
        /** @var list<array<string, mixed>> $comptes */
        $comptes = $donnees['comptes_bancaires'] ?? [];
        $donnees['comptes_bancaires'] = array_map(fn (array $c) => [
            'banque_code' => $c['banque_code'] ?? null,
            'numero_fin' => $c['numero_fin'] ?? null,
            'principal' => (bool) ($c['principal'] ?? false),
        ], $comptes);

        return $donnees;
    }

    /**
     * Champs modifiés, par chemin pointé : ['identite.nom' => ['avant' => …, 'apres' => …]].
     *
     * @param  array<string, mixed>  $avant
     * @param  array<string, mixed>  $apres
     * @return array<string, array{avant: mixed, apres: mixed}>
     */
    public static function ecarts(array $avant, array $apres): array
    {
        $a = Arr::dot($avant);
        $b = Arr::dot($apres);
        $ecarts = [];
        foreach (array_unique(array_merge(array_keys($a), array_keys($b))) as $chemin) {
            $va = $a[$chemin] ?? null;
            $vb = $b[$chemin] ?? null;
            if ($va === []) {
                $va = null;
            }
            if ($vb === []) {
                $vb = null;
            }
            if ($va !== $vb) {
                $ecarts[(string) $chemin] = ['avant' => $va, 'apres' => $vb];
            }
        }
        ksort($ecarts);

        return $ecarts;
    }
}
