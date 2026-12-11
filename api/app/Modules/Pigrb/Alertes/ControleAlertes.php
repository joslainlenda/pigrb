<?php

namespace App\Modules\Pigrb\Alertes;

use App\Modules\Noyau\Audit\Journal;
use App\Modules\Noyau\Notifications\Notifications;
use App\Modules\Noyau\Support\Dates;
use App\Modules\Pigrb\Enums\StatutCircuit;
use App\Modules\Pigrb\Enums\StatutEvaluation;
use App\Modules\Pigrb\Enums\StatutRisque;
use App\Modules\Pigrb\Mesures\CalculMesure;
use App\Modules\Pigrb\Models\Alerte;
use App\Modules\Pigrb\Models\AlerteHistorique;
use App\Modules\Pigrb\Models\Evaluation;
use App\Modules\Pigrb\Models\FicheHistorique;
use App\Modules\Pigrb\Models\FicheRisque;
use App\Modules\Pigrb\Models\MesureAttenuation;
use App\Modules\Pigrb\Models\RegleAlerte;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Contrôle des règles d'alerte actives (chaque jour, ou à la demande de l'administrateur PIGRB).
 * Chaque situation relevée crée une alerte, une seule fois par règle ; une alerte encore ouverte
 * dont la situation a disparu est « levée ». Les titulaires de « pigrb.alerte.traiter » reçoivent
 * une notification récapitulative des nouvelles alertes.
 */
final class ControleAlertes
{
    public const PERMISSION_TRAITER = 'pigrb.alerte.traiter';

    private string $aujourdhui = '';

    public function __construct(
        private readonly Journal $journal,
        private readonly Notifications $notifications,
    ) {}

    /** @return array{regles: int, detectees: int, nouvelles: int, critiques: int, levees: int} */
    public function executer(): array
    {
        $this->aujourdhui = Dates::aujourdhui();
        $this->actives = null;
        $bilan = DB::transaction(function (): array {
            DB::select("SELECT pg_advisory_xact_lock(hashtext('pigrb.alertes'), 0)");
            $bilan = ['regles' => 0, 'detectees' => 0, 'nouvelles' => 0, 'critiques' => 0, 'levees' => 0];
            $regles = RegleAlerte::query()->where('actif', true)->orderBy('ordre')->orderBy('id')->get();
            foreach ($regles as $regle) {
                $detections = $this->detecter($regle);
                $bilan['regles']++;
                $bilan['detectees'] += count($detections);
                $nouvelles = $this->enregistrer($regle, $detections);
                $bilan['nouvelles'] += $nouvelles;
                if ($regle->niveau === 'CRITIQUE') {
                    $bilan['critiques'] += $nouvelles;
                }
                $bilan['levees'] += $this->lever($regle, array_keys($detections));
            }
            $this->journal->enregistrer('pigrb.alerte.controler', 'regle_alerte', null, null, $bilan + ['date' => $this->aujourdhui]);

            return $bilan;
        });

        if ($bilan['nouvelles'] > 0) {
            $this->notifier($bilan['nouvelles'], $bilan['critiques']);
        }

        return $bilan;
    }

    /**
     * Situations relevées par une règle, par clé.
     *
     * @return array<string, Detection>
     */
    public function detecter(RegleAlerte $regle): array
    {
        $this->aujourdhui = $this->aujourdhui ?: Dates::aujourdhui();
        $detections = match ($regle->type) {
            'CLASSE_CRITICITE' => $this->classe($regle),
            'ALERTE_EXCEPTIONNELLE' => $this->exceptionnelle(),
            'HAUSSE_CRITICITE' => $this->hausse($regle),
            'EVALUATION_ANCIENNE' => $this->evaluationAncienne($regle),
            'MESURE_EN_RETARD' => $this->mesuresEnRetard($regle),
            'FICHE_EN_ATTENTE' => $this->fichesEnAttente($regle),
            default => [],
        };
        $parCle = [];
        foreach ($detections as $d) {
            $parCle[$d->cle] = $d;
        }

        return $parCle;
    }

    /** @return list<Detection> */
    private function classe(RegleAlerte $regle): array
    {
        $resultat = [];
        foreach ($this->dernieresEvaluations() as [$fiche, $derniere]) {
            if ($regle->classe_code === null || $derniere->classe !== $regle->classe_code) {
                continue;
            }
            $libelle = $this->libelleClasse($derniere);
            $resultat[] = new Detection(
                'E:'.$derniere->uuid, $fiche->id,
                "Risque de criticité {$libelle} : {$fiche->reference}",
                "L'évaluation n° {$derniere->numero} ({$derniere->periode}), validée, classe le risque « {$fiche->intitule} » en criticité {$libelle}, avec un score de {$derniere->score} sur 25.",
                $derniere->score === null ? null : (float) $derniere->score, null, 'score de criticité', $derniere->id,
            );
        }

        return $resultat;
    }

    /** @return list<Detection> */
    private function exceptionnelle(): array
    {
        $resultat = [];
        foreach ($this->dernieresEvaluations() as [$fiche, $derniere]) {
            if (! $derniere->alerte_exceptionnelle) {
                continue;
            }
            $resultat[] = new Detection(
                'E:'.$derniere->uuid, $fiche->id,
                "Alerte exceptionnelle : {$fiche->reference}",
                "L'évaluation n° {$derniere->numero} ({$derniere->periode}) du risque « {$fiche->intitule} » combine une probabilité de niveau {$derniere->niveau_probabilite} et un impact de niveau {$derniere->niveau_impact} sur 5.",
                $derniere->score === null ? null : (float) $derniere->score, null, 'score de criticité', $derniere->id,
            );
        }

        return $resultat;
    }

    /** @return list<Detection> */
    private function hausse(RegleAlerte $regle): array
    {
        $resultat = [];
        $seuil = $regle->seuil ?? 1.0;
        foreach ($this->dernieresEvaluations() as [$fiche, $derniere, $precedente]) {
            if ($precedente === null || $derniere->score === null || $precedente->score === null) {
                continue;
            }
            $hausse = $derniere->score - $precedente->score;
            if ($hausse < $seuil) {
                continue;
            }
            $resultat[] = new Detection(
                'E:'.$derniere->uuid, $fiche->id,
                "Hausse de criticité : {$fiche->reference}",
                "Le score du risque « {$fiche->intitule} » passe de {$precedente->score} (évaluation n° {$precedente->numero}) à {$derniere->score} (évaluation n° {$derniere->numero}), soit {$hausse} point(s) de plus.",
                (float) $hausse, $seuil, 'points de score', $derniere->id,
            );
        }

        return $resultat;
    }

    /** @return list<Detection> */
    private function evaluationAncienne(RegleAlerte $regle): array
    {
        $delai = $regle->delai_jours ?? 0;
        $fiches = $this->fichesActives();
        $evaluations = $this->evaluationsValidees($fiches);
        $validations = $this->entreesDansStatut($fiches);
        $resultat = [];
        foreach ($fiches as $fiche) {
            $derniere = ($evaluations[$fiche->id] ?? [])[0] ?? null;
            $depuis = $derniere?->validee_le?->setTimezone(Dates::FUSEAU)->toDateString() ?? $validations[$fiche->id] ?? null;
            if ($depuis === null) {
                continue;
            }
            $jours = $this->joursDepuis($depuis);
            if ($jours <= $delai) {
                continue;
            }
            $resultat[] = new Detection(
                'F:'.$fiche->uuid.':'.($derniere->uuid ?? 'AUCUNE'), $fiche->id,
                "Risque à réévaluer : {$fiche->reference}",
                $derniere === null
                    ? "Le risque « {$fiche->intitule} » n'a reçu aucune évaluation validée depuis la validation de sa fiche, il y a {$jours} jours."
                    : "La dernière évaluation validée du risque « {$fiche->intitule} » (n° {$derniere->numero}, {$derniere->periode}) date de {$jours} jours.",
                (float) $jours, (float) $delai, 'jours', $derniere?->id,
            );
        }

        return $resultat;
    }

    /** @return list<Detection> */
    private function mesuresEnRetard(RegleAlerte $regle): array
    {
        $delai = $regle->delai_jours ?? 0;
        $mesures = MesureAttenuation::query()->whereIn('fiche_id', $this->fichesActives()->modelKeys())
            ->whereNotNull('date_fin_prevue')->whereNotIn('statut', CalculMesure::TERMINES)
            ->with('fiche')->orderBy('id')->get();
        $resultat = [];
        foreach ($mesures as $mesure) {
            if (! CalculMesure::enRetard($mesure, $this->aujourdhui) || $mesure->date_fin_prevue === null) {
                continue;
            }
            $jours = $this->joursDepuis($mesure->date_fin_prevue->toDateString());
            if ($jours <= $delai) {
                continue;
            }
            $reference = $mesure->reference();
            $resultat[] = new Detection(
                'M:'.$mesure->uuid.':'.$mesure->date_fin_prevue->toDateString(), $mesure->fiche_id,
                "Mesure en retard : {$reference}",
                "La mesure « {$mesure->intitule} » du risque {$mesure->fiche->reference} devait finir le {$mesure->date_fin_prevue->format('d/m/Y')} : {$jours} jours de retard.",
                (float) $jours, (float) $delai, 'jours de retard', null, $mesure->id,
            );
        }

        return $resultat;
    }

    /** @return list<Detection> */
    private function fichesEnAttente(RegleAlerte $regle): array
    {
        $delai = $regle->delai_jours ?? 0;
        $fiches = FicheRisque::query()
            ->whereIn('statut_circuit', [StatutCircuit::Soumis->value, StatutCircuit::ValideTechnique->value])
            ->orderBy('id')->get();
        $entrees = $this->entreesDansStatut($fiches);
        $resultat = [];
        foreach ($fiches as $fiche) {
            $depuis = $entrees[$fiche->id] ?? null;
            if ($depuis === null) {
                continue;
            }
            $jours = $this->joursDepuis($depuis);
            if ($jours <= $delai) {
                continue;
            }
            $attente = $fiche->statut_circuit === StatutCircuit::Soumis ? 'la validation technique' : 'la validation définitive';
            $resultat[] = new Detection(
                'F:'.$fiche->uuid.':'.$fiche->statut_circuit->value.':'.$depuis, $fiche->id,
                "Fiche en attente : {$fiche->reference}",
                "La fiche « {$fiche->intitule} » attend {$attente} depuis {$jours} jours.",
                (float) $jours, (float) $delai, 'jours', null,
            );
        }

        return $resultat;
    }

    /**
     * @param  array<string, Detection>  $detections
     * @return int Nombre d'alertes créées
     */
    private function enregistrer(RegleAlerte $regle, array $detections): int
    {
        if ($detections === []) {
            return 0;
        }
        $existantes = Alerte::query()->where('regle_id', $regle->id)->whereIn('cle', array_keys($detections))->pluck('cle')->all();
        $creees = 0;
        foreach ($detections as $cle => $d) {
            if (in_array($cle, $existantes, true)) {
                continue;
            }
            $alerte = Alerte::query()->create([
                'uuid' => (string) Str::uuid(),
                'regle_id' => $regle->id,
                'cle' => $cle,
                'fiche_id' => $d->ficheId,
                'evaluation_id' => $d->evaluationId,
                'mesure_id' => $d->mesureId,
                'niveau' => $regle->niveau,
                'titre' => Str::limit($d->titre, 252),
                'message' => $d->message,
                'valeur_observee' => $d->valeurObservee,
                'valeur_seuil' => $d->valeurSeuil,
                'unite' => $d->unite,
                'statut' => 'NOUVELLE',
                'detectee_le' => now(),
            ]);
            AlerteHistorique::query()->create([
                'alerte_id' => $alerte->id, 'action' => 'detecter', 'statut_avant' => null, 'statut_apres' => 'NOUVELLE',
                'commentaire' => 'Règle '.$regle->code.'.', 'cree_par' => null,
            ]);
            $creees++;
        }

        return $creees;
    }

    /**
     * Lève les alertes ouvertes de la règle dont la situation n'est plus relevée.
     *
     * @param  list<string>  $cles
     */
    private function lever(RegleAlerte $regle, array $cles): int
    {
        $levees = Alerte::query()->where('regle_id', $regle->id)->whereIn('statut', Alerte::OUVERTES)
            ->whereNotIn('cle', $cles === [] ? [''] : $cles)->get();
        foreach ($levees as $alerte) {
            $avant = $alerte->statut;
            $alerte->update([
                'statut' => 'LEVEE', 'cloturee_le' => now(), 'cloturee_par' => null,
                'commentaire' => 'Situation disparue lors du contrôle du '.CarbonImmutable::parse($this->aujourdhui)->format('d/m/Y').'.',
            ]);
            AlerteHistorique::query()->create([
                'alerte_id' => $alerte->id, 'action' => 'lever', 'statut_avant' => $avant, 'statut_apres' => 'LEVEE',
                'commentaire' => $alerte->commentaire, 'cree_par' => null,
            ]);
        }

        return $levees->count();
    }

    private function notifier(int $nouvelles, int $critiques): void
    {
        $titre = $nouvelles === 1 ? '1 nouvelle alerte sur les risques budgétaires' : "{$nouvelles} nouvelles alertes sur les risques budgétaires";
        $contenu = ($critiques > 0 ? "Dont {$critiques} de niveau critique. " : '').'Ouvrez la liste des alertes pour les prendre en charge.';
        foreach ($this->notifications->titulaires(self::PERMISSION_TRAITER) as $compte) {
            $this->notifications->envoyer($compte, 'pigrb.alertes', $titre, $contenu, '/alertes?statut=NOUVELLE');
        }
    }

    // --- Données communes ---

    /** @var Collection<int, FicheRisque>|null */
    private ?Collection $actives = null;

    /** @return Collection<int, FicheRisque> Fiches validées de risques actifs */
    private function fichesActives(): Collection
    {
        return $this->actives ??= FicheRisque::query()
            ->where('statut_circuit', StatutCircuit::Valide->value)
            ->where('statut_risque', StatutRisque::Actif->value)
            ->orderBy('id')->get();
    }

    /**
     * @param  Collection<int, FicheRisque>  $fiches
     * @return array<int, list<Evaluation>> Évaluations validées par fiche, la plus récente d'abord
     */
    private function evaluationsValidees(Collection $fiches): array
    {
        $parFiche = [];
        $evaluations = Evaluation::query()->whereIn('fiche_id', $fiches->modelKeys())
            ->where('statut', StatutEvaluation::Validee->value)
            ->with('methode')->orderByDesc('numero')->get();
        foreach ($evaluations as $e) {
            $parFiche[$e->fiche_id][] = $e;
        }

        return $parFiche;
    }

    /** @return list<array{0: FicheRisque, 1: Evaluation, 2: Evaluation|null}> fiche, dernière et précédente évaluations validées */
    private function dernieresEvaluations(): array
    {
        $fiches = $this->fichesActives();
        $evaluations = $this->evaluationsValidees($fiches);
        $resultat = [];
        foreach ($fiches as $fiche) {
            $liste = $evaluations[$fiche->id] ?? [];
            if ($liste === []) {
                continue;
            }
            $resultat[] = [$fiche, $liste[0], $liste[1] ?? null];
        }

        return $resultat;
    }

    /**
     * Jour (Kinshasa) où chaque fiche est entrée dans son statut actuel, d'après son historique.
     *
     * @param  Collection<int, FicheRisque>  $fiches
     * @return array<int, string>
     */
    private function entreesDansStatut(Collection $fiches): array
    {
        $statuts = [];
        foreach ($fiches as $fiche) {
            $statuts[$fiche->id] = $fiche->statut_circuit->value;
        }
        $jours = [];
        $historique = FicheHistorique::query()->whereIn('fiche_id', array_keys($statuts))->orderBy('id')->get();
        foreach ($historique as $h) {
            if (($statuts[$h->fiche_id] ?? null) === $h->statut_apres && $h->statut_avant !== $h->statut_apres) {
                $jours[$h->fiche_id] = $h->cree_le->setTimezone(Dates::FUSEAU)->toDateString();
            }
        }

        return $jours;
    }

    private function joursDepuis(string $jour): int
    {
        return (int) CarbonImmutable::parse($jour)->diffInDays(CarbonImmutable::parse($this->aujourdhui));
    }

    private function libelleClasse(Evaluation $evaluation): string
    {
        foreach ($evaluation->methode->methode()->classes() as $classe) {
            if ($classe['code'] === $evaluation->classe) {
                return mb_strtolower($classe['libelle']);
            }
        }

        return (string) $evaluation->classe;
    }
}
