<?php

namespace App\Modules\Pigrb\Evaluation;

use App\Modules\Noyau\Models\CompteUtilisateur;
use App\Modules\Pigrb\Enums\StatutEvaluation;
use App\Modules\Pigrb\Models\Evaluation;
use App\Modules\Pigrb\Models\EvaluationHistorique;
use App\Modules\Pigrb\Models\EvaluationImpact;
use App\Modules\Pigrb\Models\EvaluationMesure;
use App\Modules\Pigrb\Models\FicheRisque;
use App\Modules\Pigrb\Models\FicheSource;
use App\Modules\Pigrb\Models\MethodeEvaluation;

/**
 * Forme JSON d'une évaluation (schémas EvaluationResume et Evaluation du contrat PIGRB).
 */
final class PresentationEvaluation
{
    public function __construct(private readonly CycleEvaluation $cycle) {}

    /** @return array<string, mixed> */
    public function resume(Evaluation $e): array
    {
        return [
            'uuid' => $e->uuid,
            'numero' => $e->numero,
            'type' => $e->type,
            'periode' => $e->periode,
            'date_evaluation' => $e->date_evaluation->toDateString(),
            'statut' => $e->statut->value,
            'probabilite' => $e->probabilite,
            'niveau_probabilite' => $e->niveau_probabilite,
            'niveau_impact' => $e->niveau_impact,
            'score' => $e->score,
            'classe' => $e->classe,
            'alerte_exceptionnelle' => $e->alerte_exceptionnelle,
            'perte_attendue' => $e->perte_attendue,
            'score_residuel' => $e->score_residuel,
            'classe_residuelle' => $e->classe_residuelle,
            'variation_criticite' => $e->variation_criticite,
            'unite_montant' => $e->unite_montant,
            'auteur' => $e->auteur?->agent->nomComplet(),
            'validee_le' => $e->validee_le?->utc()->toIso8601ZuluString(),
        ];
    }

    /** @return array<string, mixed> */
    public function detail(Evaluation $e, FicheRisque $fiche, CompteUtilisateur $moi): array
    {
        $e->loadMissing(['auteur.agent', 'validateur.agent', 'methode', 'impacts', 'mesures.mesure', 'sources.document']);

        return $this->resume($e) + [
            'fiche' => ['uuid' => $fiche->uuid, 'reference' => $fiche->reference, 'intitule' => $fiche->intitule],
            'evenement_declencheur' => $e->evenement_declencheur,
            'commentaire' => $e->commentaire,
            'evenement_attendu' => $e->evenement_attendu,
            'periode_historique' => $e->periode_historique,
            'methode_estimation' => $e->methode_estimation,
            'source_probabilite' => $e->source_probabilite,
            'niveau_confiance' => $e->niveau_confiance,
            'justification' => $e->justification,
            'perte_potentielle' => $e->perte_potentielle,
            'justification_perte' => $e->justification_perte,
            'limites_calcul' => $e->limites_calcul,
            'commentaire_residuel' => $e->commentaire_residuel,
            'probabilite_residuelle' => $e->probabilite_residuelle,
            'justification_probabilite_residuelle' => $e->justification_probabilite_residuelle,
            'montant_residuel' => $e->montant_residuel,
            'justification_impact_residuel' => $e->justification_impact_residuel,
            'impact_pib_residuel' => $e->impact_pib_residuel,
            'niveau_probabilite_residuel' => $e->niveau_probabilite_residuel,
            'niveau_impact_residuel' => $e->niveau_impact_residuel,
            'perte_attendue_residuelle' => $e->perte_attendue_residuelle,
            'impacts' => $e->impacts->map(fn (EvaluationImpact $i) => [
                'nature' => $i->nature,
                'secteur' => $i->secteur,
                'variable' => $i->variable,
                'montant' => $i->montant,
                'pib' => $i->pib,
                'periode_pib' => $i->periode_pib,
                'impact_pib' => $i->impact_pib,
                'niveau' => $i->niveau,
                'sens' => $i->sens,
                'delai' => $i->delai,
                'transmission' => $i->transmission,
                'hypotheses' => $i->hypotheses,
            ])->values()->all(),
            'mesures' => $e->mesures->map(fn (EvaluationMesure $m) => [
                'intitule' => $m->intitule,
                'objectif' => $m->objectif,
                'description' => $m->description,
                'responsable' => $m->responsable,
                'institution' => $m->institution,
                'cout_estime' => $m->cout_estime,
                'cout_reel' => $m->cout_reel,
                'statut' => $m->statut,
                'date_debut' => $m->date_debut?->toDateString(),
                'date_fin_prevue' => $m->date_fin_prevue?->toDateString(),
                'resultat' => $m->resultat,
                'indicateur' => $m->indicateur,
                'mesure_uuid' => $m->mesure?->uuid,
            ])->values()->all(),
            'sources' => $e->sources->sortBy('id')->map(fn (FicheSource $s) => [
                'uuid' => $s->uuid,
                'type' => $s->type,
                'institution' => $s->institution,
                'url' => $s->url,
                'nom_fichier' => $s->document?->nom_original,
            ])->values()->all(),
            'calculs' => $e->calculs,
            'methode' => $this->methode($e->methode),
            'validateur' => $e->validateur?->agent->nomComplet(),
            'comparaison' => $this->comparaison($e),
            'est_auteur' => $e->cree_par === $moi->id,
            'actions' => $this->cycle->actionsPossibles($moi, $e, $fiche),
            'version' => $e->version,
        ];
    }

    /**
     * Méthode appliquée, avec ses classes de criticité (libellés et intervalles) pour l'affichage.
     *
     * @return array<string, mixed>
     */
    public function methode(MethodeEvaluation $m): array
    {
        return ['uuid' => $m->uuid, 'code' => $m->code, 'libelle' => $m->libelle, 'statut' => $m->statut,
            'date_effet' => $m->date_effet->toDateString(), 'classes' => $m->methode()->classes()];
    }

    /** @return array<string, mixed> */
    public function etape(EvaluationHistorique $etape): array
    {
        return [
            'horodatage' => $etape->cree_le->utc()->toIso8601ZuluString(),
            'acteur' => $etape->acteur?->agent->nomComplet(),
            'action' => $etape->action,
            'statut_avant' => $etape->statut_avant,
            'statut_apres' => $etape->statut_apres,
            'commentaire' => $etape->commentaire,
            'modifications' => $etape->modifications,
        ];
    }

    /**
     * Comparaison avec la dernière évaluation validée qui précède : valeurs d'alors et écarts
     * (null quand l'une des deux valeurs manque).
     *
     * @return array<string, mixed>|null
     */
    public function comparaison(Evaluation $e): ?array
    {
        $precedente = Evaluation::query()->where('fiche_id', $e->fiche_id)->where('numero', '<', $e->numero)
            ->where('statut', StatutEvaluation::Validee->value)->orderByDesc('numero')->first();
        if ($precedente === null) {
            return null;
        }
        $ecart = fn (int|float|null $avant, int|float|null $apres) => $avant === null || $apres === null ? null : round($apres - $avant, 3);

        return [
            'uuid' => $precedente->uuid,
            'numero' => $precedente->numero,
            'periode' => $precedente->periode,
            'date_evaluation' => $precedente->date_evaluation->toDateString(),
            'probabilite' => $precedente->probabilite,
            'niveau_probabilite' => $precedente->niveau_probabilite,
            'niveau_impact' => $precedente->niveau_impact,
            'score' => $precedente->score,
            'classe' => $precedente->classe,
            'perte_attendue' => $precedente->perte_attendue,
            'score_residuel' => $precedente->score_residuel,
            'ecarts' => [
                'probabilite' => $ecart($precedente->probabilite, $e->probabilite),
                'niveau_probabilite' => $ecart($precedente->niveau_probabilite, $e->niveau_probabilite),
                'niveau_impact' => $ecart($precedente->niveau_impact, $e->niveau_impact),
                'score' => $ecart($precedente->score, $e->score),
                'perte_attendue' => $ecart($precedente->perte_attendue, $e->perte_attendue),
            ],
        ];
    }
}
