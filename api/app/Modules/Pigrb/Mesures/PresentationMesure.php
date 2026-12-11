<?php

namespace App\Modules\Pigrb\Mesures;

use App\Modules\Noyau\Models\CompteUtilisateur;
use App\Modules\Noyau\Support\Dates;
use App\Modules\Pigrb\Enums\StatutEvaluation;
use App\Modules\Pigrb\Models\Evaluation;
use App\Modules\Pigrb\Models\FicheRisque;
use App\Modules\Pigrb\Models\MesureAttenuation;
use App\Modules\Pigrb\Models\MesureJustificatif;
use App\Modules\Pigrb\Models\MesureSuivi;
use Illuminate\Support\Collection;

/** Représentations JSON des mesures (contrat pigrb, schémas Mesure*). */
final class PresentationMesure
{
    public function __construct(private readonly GestionMesures $gestion) {}

    /** @return array<string, mixed> */
    public function resume(MesureAttenuation $m): array
    {
        $dernier = $m->suivis->max(fn (MesureSuivi $s) => $s->date_suivi->toDateString());

        return [
            'uuid' => $m->uuid,
            'reference' => $m->reference(),
            'intitule' => $m->intitule,
            'statut' => $m->statut,
            'responsable' => $m->responsable,
            'institution' => $m->institution,
            'date_debut' => $m->date_debut?->toDateString(),
            'date_fin_prevue' => $m->date_fin_prevue?->toDateString(),
            'date_fin_reelle' => $m->date_fin_reelle?->toDateString(),
            'en_retard' => CalculMesure::enRetard($m, Dates::aujourdhui()),
            'avancement' => $m->avancement,
            'cout_estime' => $m->cout_estime,
            'cout_execute' => $m->cout_execute,
            'taux_execution' => CalculMesure::tauxExecution($m->cout_execute, $m->cout_estime)->enTableau(),
            'unite_montant' => $m->unite_montant,
            'dernier_suivi' => is_string($dernier) ? $dernier : null,
        ];
    }

    /** @return array<string, mixed> */
    public function detail(MesureAttenuation $m, CompteUtilisateur $moi): array
    {
        $m->loadMissing(['fiche', 'auteur.agent', 'suivis.auteur.agent', 'justificatifs.document', 'justificatifs.auteur.agent']);

        return $this->resume($m) + [
            'fiche' => ['uuid' => $m->fiche->uuid, 'reference' => $m->fiche->reference, 'intitule' => $m->fiche->intitule],
            'objectif' => $m->objectif,
            'description' => $m->description,
            'periode_cout' => $m->periode_cout,
            'source_cout' => $m->source_cout,
            'indicateur' => $m->indicateur,
            'resultats' => $m->resultats,
            'commentaire' => $m->commentaire,
            'suivis' => $m->suivis->sortByDesc(fn (MesureSuivi $s) => [$s->date_suivi->toDateString(), $s->id])->map(fn (MesureSuivi $s) => [
                'date_suivi' => $s->date_suivi->toDateString(),
                'avancement' => $s->avancement,
                'cout_execute' => $s->cout_execute,
                'statut' => $s->statut,
                'commentaire' => $s->commentaire,
                'auteur' => $s->auteur?->agent->nomComplet(),
                'cree_le' => $s->cree_le->utc()->toIso8601ZuluString(),
            ])->values()->all(),
            'justificatifs' => $m->justificatifs->sortBy('id')->map(fn (MesureJustificatif $j) => [
                'uuid' => $j->uuid,
                'libelle' => $j->libelle,
                'fichier' => ['nom' => $j->document->nom_original, 'taille' => $j->document->taille, 'statut_analyse' => $j->document->statut_analyse],
                'auteur' => $j->auteur?->agent->nomComplet(),
                'cree_le' => $j->cree_le->utc()->toIso8601ZuluString(),
            ])->values()->all(),
            'auteur' => $m->auteur?->agent->nomComplet(),
            'cree_le' => $m->cree_le->utc()->toIso8601ZuluString(),
            'peut_gerer' => $this->gestion->peutGerer($moi, $m->fiche),
            'version' => $m->version,
        ];
    }

    /**
     * Synthèse des mesures d'un risque : avancement, coûts, retards, et effet attendu d'après la
     * dernière évaluation validée (variation de criticité, réduction de la perte attendue).
     *
     * @param  Collection<int, MesureAttenuation>  $mesures
     * @return array<string, mixed>
     */
    public function synthese(FicheRisque $fiche, Collection $mesures): array
    {
        $aujourdhui = Dates::aujourdhui();
        $actives = $mesures->filter(fn (MesureAttenuation $m) => $m->statut !== 'ABANDONNEE');
        $chiffrees = $actives->filter(fn (MesureAttenuation $m) => $m->cout_estime !== null && $m->cout_execute !== null);
        $estime = $chiffrees->sum(fn (MesureAttenuation $m) => (float) $m->cout_estime);
        $execute = $chiffrees->sum(fn (MesureAttenuation $m) => (float) $m->cout_execute);
        $avancements = [];
        foreach ($actives as $m) {
            if ($m->avancement !== null) {
                $avancements[] = $m->avancement;
            }
        }

        $evaluation = Evaluation::query()->where('fiche_id', $fiche->id)->where('statut', StatutEvaluation::Validee->value)
            ->orderByDesc('numero')->first();

        return [
            'nombre' => $mesures->count(),
            'par_statut' => collect(MesureAttenuation::STATUTS)->mapWithKeys(fn (string $s) => [$s => $mesures->where('statut', $s)->count()])->all(),
            'en_retard' => $mesures->filter(fn (MesureAttenuation $m) => CalculMesure::enRetard($m, $aujourdhui))->count(),
            'avancement_moyen' => CalculMesure::moyenne($avancements, 'moyenne des avancements renseignés (mesures non abandonnées)',
                'Aucun avancement renseigné.')->enTableau(),
            'cout_estime_total' => $actives->filter(fn (MesureAttenuation $m) => $m->cout_estime !== null)->sum(fn (MesureAttenuation $m) => (float) $m->cout_estime),
            'cout_execute_total' => $actives->filter(fn (MesureAttenuation $m) => $m->cout_execute !== null)->sum(fn (MesureAttenuation $m) => (float) $m->cout_execute),
            'mesures_sans_cout' => $actives->filter(fn (MesureAttenuation $m) => $m->cout_estime === null)->count(),
            'taux_execution' => ($chiffrees->isEmpty()
                ? CalculMesure::tauxExecution(null, null)
                : CalculMesure::tauxExecution($execute, $estime))->enTableau(),
            'unite_montant' => 'MDS_CDF',
            'evaluation' => $evaluation === null ? null : [
                'uuid' => $evaluation->uuid,
                'numero' => $evaluation->numero,
                'periode' => $evaluation->periode,
                'score' => $evaluation->score,
                'score_residuel' => $evaluation->score_residuel,
                'variation_criticite' => $evaluation->variation_criticite,
                'perte_attendue' => $evaluation->perte_attendue,
                'perte_attendue_residuelle' => $evaluation->perte_attendue_residuelle,
                'reduction_perte' => CalculMesure::reductionPerte($evaluation->perte_attendue, $evaluation->perte_attendue_residuelle)->enTableau(),
                'reduction_perte_relative' => CalculMesure::reductionPerteRelative($evaluation->perte_attendue, $evaluation->perte_attendue_residuelle)->enTableau(),
            ],
        ];
    }
}
